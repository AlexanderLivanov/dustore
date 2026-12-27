<?php
// ── CSRF Token ────────────────────────────────────────────────────────────────
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (
        empty($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        http_response_code(403);
        die('Forbidden');
    }
}

require_once(__DIR__ . '/../config.php');
require_once(__DIR__ . '/user.php');
require_once(__DIR__ . '/jwt.php');
require_once __DIR__ . '/../auth_jwt.php';

$db  = new Database();
$pdo = $db->connect();

$login_error    = '';
$register_error = '';
$resend_status  = ''; // '' | 'ok' | 'error' | 'already_verified' | 'not_found' | 'limit'
$forgot_status  = ''; // '' | 'ok' | 'error' | 'limit'

// ── Helpers ───────────────────────────────────────────────────────────────────
function generateFakeTelegram(): int
{
    return -1 * random_int(100000, 999999);
}

function loadSessionUser(array $user): void
{
    $token = authUser($user['telegram_id']);

    $_SESSION['logged-in']   = true;
    $_SESSION['user_id']     = $user['id'];
    $_SESSION['telegram_id'] = $user['telegram_id'];
    $_SESSION['auth_token']  = $token;
    $_SESSION['USERDATA']    = $user;
    dustore_set_auth_cookie($user);

    setcookie('auth_token', $token, time() + 86400 * 30, '/', '', true, true);
}

function logBotAttempt(string $reason, array $post): void
{
    $line = sprintf(
        "%s | %s | IP: %s | Email: %s\n",
        date('Y-m-d H:i:s'),
        $reason,
        $_SERVER['REMOTE_ADDR'] ?? '-',
        $post['email'] ?? '-'
    );
    $logDir = __DIR__ . '/../../logs';
    if (!is_dir($logDir)) @mkdir($logDir, 0750, true);
    @file_put_contents($logDir . '/bot_attempts.log', $line, FILE_APPEND | LOCK_EX);
}

// ── Rate limiter (сессионный, по IP) ──────────────────────────────────────────
function checkRateLimit(string $key, int $max, int $window): bool
{
    $ip   = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    $sKey = 'rl_' . $key . '_' . md5($ip);

    if (!isset($_SESSION[$sKey])) {
        $_SESSION[$sKey] = ['count' => 0, 'reset' => time() + $window];
    }
    if (time() > $_SESSION[$sKey]['reset']) {
        $_SESSION[$sKey] = ['count' => 0, 'reset' => time() + $window];
    }
    $_SESSION[$sKey]['count']++;
    return $_SESSION[$sKey]['count'] <= $max;
}

// ════════════════════════════════════════════════════════════════════════════
//  POST handling
// ════════════════════════════════════════════════════════════════════════════
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['action'])) {
    return;
}

function migrateLegacyAccountToDustoreId(PDO $pdo, array $user): bool
{
    if (!empty($user['dustore_id_sub'])) {
        return true;
    }

    $config = require __DIR__ . '/../config/dustore_id.php';

    $displayName = trim(
        ($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? '')
    );

    $curl = curl_init($config['issuer'] . '/internal/migrate-legacy-account');

    $postData = [
        'client_id' => $config['client_id'],
        'client_secret' => $config['client_secret'],
        'email' => mb_strtolower(trim($user['email']), 'UTF-8'),
        'password_hash' => $user['password'],
        'display_name' => $displayName
    ];

    curl_setopt_array($curl, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query($postData),
        CURLOPT_HTTPHEADER => [
            'Accept: application/json',
            'Content-Type: application/x-www-form-urlencoded'
        ],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_CONNECTTIMEOUT => 5
    ]);

    $response = curl_exec($curl);
    $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
    $error = curl_error($curl);

    curl_close($curl);

    if ($response === false || $status !== 201) {
        error_log(
            'DUSTORE legacy migration failed for user ' .
            (int) $user['id'] .
            ': HTTP ' . $status . ' ' . $error
        );

        return false;
    }

    $data = json_decode($response, true);

    if (
        !is_array($data) ||
        empty($data['success']) ||
        empty($data['sub']) ||
        !is_string($data['sub'])
    ) {
        error_log('DUSTORE legacy migration returned invalid response.');
        return false;
    }

    try {
        $statement = $pdo->prepare(
            'UPDATE users
             SET dustore_id_sub = ?
             WHERE id = ?
               AND dustore_id_sub IS NULL'
        );

        $statement->execute([
            $data['sub'],
            $user['id']
        ]);

        if ($statement->rowCount() === 0) {
            $check = $pdo->prepare(
                'SELECT dustore_id_sub FROM users WHERE id = ? LIMIT 1'
            );

            $check->execute([$user['id']]);

            return $check->fetchColumn() === $data['sub'];
        }

        return true;
    } catch (Throwable $e) {
        error_log(
            'DUSTORE legacy account linking failed: ' . $e->getMessage()
        );

        return false;
    }
}

// ── LOGIN ─────────────────────────────────────────────────────────────────────
if (($_POST['action'] ?? '') === 'login') {

    if (!checkRateLimit('login', 10, 300)) {
        http_response_code(429);
        $login_error = '⏳ Слишком много попыток входа. Подождите 5 минут.';
        return;
    }

    $email = mb_strtolower(trim($_POST['email'] ?? ''), 'UTF-8');
    $pass = $_POST['password'] ?? '';

    if ($email === '' || $pass === '') {
        $login_error = '❌ Заполните все поля.';
        return;
    }

    $stmt = $pdo->prepare('SELECT * FROM users WHERE email = ? LIMIT 1');
    $stmt->execute([$email]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (
        $user &&
        !empty($user['password']) &&
        password_verify($pass, $user['password'])
    ) {
        if (!$user['email_verified']) {
            $_SESSION['unverified_email'] = $email;
            $login_error = 'unverified';
        } else {
            unset($_SESSION['unverified_email']);

            if (empty($user['dustore_id_sub'])) {
                migrateLegacyAccountToDustoreId($pdo, $user);

                $stmt = $pdo->prepare(
                    'SELECT * FROM users WHERE id = ? LIMIT 1'
                );

                $stmt->execute([$user['id']]);
                $user = $stmt->fetch(PDO::FETCH_ASSOC);
            }

            loadSessionUser($user);

            $redirectUrl = $_POST['backUrl'] ?? '/';

            if (
                !str_starts_with($redirectUrl, '/') ||
                str_starts_with($redirectUrl, '//')
            ) {
                $redirectUrl = '/';
            }

            header('Location: ' . $redirectUrl);
            exit;
        }
    } else {
        usleep(random_int(100000, 300000));
        $login_error = '❌ Неверный email или пароль.';
    }
}

// ── RESEND VERIFICATION ───────────────────────────────────────────────────────
if ($_POST['action'] === 'resend_verification') {

    if (!checkRateLimit('resend', 3, 600)) {
        $resend_status = 'limit';
        return;
    }

    $email = trim($_POST['email'] ?? $_SESSION['unverified_email'] ?? '');

    if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $resend_status = 'not_found';
        return;
    }

    $stmt = $pdo->prepare('SELECT id, email, email_verified, verification_token FROM users WHERE email = ?');
    $stmt->execute([$email]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$user) {
        $resend_status = 'ok';
        return;
    }

    if ($user['email_verified']) {
        $resend_status = 'already_verified';
        return;
    }

    $newToken = bin2hex(random_bytes(16));
    $pdo->prepare('UPDATE users SET verification_token = ? WHERE id = ?')
        ->execute([$newToken, $user['id']]);

    require_once(__DIR__ . '/send_email.php');
    $verifyLink = 'https://dustore.ru/verify?token=' . $newToken;
    $body = "<p style='color:#b8b8c6;font-size:14px;line-height:1.6;margin-bottom:20px;'>
        Вы запросили повторную отправку письма с подтверждением email для аккаунта Dustore.
    </p>";

    $ok = sendMail(
        $email,
        'Подтвердите email — Dustore',
        buildEmail('Подтверждение почты', $body, 'Подтвердить email', $verifyLink)
    );

    $resend_status = $ok ? 'ok' : 'error';
}

// ── FORGOT PASSWORD ───────────────────────────────────────────────────────────
if ($_POST['action'] === 'forgot_password') {

    // Rate limit: 3 запроса за 15 минут с одного IP
    if (!checkRateLimit('forgot', 3, 900)) {
        $forgot_status = 'limit';
        return;
    }

    $email = trim($_POST['email'] ?? '');

    // Всегда отвечаем 'ok' — не раскрываем существование email
    if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $forgot_status = 'ok';
        return;
    }

    $stmt = $pdo->prepare('SELECT id, email FROM users WHERE email = ?');
    $stmt->execute([$email]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$user) {
        $forgot_status = 'ok';
        return;
    }

    // Токен действует 1 час
    $resetToken   = bin2hex(random_bytes(32));
    $resetExpires = time() + 3600;

    $pdo->prepare('UPDATE users SET reset_token = ?, reset_token_expires = ? WHERE id = ?')
        ->execute([$resetToken, $resetExpires, $user['id']]);

    require_once(__DIR__ . '/send_email.php');
    $resetLink = 'https://dustore.ru/reset?token=' . $resetToken;

    $body = "
    <p style='color:#b8b8c6;font-size:14px;line-height:1.6;margin-bottom:20px;'>
        Мы получили запрос на сброс пароля для вашего аккаунта.<br>
        Ссылка действительна <strong style='color:#fff;'>1 час</strong>.
    </p>
    <p style='color:#9a9ab0;font-size:12px;line-height:1.6;'>
        Если вы не запрашивали сброс пароля — просто проигнорируйте это письмо.
    </p>";

    $ok = sendMail(
        $email,
        'Сброс пароля — Dustore',
        buildEmail('Сброс пароля', $body, 'Сбросить пароль', $resetLink)
    );

    if (!$ok) {
        error_log('[forgot_password] Failed to send reset email to: ' . $email);
        $forgot_status = 'error';
        return;
    }

    $forgot_status = 'ok';
}

// ── REGISTER ──────────────────────────────────────────────────────────────────
if ($_POST['action'] === 'register') {

    if (!empty($_POST['website'])) {
        logBotAttempt('HONEYPOT', $_POST);
        $register_error = '🎉 Регистрация успешна!';
        return;
    }

    if (!REGISTRATION_ENABLED) {
        http_response_code(403);
        $register_error = '❌ Регистрация временно закрыта.';
        return;
    }

    if (!checkRateLimit('register', 3, 600)) {
        http_response_code(429);
        logBotAttempt('RATE_LIMIT', $_POST);
        $register_error = '⏳ Слишком много попыток. Подождите 10 минут.';
        return;
    }

    $email    = trim($_POST['email'] ?? '');
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $register_error = '❌ Введите корректный email.';
        return;
    }
    if (strlen($password) < 8) {
        $register_error = '❌ Пароль должен содержать минимум 8 символов.';
        return;
    }
    if (!empty($username) && !preg_match('/^[A-Za-z](?:[A-Za-z._]*[A-Za-z])?$/', $username)) {
        $register_error = '❌ Имя пользователя содержит недопустимые символы.';
        return;
    }

    $stmt = $pdo->prepare('SELECT id FROM users WHERE email = ?');
    $stmt->execute([$email]);
    if ($stmt->fetch()) {
        $register_error = '⚠ Такой email уже зарегистрирован.';
        return;
    }

    if (!empty($username)) {
        $stmt = $pdo->prepare('SELECT id FROM users WHERE username = ?');
        $stmt->execute([$username]);
        if ($stmt->fetch()) {
            $register_error = '⚠ Это имя пользователя уже занято.';
            return;
        }
    }

    $verifyToken = bin2hex(random_bytes(16));
    $passHash    = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
    $firstName   = htmlspecialchars(trim($_POST['first_name'] ?? 'Неопознанный'), ENT_QUOTES);
    $lastName    = htmlspecialchars(trim($_POST['last_name']  ?? 'Игрок'),        ENT_QUOTES);
    $country     = htmlspecialchars(trim($_POST['country']    ?? ''),             ENT_QUOTES) ?: null;
    $tgId        = generateFakeTelegram();

    try {
        $stmt = $pdo->prepare("
            INSERT INTO users
                (username, email, password, first_name, last_name, country, verification_token, telegram_id)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([$username ?: null, $email, $passHash, $firstName, $lastName, $country, $verifyToken, $tgId]);
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') {
            $register_error = '⚠ Имя пользователя или email уже заняты.';
            return;
        }
        throw $e;
    }

    require_once(__DIR__ . '/send_email.php');
    $verifyLink = 'https://dustore.ru/verify?token=' . $verifyToken;
    $body = "<p style='color:#b8b8c6;font-size:14px;line-height:1.6;margin-bottom:20px;'>
        Вы создали аккаунт на Dustore. Нажмите кнопку ниже, чтобы подтвердить email.
    </p>";

    $mailSent = sendMail(
        $email,
        'Подтвердите email — Dustore',
        buildEmail('Добро пожаловать!', $body, 'Подтвердить email', $verifyLink)
    );

    if (!$mailSent) {
        error_log('[register] Failed to send verification email to: ' . $email);
    }

    $register_error = '🎉 Регистрация успешна!';
}