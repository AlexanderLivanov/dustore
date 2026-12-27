<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function respond(int $status, array $data): never
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    respond(405, ['success' => false]);
}

if (
    !str_starts_with(
        strtolower($_SERVER['CONTENT_TYPE'] ?? ''),
        'application/x-www-form-urlencoded'
    )
) {
    respond(415, ['success' => false]);
}

$configPath = '/var/www/dustore-private/legacy_migration.php';

if (!is_file($configPath)) {
    respond(500, ['success' => false]);
}

$config = require $configPath;

$providedSecret = $_SERVER['HTTP_X_DUSTORE_MIGRATION_KEY'] ?? '';
$expectedSecret = $config['secret'] ?? '';

if (
    !is_string($providedSecret) ||
    !is_string($expectedSecret) ||
    $expectedSecret === '' ||
    !hash_equals($expectedSecret, $providedSecret)
) {
    respond(403, ['success' => false]);
}

$email = mb_strtolower(trim((string) ($_POST['email'] ?? '')), 'UTF-8');
$password = $_POST['password'] ?? '';

if (
    !filter_var($email, FILTER_VALIDATE_EMAIL) ||
    !is_string($password) ||
    $password === '' ||
    strlen($password) > 1024
) {
    respond(400, ['success' => false]);
}

chdir('/var/www/html/dustore.ru/swad');

require_once '/var/www/html/dustore.ru/swad/config.php';

try {
    $database = new Database();
    $pdo = $database->connect();

    $statement = $pdo->prepare(
        'SELECT
            id,
            first_name,
            last_name,
            email,
            password,
            email_verified
         FROM users
         WHERE email = :email
         LIMIT 1'
    );

    $statement->execute(['email' => $email]);

    $user = $statement->fetch(PDO::FETCH_ASSOC);

    if (
        !$user ||
        (int) $user['email_verified'] !== 1 ||
        !is_string($user['password']) ||
        $user['password'] === '' ||
        !password_verify($password, $user['password'])
    ) {
        respond(401, ['success' => false]);
    }

    respond(200, [
        'success' => true,
        'email' => $user['email'],
        'first_name' => $user['first_name'],
        'last_name' => $user['last_name']
    ]);
} catch (Throwable $e) {
    error_log('Legacy account verification failed: ' . $e->getMessage());
    respond(500, ['success' => false]);
}