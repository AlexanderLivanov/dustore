<?php

declare(strict_types=1);

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/jwt.php';
require_once __DIR__ . '/../auth_jwt.php';
require_once __DIR__ . '/../../vendor/autoload.php';

use Firebase\JWT\JWT;
use Firebase\JWT\JWK;

class DustoreIdAuth
{
    private PDO $db;
    private array $config;

    public function __construct()
    {
        $database = new Database();
        $this->db = $database->connect();
        $this->config = require __DIR__ . '/../config/dustore_id.php';

        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
    }

    public function start(): void
    {
        $backUrl = (string)($_GET['backUrl'] ?? $_GET['back'] ?? '/');

        if (
            $backUrl === '' ||
            !str_starts_with($backUrl, '/') ||
            str_starts_with($backUrl, '//') ||
            str_contains($backUrl, '\\') ||
            preg_match('/[\x00-\x1F\x7F]/', $backUrl) ||
            preg_match('/\/%(?:2f|5c)/i', $backUrl)
        ) {
            $backUrl = '/';
        }
        $state = bin2hex(random_bytes(32));
        $nonce = bin2hex(random_bytes(32));
        $verifier = rtrim(
            strtr(base64_encode(random_bytes(64)), '+/', '-_'),
            '='
        );

        $challenge = rtrim(
            strtr(
                base64_encode(hash('sha256', $verifier, true)),
                '+/',
                '-_'
            ),
            '='
        );

        $_SESSION['dustore_id_oauth'] = [
            'state' => $state,
            'nonce' => $nonce,
            'verifier' => $verifier,
            'created_at' => time(),
            'back_url' => $backUrl,
        ];

        $params = [
            'response_type' => 'code',
            'client_id' => $this->config['client_id'],
            'redirect_uri' => $this->config['redirect_uri'],
            'scope' => $this->config['scopes'],
            'state' => $state,
            'nonce' => $nonce,
            'code_challenge' => $challenge,
            'code_challenge_method' => 'S256'
        ];

        header(
            'Location: ' .
            $this->config['authorization_endpoint'] .
            '?' . http_build_query($params)
        );

        exit;
    }

    public function callback(): void
    {
        $oauth = $_SESSION['dustore_id_oauth'] ?? null;
        unset($_SESSION['dustore_id_oauth']);

        if (
            !is_array($oauth) ||
            empty($oauth['state']) ||
            empty($oauth['nonce']) ||
            empty($oauth['verifier']) ||
            time() - (int)($oauth['created_at'] ?? 0) > 600
        ) {
            $this->fail('Сессия авторизации истекла. Попробуйте ещё раз.');
        }

        if (
            !isset($_GET['state']) ||
            !hash_equals($oauth['state'], (string)$_GET['state'])
        ) {
            $this->fail('Ошибка проверки OAuth state.');
        }

        if (!empty($_GET['error'])) {
            $this->fail('DUSTORE ID отклонил авторизацию.');
        }

        $code = (string)($_GET['code'] ?? '');

        if ($code === '') {
            $this->fail('Не получен authorization code.');
        }

        $tokens = $this->exchangeCode($code, $oauth['verifier']);
        $claims = $this->verifyIdToken(
            (string)($tokens['id_token'] ?? ''),
            $oauth['nonce']
        );

        if (
            empty($claims['sub']) ||
            empty($claims['email']) ||
            ($claims['email_verified'] ?? false) !== true
        ) {
            $this->fail('DUSTORE ID не подтвердил адрес электронной почты.');
        }

        $user = $this->resolveLocalUser(
            (string)$claims['sub'],
            (string)$claims['email'],
            (string)($claims['given_name'] ?? ''),
            (string)($claims['family_name'] ?? ''),
            (string)($claims['preferred_username'] ?? '')
        );

        session_regenerate_id(true);

        $token = authUser($user['telegram_id']);

        $_SESSION['logged-in'] = true;
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['telegram_id'] = $user['telegram_id'];
        $_SESSION['auth_token'] = $token;
        $_SESSION['USERDATA'] = $user;

        dustore_set_auth_cookie($user);

        setcookie('auth_token', $token, [
            'expires' => time() + TOKEN_EXPIRE,
            'path' => '/',
            'secure' => true,
            'httponly' => true,
            'samesite' => 'Lax'
        ]);

        $backUrl = (string)($oauth['back_url'] ?? '/');

        if (
            $backUrl === '' ||
            !str_starts_with($backUrl, '/') ||
            str_starts_with($backUrl, '//') ||
            str_contains($backUrl, '\\') ||
            preg_match('/[\x00-\x1F\x7F]/', $backUrl) ||
            preg_match('/\/%(?:2f|5c)/i', $backUrl)
        ) {
            $backUrl = '/';
        }

        header('Location: ' . $backUrl, true, 302);
        exit;
    }

    private function exchangeCode(
    string $code,
    string $verifier
): array {
    $curl = curl_init($this->config['token_endpoint']);

    $postData = [
        'grant_type' => 'authorization_code',
        'code' => $code,
        'redirect_uri' => $this->config['redirect_uri'],
        'code_verifier' => $verifier,
        'client_id' => $this->config['client_id'],
        'client_secret' => $this->config['client_secret']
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

    if ($response === false || $status !== 200) {
        error_log(
            'DUSTORE ID token exchange failed: HTTP ' .
            $status . ' ' . $error . ' ' . (string) $response
        );

        $this->fail('Не удалось завершить авторизацию через DUSTORE ID.');
    }

    $data = json_decode($response, true);

    if (!is_array($data) || empty($data['id_token'])) {
        $this->fail('DUSTORE ID вернул некорректный ответ.');
    }

    return $data;
}

    private function verifyIdToken(
        string $token,
        string $expectedNonce
    ): array {
        if ($token === '') {
            $this->fail('Отсутствует ID Token.');
        }

        $jwks = $this->fetchJwks();

        try {
            $keys = JWK::parseKeySet($jwks, 'RS256');
            $decoded = JWT::decode($token, $keys);
            $claims = (array)$decoded;
        } catch (Throwable $e) {
            error_log('DUSTORE ID JWT verification failed: ' . $e->getMessage());
            $this->fail('Не удалось проверить подпись DUSTORE ID.');
        }

        if (($claims['iss'] ?? null) !== $this->config['issuer']) {
            $this->fail('Некорректный издатель ID Token.');
        }

        $audience = $claims['aud'] ?? null;
        $audiences = is_array($audience) ? $audience : [$audience];

        if (!in_array($this->config['client_id'], $audiences, true)) {
            $this->fail('ID Token предназначен для другого приложения.');
        }

        if (
            isset($claims['azp']) &&
            $claims['azp'] !== $this->config['client_id']
        ) {
            $this->fail('Некорректный authorized party.');
        }

        if (
            !isset($claims['nonce']) ||
            !hash_equals($expectedNonce, (string)$claims['nonce'])
        ) {
            $this->fail('Ошибка проверки nonce.');
        }

        if (
            !isset($claims['exp']) ||
            (int)$claims['exp'] <= time()
        ) {
            $this->fail('ID Token истёк.');
        }

        if (
            !isset($claims['iat']) ||
            (int)$claims['iat'] > time() + 60
        ) {
            $this->fail('Некорректное время выпуска ID Token.');
        }

        return $claims;
    }

    private function fetchJwks(): array
    {
        $curl = curl_init($this->config['jwks_uri']);

        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_CONNECTTIMEOUT => 5
        ]);

        $response = curl_exec($curl);
        $status = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);

        curl_close($curl);

        if ($response === false || $status !== 200) {
            $this->fail('Не удалось получить публичные ключи DUSTORE ID.');
        }

        $jwks = json_decode($response, true);

        if (!is_array($jwks) || empty($jwks['keys'])) {
            $this->fail('Некорректный JWKS.');
        }

        return $jwks;
    }

    private function resolveLocalUser(
        string $sub,
        string $email,
        string $firstName,
        string $lastName,
        string $preferredUsername
    ): array {
        $stmt = $this->db->prepare(
            'SELECT * FROM users WHERE dustore_id_sub = ? LIMIT 1'
        );
        $stmt->execute([$sub]);

        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($user) {
            return $user;
        }

        $stmt = $this->db->prepare(
            'SELECT * FROM users WHERE email = ? LIMIT 1'
        );
        $stmt->execute([$email]);

        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($user) {
            if ((int)$user['email_verified'] !== 1) {
                $this->fail(
                    'У существующего аккаунта Dustore не подтверждён email. ' .
                    'Сначала подтвердите его через старую форму входа.'
                );
            }

            $stmt = $this->db->prepare(
                'UPDATE users
                 SET dustore_id_sub = ?
                 WHERE id = ? AND dustore_id_sub IS NULL'
            );

            $stmt->execute([$sub, $user['id']]);

            $stmt = $this->db->prepare(
                'SELECT * FROM users WHERE id = ? LIMIT 1'
            );
            $stmt->execute([$user['id']]);

            $linkedUser = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$linkedUser || $linkedUser['dustore_id_sub'] !== $sub) {
                $this->fail('Не удалось привязать аккаунт DUSTORE ID.');
            }

            return $linkedUser;
        }

        return $this->createLocalUser(
            $sub,
            $email,
            $firstName,
            $lastName,
            $preferredUsername
        );
    }

    private function createLocalUser(
        string $sub,
        string $email,
        string $firstName,
        string $lastName,
        string $preferredUsername
    ): array {
        $firstName = trim($firstName) ?: 'Пользователь';
        $lastName = trim($lastName) ?: null;

        $baseUsername = preg_replace(
            '/[^a-zA-Z0-9_]/',
            '',
            $preferredUsername
        );

        if (!$baseUsername) {
            $baseUsername = preg_replace(
                '/[^a-zA-Z0-9_]/',
                '',
                strstr($email, '@', true) ?: 'user'
            );
        }

        $baseUsername = substr($baseUsername, 0, 48);

        for ($i = 0; $i < 10; $i++) {
            $username = $baseUsername . '_' . bin2hex(random_bytes(3));

            $stmt = $this->db->prepare(
                'SELECT 1 FROM users WHERE username = ? LIMIT 1'
            );
            $stmt->execute([$username]);

            if (!$stmt->fetchColumn()) {
                break;
            }
        }

        if (!isset($username)) {
            $this->fail('Не удалось создать имя пользователя Dustore.');
        }

        for ($i = 0; $i < 10; $i++) {
            $telegramId = (string)(-random_int(100000000, 999999999));

            $stmt = $this->db->prepare(
                'SELECT 1 FROM users WHERE telegram_id = ? LIMIT 1'
            );
            $stmt->execute([$telegramId]);

            if (!$stmt->fetchColumn()) {
                break;
            }
        }

        if (!isset($telegramId)) {
            $this->fail('Не удалось создать идентификатор пользователя.');
        }

        $stmt = $this->db->prepare(
            'INSERT INTO users (
                first_name,
                last_name,
                telegram_id,
                username,
                email,
                password,
                email_verified,
                dustore_id_sub
            ) VALUES (?, ?, ?, ?, ?, NULL, 1, ?)'
        );

        $stmt->execute([
            $firstName,
            $lastName,
            $telegramId,
            $username,
            $email,
            $sub
        ]);

        $id = (int)$this->db->lastInsertId();

        $stmt = $this->db->prepare(
            'SELECT * FROM users WHERE id = ? LIMIT 1'
        );
        $stmt->execute([$id]);

        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$user) {
            $this->fail('Не удалось загрузить созданный аккаунт.');
        }

        return $user;
    }

    private function fail(string $message): never
    {
        http_response_code(400);
        header('Content-Type: text/html; charset=utf-8');

        echo '<!doctype html><html lang="ru"><meta charset="utf-8">';
        echo '<title>Ошибка авторизации</title>';
        echo '<body><h2>Не удалось войти через DUSTORE ID</h2>';
        echo '<p>' . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . '</p>';
        echo '<a href="/">Вернуться на Dustore</a></body></html>';

        exit;
    }
}
