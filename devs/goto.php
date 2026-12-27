<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../swad/config.php';
require_once __DIR__ . '/../swad/fx/core.php';

$uid = Fx::uid();

if ($uid <= 0) {
    header('Location: /login?backUrl=' . rawurlencode($_SERVER['REQUEST_URI'] ?? '/devs/'));
    exit;
}

$pdo = (new Database())->connect();

$gameId = (int)($_GET['game'] ?? 0);
$studio = (int)($_GET['studio'] ?? 0);
$to = (string)($_GET['to'] ?? '');

$ticker = null;

if ($gameId > 0) {
    $st = $pdo->prepare(
        "SELECT g.developer, s.tiker
         FROM games g
         INNER JOIN studios s ON s.id = g.developer
         WHERE g.id = ?
         LIMIT 1"
    );
    $st->execute([$gameId]);

    $game = $st->fetch(PDO::FETCH_ASSOC);

    if (!$game) {
        header('Location: /devs/projects');
        exit;
    }

    $studio = (int)$game['developer'];
    $ticker = (string)$game['tiker'];
}

Fx::use($pdo);

$isStaff = $studio > 0 && FxAuth::isStaff($studio, $uid);
$isAdmin = Fx::isAdmin($uid);

if ($studio <= 0 || (!$isStaff && !$isAdmin)) {
    header('Location: /devs/select?err=forbidden');
    exit;
}

if ((int)($_SESSION['studio_id'] ?? 0) !== $studio) {
    $_SESSION['studio_id'] = $studio;
    unset($_SESSION['STUDIODATA']);
}

$anchor = (string)($_GET['a'] ?? '');
$anchor = preg_match('/^[A-Za-z0-9_-]{1,40}$/', $anchor) ? $anchor : '';

if ($to === 'edit' && $gameId > 0 && $isStaff && $ticker !== null) {
    $target = 'https://dev.dustore.ru/studio/' .
        rawurlencode(strtolower($ticker)) .
        '/games/' . $gameId . '/edit';
} elseif ($to === 'projects' && $isStaff) {
    $target = 'https://dev.dustore.ru/projects';
} else {
    $pages = [
        'edit' => $gameId > 0 ? '/devs/edit?id=' . $gameId : '/devs/projects',
        'coop' => '/devs/coop' . ($gameId > 0 ? '?game=' . $gameId : ''),
        'monetization' => '/devs/monetization',
        'mystudio' => '/devs/mystudio',
        'staff' => '/devs/staff',
        'analytics' => '/devs/analytics',
        'projects' => '/devs/projects',
    ];

    $target = $pages[$to] ?? '/devs/';
}

if ($anchor !== '') {
    $target .= '#' . $anchor;
}

header('Location: ' . $target);
exit;