<?php

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

$_SERVER['HTTP_HOST'] = 'dustore.ru';

require_once __DIR__ . '/../swad/config.php';
require_once __DIR__ . '/../swad/controllers/tg_bot.php';
require_once __DIR__ . '/../swad/controllers/send_email.php';

$secret = defined('GAME_CREATED_NOTIFY_SECRET') ? GAME_CREATED_NOTIFY_SECRET : '';
$authorization = $_SERVER['HTTP_AUTHORIZATION'] ?? '';

if ($authorization === '' && function_exists('getallheaders')) {
    $headers = getallheaders();
    $authorization = $headers['Authorization'] ?? $headers['authorization'] ?? '';
}

if (
    $secret === '' ||
    !preg_match('/^Bearer\s+(.+)$/i', $authorization, $matches) ||
    !hash_equals($secret, trim($matches[1]))
) {
    http_response_code(403);
    echo json_encode(['error' => 'Forbidden']);
    exit;
}

try {
    $payload = json_decode(file_get_contents('php://input'), true);
    $gameId = (int)($payload['game_id'] ?? 0);

    if ($gameId <= 0) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid game_id']);
        exit;
    }

    $pdo = (new Database())->connect('dustore');

    $stmt = $pdo->prepare(
        "SELECT
            g.id,
            g.name AS game_name,
            g.GQI,
            g.moderation_status,
            s.name AS studio_name,
            s.display_name,
            s.tiker,
            s.contact_email,
            u.email AS owner_email,
            u.email_verified,
            u.email_optout
         FROM games g
         INNER JOIN studios s ON s.id = g.developer
         LEFT JOIN users u ON u.id = s.owner_id
         WHERE g.id = ?
         LIMIT 1"
    );

    $stmt->execute([$gameId]);
    $game = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$game || $game['moderation_status'] !== 'pending') {
        http_response_code(404);
        echo json_encode(['error' => 'Pending game not found']);
        exit;
    }

    $editUrl = 'https://dev.dustore.ru/studio/' .
        rawurlencode(strtolower((string)$game['tiker'])) .
        '/games/' . (int)$game['id'] . '/edit';

    $gameName = htmlspecialchars(
        (string)$game['game_name'],
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );

    $studioName = htmlspecialchars(
        (string)($game['display_name'] ?: $game['studio_name']),
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );

    $contactEmail = trim((string)($game['contact_email'] ?? ''));

    if (filter_var($contactEmail, FILTER_VALIDATE_EMAIL)) {
        $recipient = $contactEmail;
    } else {
        $ownerEmail = trim((string)($game['owner_email'] ?? ''));
        $recipient = (
            (int)($game['email_verified'] ?? 0) === 1 &&
            (int)($game['email_optout'] ?? 0) === 0 &&
            filter_var($ownerEmail, FILTER_VALIDATE_EMAIL)
        ) ? $ownerEmail : '';
    }

    $emailStatus = 'skipped';

    if ($recipient !== '') {
        try {
            $body = '
                <div style="background:#1a0a24;border-radius:12px;padding:20px;margin-bottom:20px;text-align:left;">
                    <p style="color:#b8b8c6;font-size:14px;margin:0 0 12px;">
                        <strong style="color:#c32178;">Игра:</strong> ' . $gameName . '
                    </p>
                    <p style="color:#b8b8c6;font-size:14px;margin:0 0 12px;">
                        <strong style="color:#c32178;">Студия:</strong> ' . $studioName . '
                    </p>
                    <p style="color:#b8b8c6;font-size:14px;margin:0 0 12px;">
                        <strong style="color:#c32178;">ID игры:</strong> ' . (int)$game['id'] . '
                    </p>
                    <p style="color:#b8b8c6;font-size:14px;margin:0;">
                        <strong style="color:#c32178;">GQI:</strong> ' . (int)$game['GQI'] . '
                    </p>
                </div>
                <p style="color:#b8b8c6;font-size:14px;line-height:1.6;">
                    Игра отправлена на модерацию. После успешной проверки она будет автоматически опубликована в Dustore.
                </p>
            ';

            $html = buildEmail(
                'Игра отправлена на модерацию',
                $body,
                'Открыть редактор',
                $editUrl
            );

            $emailStatus = sendMail(
                $recipient,
                'Игра «' . (string)$game['game_name'] . '» отправлена на модерацию',
                $html
            ) ? 'sent' : 'failed';
        } catch (Throwable $e) {
            $emailStatus = 'failed';
            error_log('[game_moderation_notify] Email: ' . $e->getMessage());
        }
    }

    $telegramStatus = 'failed';


    $countStmt = $pdo->query(
    "SELECT COUNT(*) FROM games WHERE moderation_status = 'pending'"
);
$pendingCount = (int)$countStmt->fetchColumn();

    $telegramMessage =
        "📨 <b>Новая игра отправлена на модерацию</b>\n\n" .
        "🎮 <b>Игра:</b> {$gameName}\n" .
        "🏢 <b>Студия:</b> {$studioName}\n" .
        "🆔 <b>ID:</b> " . (int)$game['id'] . "\n" .
        "📊 <b>GQI:</b> " . (int)$game['GQI'] .
        "\n\n" .
        "📊 <b>Всего проектов на модерации:</b> {$pendingCount}\n";

    try {
        $result = send_group_message(
            -1002916906978,
            $telegramMessage,
            true,
            $editUrl
        );

        if ($result === 'Сообщение успешно отправлено!') {
            $telegramStatus = 'sent';
        } else {
            error_log('[game_moderation_notify] Telegram: ' . $result);
        }
    } catch (Throwable $e) {
        error_log('[game_moderation_notify] Telegram: ' . $e->getMessage());
    }

    echo json_encode([
        'ok' => true,
        'email' => $emailStatus,
        'telegram' => $telegramStatus
    ], JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {
    error_log('[game_moderation_notify] ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Notification processing failed']);
}
