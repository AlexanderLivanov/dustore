<?php
require_once __DIR__ . '/../vendor/autoload.php';
use Firebase\JWT\JWT;

// Один и тот же секрет в PHP и в Next (.env.local). 32+ случайных байт, например:
// php -r "echo bin2hex(random_bytes(32));"
const DUSTORE_JWT_SECRET = '3fCZmnSqzzKpbntMxz80z7stHhsEUcz4yQ234xX5Ku1Yr0Cs3T0F0wFFcB0zsuN8';
const DUSTORE_JWT_COOKIE = 'dustore_auth';
const DUSTORE_JWT_TTL    = 60 * 60 * 24 * 7; // 7 дней

/**
 * Ставит JWT cookie. Вызывать после успешного логина,
 * при смене студии, при обновлении профиля.
 */
function dustore_set_auth_cookie(array $user): void
{
    $payload = [
        'iss'         => 'dustore.ru',
        'iat'         => time(),
        'exp'         => time() + DUSTORE_JWT_TTL,
        'uid'         => (int)$user['id'],
        'telegram_id' => isset($user['telegram_id']) && $user['telegram_id'] !== ''
                        ? (int)$user['telegram_id'] : null,
        'username'    => $user['username'] ?? null,
        'global_role' => (int)($user['global_role'] ?? 0),
        'studio_id'   => !empty($_SESSION['studio_id']) ? (int)$_SESSION['studio_id'] : null,
    ];

    $jwt = JWT::encode($payload, DUSTORE_JWT_SECRET, 'HS256');

    $host    = $_SERVER['HTTP_HOST'] ?? '';
    $isLocal = strpos($host, 'localhost') !== false
            || strpos($host, '127.0.0.1') !== false
            || (bool)preg_match('/\.local(:\d+)?$/', $host);

    setcookie(DUSTORE_JWT_COOKIE, $jwt, [
        'expires'  => time() + DUSTORE_JWT_TTL,
        'path'     => '/',
        // На локалке: без domain → host-only на localhost, видно на всех портах.
        // В проде: .dustore.ru → видно на dustore.ru и dev.dustore.ru.
        'domain'   => $isLocal ? '' : '.dustore.ru',
        'secure'   => !$isLocal,        // HTTPS-only в проде, на локальном HTTP — нет
        'httponly' => true,             // JS не прочитает — защита от XSS
        'samesite' => 'Lax',            // безопасно для обычной навигации
    ]);
}

function dustore_clear_auth_cookie(): void
{
    $host    = $_SERVER['HTTP_HOST'] ?? '';
    $isLocal = strpos($host, 'localhost') !== false
            || strpos($host, '127.0.0.1') !== false;

    setcookie(DUSTORE_JWT_COOKIE, '', [
        'expires'  => time() - 3600,
        'path'     => '/',
        'domain'   => $isLocal ? '' : '.dustore.ru',
        'secure'   => !$isLocal,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}