<?php

declare(strict_types=1);

$back = (string)($_GET['back'] ?? '/m/profile');

if (
    $back === '' ||
    !str_starts_with($back, '/') ||
    str_starts_with($back, '//') ||
    str_contains($back, '\\') ||
    preg_match('/[\x00-\x1F\x7F]/', $back) ||
    preg_match('/\/%(?:2f|5c)/i', $back)
) {
    $back = '/m/profile';
}

header('Location: /login?backUrl=' . rawurlencode($back), true, 302);
exit;