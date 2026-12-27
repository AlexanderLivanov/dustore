<?php

declare(strict_types=1);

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

header('Location: /auth/dustore.php?backUrl=' . rawurlencode($backUrl), true, 302);
exit;