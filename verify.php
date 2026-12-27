<?php
session_start();

require_once __DIR__ . '/swad/config.php';

$db = new Database();
$pdo = $db->connect();

$status = 'pending';
$message = 'Нажмите кнопку ниже, чтобы подтвердить адрес электронной почты.';
$token = isset($_GET['token']) && is_string($_GET['token']) ? trim($_GET['token']) : '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postToken = isset($_POST['token']) && is_string($_POST['token']) ? trim($_POST['token']) : '';

    if ($postToken === '' || !preg_match('/^[a-f0-9]{64}$/i', $postToken)) {
        $status = 'error';
        $message = 'Неверная или устаревшая ссылка подтверждения.';
    } else {
        $stmt = $pdo->prepare('SELECT id, email_verified FROM users WHERE verification_token = ? LIMIT 1');
        $stmt->execute([$postToken]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$user) {
            $status = 'error';
            $message = 'Неверная или устаревшая ссылка подтверждения.';
        } elseif ((int)$user['email_verified'] === 1) {
            $stmt = $pdo->prepare('UPDATE users SET verification_token = NULL WHERE id = ? AND verification_token = ?');
            $stmt->execute([$user['id'], $postToken]);
            $status = 'already';
            $message = 'Почта уже подтверждена.';
        } else {
            $stmt = $pdo->prepare('UPDATE users SET email_verified = 1, verification_token = NULL WHERE id = ? AND verification_token = ? AND email_verified = 0');
            $stmt->execute([$user['id'], $postToken]);

            if ($stmt->rowCount() === 1) {
                $status = 'success';
                $message = 'Почта успешно подтверждена!';
            } else {
                $status = 'error';
                $message = 'Ссылка уже использована или устарела.';
            }
        }
    }
} elseif ($token === '' || !preg_match('/^[a-f0-9]{64}$/i', $token)) {
    $status = 'error';
    $message = 'Неверная или устаревшая ссылка подтверждения.';
} else {
    $stmt = $pdo->prepare('SELECT id FROM users WHERE verification_token = ? LIMIT 1');
    $stmt->execute([$token]);

    if (!$stmt->fetch(PDO::FETCH_ASSOC)) {
        $status = 'error';
        $message = 'Неверная или устаревшая ссылка подтверждения.';
    }
}

http_response_code($status === 'error' ? 400 : 200);
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Подтверждение почты — Dustore</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <style>
        body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;background:#0e0e12;font-family:Arial,Helvetica,sans-serif;color:#fff;padding:20px;box-sizing:border-box}
        .box{width:100%;max-width:520px;background:#14141b;border-radius:16px;padding:40px;box-sizing:border-box;text-align:center}
        .icon{font-size:48px;margin-bottom:20px}
        .success{color:#2ecc71}.error{color:#e74c3c}.already{color:#f1c40f}.pending{color:#c32178}
        p{color:#b8b8c6;line-height:1.5}
        button{width:100%;margin-top:20px;padding:15px 20px;border:0;border-radius:10px;background:#c32178;color:#fff;font-size:16px;font-weight:700;cursor:pointer}
        button:hover{background:#a51b66}
        a{color:#c32178}
        small{display:block;margin-top:20px;color:#6f6f85}
    </style>
</head>
<body>
    <main class="box">
        <div class="icon <?= htmlspecialchars($status, ENT_QUOTES, 'UTF-8') ?>">
            <?= $status === 'success' ? '✔' : ($status === 'already' ? '⚠' : ($status === 'pending' ? '✉' : '✖')) ?>
        </div>
        <h2><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?></h2>
        <?php if ($status === 'pending'): ?>
            <p>Подтверждение адреса электронной почты позволит завершить настройку аккаунта.</p>
            <form method="post" action="/verify">
                <input type="hidden" name="token" value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
                <button type="submit">Подтвердить почту</button>
            </form>
        <?php else: ?>
            <p><a href="/login?method=email">Перейти ко входу</a></p>
        <?php endif; ?>
        <small>Dustore</small>
    </main>
</body>
</html>
