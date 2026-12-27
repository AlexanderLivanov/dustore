<?php

declare(strict_types=1);

session_start();

require_once __DIR__ . '/../swad/config.php';
require_once __DIR__ . '/../swad/controllers/user.php';
require_once __DIR__ . '/../swad/auth_jwt.php';
require_once __DIR__ . '/../swad/controllers/dustore_id.php';

$auth = new DustoreIdAuth();
$auth->callback();