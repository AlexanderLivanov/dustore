<?php
function asset_url(string $path): string
{
    $abs = $_SERVER['DOCUMENT_ROOT'] . $path;
    $v   = file_exists($abs) ? substr(md5_file($abs), 0, 8) : time();
    return $path . '?v=' . $v;
}
?>
<?php
require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/../../controllers/user.php');


$curr_user = new User();
$db = new Database();

$curr_user->checkAuth();

if (empty($_COOKIE['temp_id'])) {
    setcookie("temp_id", rand(-10 ** 5, -10 ** 2));
}

$today = date("Y-m-d");
// print_r($_COOKIE);
$conn = $db->connect();

$exists = $conn->prepare("SELECT id FROM daily_stats WHERE date = ?");
$exists->execute([$today]);
if ($exists->rowCount() <= 0) {

    $users_total = $conn->query("SELECT COUNT(*) FROM users")->fetchColumn();
    $studios_total = $conn->query("SELECT COUNT(*) FROM studios")->fetchColumn();
    $games_total = $conn->query("SELECT COUNT(*) FROM games")->fetchColumn();
    $published_total = $conn->query("SELECT COUNT(*) FROM games WHERE status = 'published'")->fetchColumn();

    $users_new = $conn->query("SELECT COUNT(*) FROM users WHERE DATE(added) = '$today'")->fetchColumn();
    $studios_new = $conn->query("SELECT COUNT(*) FROM studios WHERE DATE(created_at) = '$today'")->fetchColumn();
    $games_new = $conn->query("SELECT COUNT(*) FROM games WHERE DATE(created_at) = '$today'")->fetchColumn();
    $published_new = $conn->query("SELECT COUNT(*) FROM games WHERE status='published' AND DATE(created_at)='$today'")->fetchColumn();

    $insert = $conn->prepare("
    INSERT INTO daily_stats (
        date,
        users_total, users_new,
        studios_total, studios_new,
        games_total, games_new,
        published_total, published_new
    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
");

    $insert->execute([
        $today,
        $users_total,
        $users_new,
        $studios_total,
        $studios_new,
        $games_total,
        $games_new,
        $published_total,
        $published_new
    ]);
}

$online_count = (int)$conn->query("
    SELECT COUNT(*) FROM users
    WHERE last_activity >= NOW() - INTERVAL 5 MINUTE
")->fetchColumn();

$hour = date('Y-m-d H:00:00');

$stmt = $conn->prepare("
    INSERT INTO users_online_history (ts, online_count)
    VALUES (:ts, :count)
    ON DUPLICATE KEY UPDATE online_count = :count
");

$stmt->execute([
    ':ts' => $hour,
    ':count' => $online_count
]);
?>
<!DOCTYPE html>
<html lang="ru">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <!-- Yandex.Metrika counter -->
    <script type="text/javascript">
        (function(m, e, t, r, i, k, a) {
            m[i] = m[i] || function() {
                (m[i].a = m[i].a || []).push(arguments)
            };
            m[i].l = 1 * new Date();
            for (var j = 0; j < document.scripts.length; j++) {
                if (document.scripts[j].src === r) {
                    return;
                }
            }
            k = e.createElement(t), a = e.getElementsByTagName(t)[0], k.async = 1, k.src = r, a.parentNode.insertBefore(k, a)
        })
        (window, document, "script", "https://mc.yandex.ru/metrika/tag.js", "ym");

        ym(101729504, "init", {
            clickmap: true,
            trackLinks: true,
            accurateTrackBounce: true
        });
    </script>
    <noscript>
        <div><img src="https://mc.yandex.ru/watch/101729504" style="position:absolute; left:-9999px;" alt="" /></div>
    </noscript>
    <!-- /Yandex.Metrika counter -->
    <link rel="stylesheet" href="<?= asset_url('/swad/css/header.css') ?>">
    <link rel="stylesheet" href="<?= asset_url('/swad/css/header_mobile.css') ?>">
    <link rel="stylesheet" href="<?= asset_url('/swad/css/float3d.css') ?>">
    <link rel="stylesheet" href="<?= asset_url('/swad/css/premium.css') ?>">
    <script src="<?= asset_url('/swad/js/float3d.js') ?>"></script>
    <link rel="stylesheet" href="<?= asset_url('/swad/css/theme-madness.css') ?>">
    <script src="<?= asset_url('/swad/js/hell.js') ?>" defer></script>
    <link rel="shortcut icon" href="../img/logo.svg" type="image/x-icon">
    <link rel="stylesheet" href="<?= asset_url('/swad/css/style.css') ?>">
    <link rel="stylesheet" href="<?= asset_url('/swad/css/notifications.css') ?>">
    <link rel="shortcut icon" href="/swad/static/img/logo.svg" type="image/x-icon">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="Status Bar">
    <meta name="theme-color" content="#14041d">
    <meta name="description" content="Dustore.ru - новая игровая платформа! Скачивайте новинки инди-разработчиков.">
    <meta name="robots" content="index,follow">
    <meta name="generator" content="SWAD Framework">
    <meta name="google" content="notranslate">
    <script src="https://code.jquery.com/jquery-3.7.1.js"></script>
</head>

<body>

<!-- Штора перехода между страницами. См. комментарий в header.css. -->
<!-- <div id="pageTransition" class="page-transition" aria-hidden="true"></div>
<script>
  // Если пришли сюда после клика по ссылке — ставим штору в полное состояние
  // ДО первой отрисовки. Иначе браузер успеет мигнуть новой страницей.
  (function () {
    try {
      var ts = sessionStorage.getItem('dustore_page_transition_ts');
      // Флаг живёт 5 секунд: если что-то пошло не так и страница не
      // открылась, при следующем заходе штра не выскочит из ниоткуда.
      if (!ts || Date.now() - parseInt(ts, 10) > 5000) return;
      sessionStorage.removeItem('dustore_page_transition_ts');

      var ov = document.getElementById('pageTransition');
      if (!ov) return;

      // Мгновенно — полное состояние. Никакой анимации, никакой вспышки.
      ov.classList.add('is-instant', 'is-active');
      void ov.offsetWidth; // форсируем reflow, чтобы состояние зафиксировалось

      // На DOMContentLoaded начинаем растворение.
      document.addEventListener('DOMContentLoaded', function () {
        ov.classList.remove('is-instant');
        ov.classList.add('is-revealing');
        requestAnimationFrame(function () {
          requestAnimationFrame(function () {
            ov.classList.remove('is-active');
            // Убираем is-revealing после завершения, чтобы не висел зря
            setTimeout(function () {
              ov.classList.remove('is-revealing');
            }, 300);
          });
        });
      }, { once: true });
    } catch (e) {}
  })();
</script> -->
    <div class="header-wrapper">
<div class="dev-banner" role="alert"
     onclick="location.href='https://t.me/dustore_official/322'"
     title="Подробнее о ситуации">
    <svg width="16" height="16" viewBox="0 0 24 24" fill="none"
         stroke="currentColor" stroke-width="2"
         stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/>
        <line x1="12" y1="9" x2="12" y2="13"/>
        <line x1="12" y1="17" x2="12.01" y2="17"/>
    </svg>
    <span>Игры временно недоступны для скачивания — мы уже работаем над решением</span>
    <svg class="dev-banner__arrow" width="14" height="14" viewBox="0 0 24 24" fill="none"
         stroke="currentColor" stroke-width="2"
         stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <line x1="5" y1="12" x2="19" y2="12"/>
        <polyline points="12 5 19 12 12 19"/>
    </svg>
</div>
        <div class="header">
            <span class="header__bg" aria-hidden="true"></span>
            <div class="center-floating-block">
                <p style="color: #c4a93a; font-weight: 100; font-size: large; font-family: 'PixelizerBold'; margin-top: -4px;"></p>
            </div>

            <div class="section left-section">
                <div>
                    <button id="burger" class="button" style="padding: 0; z-index: 1000;"><svg height="48" id="svg8" version="1.1" viewBox="0 0 12.7 12.7" width="48" xmlns="http://www.w3.org/2000/svg" xmlns:cc="http://creativecommons.org/ns#" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:rdf="http://www.w3.org/1999/02/22-rdf-syntax-ns#" xmlns:svg="http://www.w3.org/2000/svg">
                            <g id="layer1" transform="translate(0,-284.29998)">
                                <path d="m 2.8222223,287.1222 v 1.41111 h 7.0555558 v -1.41111 z m 0,2.82222 v 1.41112 h 7.0555558 v -1.41112 z m 0,2.82223 v 1.41111 h 7.0555558 v -1.41111 z" id="rect4487" style="opacity:1;vector-effect:none;fill:#000000;fill-opacity:1;stroke:none;stroke-width:0.07055555;stroke-linecap:round;stroke-linejoin:round;stroke-miterlimit:4;stroke-dasharray:none;stroke-dashoffset:0;stroke-opacity:1" />
                            </g>
                        </svg></button>
                </div>
                <div class="buttons-left">
                    <button class="button" onclick="location.href='/explore'">Игры</button>
                    <button class="button" onclick="location.href='/jams'">Джемы</button>
                    <button class="button" onclick="location.href='/fid'">Фиды</button>
                    <div class="nav-dropdown">
                        <button class="button nav-dropdown__trigger" aria-haspopup="true" aria-expanded="false">
                            Devs
                            <svg class="nav-dropdown__arrow" width="10" height="6" viewBox="0 0 10 6" fill="none">
                                <path d="M1 1l4 4 4-4" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
                            </svg>
                        </button>
                        <ul class="nav-dropdown__menu" role="menu">
                            <li><a class="nav-dropdown__item" href="/assetstore" role="menuitem">Ассеты</a></li>
                            <li><a class="nav-dropdown__item" href="/l4t" role="menuitem">L4T<span style="font-size:11px; opacity:0.6; margin-left:6px; font-weight:400;">биржа специалистов</span></a></li>
                            <li><a class="nav-dropdown__item" href="/dplx" role="menuitem">DeplexSDK<span style="font-size:11px; opacity:0.6; margin-left:6px; font-weight:400;">загрузи игру на Dustore</span></a></li>
                            <li><a class="nav-dropdown__item" href="/about" role="menuitem">О нас</a></li>
                            <li>
                                <a class="nav-dropdown__item nav-dropdown__item--accent"
                                    href="https://dev.dustore.ru/" role="menuitem"
                                    style="color:rgba(255,91,168,.7);font-weight:600;">
                                    <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14"
                                        viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                        stroke-width="2" stroke-linecap="round" stroke-linejoin="round"
                                        style="vertical-align:middle;margin-right:4px;">
                                        <rect x="2" y="3" width="20" height="14" rx="2" />
                                        <path d="M8 21h8M12 17v4" />
                                    </svg>
                                    Консоль разработчика
                                </a>
                            </li>
                        </ul>
                    </div>
                </div>
            </div>
            <div class="section center-section">
                <div class="image">
                    <!-- <img src="/swad/static/img/logo_.png" alt="" onclick="location.href='/'"> -->
                    <img src="/swad/static/img/LogoV3-Appolo_mini.png" alt="" onclick="location.href='/'">
                    <!-- <img id="dancingCow" style="height: 80px;"
                    src="https://media.tenor.com/yNy3XaDrdjgAAAAj/polish-dancing-cow-dancing.gif"
                    alt=""
                    onclick="location.href='/'">

                <audio id="cowSound" src="/swad/static/img/cow.mp3" preload="auto"></audio> -->
                </div>
            </div>
            <div class="section right-section">
                <?php
                $u_auth   = $u_auth   ?? !empty($_SESSION['USERDATA']['id']);
                $u_name   = $u_name   ?? ($u_auth ? ($_SESSION['USERDATA']['username'] ?? $_SESSION['USERDATA']['first_name'] ?? 'Профиль') : 'Войти');
                $u_avatar = $u_avatar ?? ($u_auth ? ($_SESSION['USERDATA']['profile_picture'] ?? '') : '');
                ?>

                <button id="userChip" class="user-chip" type="button"
                    aria-haspopup="true" aria-expanded="false" aria-label="Меню профиля">
                    <span class="user-chip__ava">
                        <?php if ($u_avatar): ?>
                            <img src="<?= htmlspecialchars($u_avatar) ?>" alt="">
                        <?php else: ?>
                            <span class="user-chip__letter"><?= htmlspecialchars(mb_strtoupper(mb_substr($u_name, 0, 1))) ?></span>
                        <?php endif; ?>
                        <?php if ($u_auth && !empty($unread_notif_count)): ?>
                            <span class="user-chip__dot"></span>
                        <?php endif; ?>
                    </span>
                    <span class="user-chip__name"><?= htmlspecialchars($u_name) ?></span>
                    <svg class="user-chip__arrow" width="10" height="6" viewBox="0 0 10 6" fill="none">
                        <path d="M1 1l4 4 4-4" stroke="currentColor" stroke-width="1.5"
                            stroke-linecap="round" stroke-linejoin="round" />
                    </svg>
                </button>

                <!-- Бейдж версии (чуть левее от кнопок) -->
                <span class="version-badge" onclick="window.location.href = '/whatsnew'">1.1.2-beta</span>

                <div class="buttons-right">
                    <?php
                    if (!empty($_SESSION['USERDATA'])) {
                        $pdo = $db->connect();
                        // print_r($_SESSION['USERDATA']);
                        $stmt = $pdo->prepare("SELECT * FROM notifications WHERE user_id = ? AND status = 'unread'");
                        $stmt->execute([$_SESSION['USERDATA']['id']]);
                        $unread_notif_count = sizeof($stmt->fetchAll(PDO::FETCH_ASSOC));
                    } else {
                        $unread_notif_count = 0;
                    }

                    if ($unread_notif_count > 0) {
                        $unread_notif_count = "+" . $unread_notif_count;
                    }
                    ?>
    <div class="theme-dropdown" id="themeDropdown">
        <button class="button" style="padding: 6px;" id="themeToggleBtn"
                aria-haspopup="true" aria-expanded="false" aria-label="Выбор темы">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <circle cx="12" cy="12" r="5"></circle>
                <line x1="12" y1="1" x2="12" y2="3"></line>
                <line x1="12" y1="21" x2="12" y2="23"></line>
                <line x1="4.22" y1="4.22" x2="5.64" y2="5.64"></line>
                <line x1="18.36" y1="18.36" x2="19.78" y2="19.78"></line>
                <line x1="1" y1="12" x2="3" y2="12"></line>
                <line x1="21" y1="12" x2="23" y2="12"></line>
                <line x1="4.22" y1="19.78" x2="5.64" y2="18.36"></line>
                <line x1="18.36" y1="5.64" x2="19.78" y2="4.22"></line>
            </svg>
        </button>
        <ul class="theme-dropdown__menu" role="menu">
            <li>
                <a class="theme-dropdown__item" href="#" data-theme="pinksparkle" role="menuitem">
                    <span class="theme-dropdown__swatch" data-theme="pinksparkle"></span>
                    PinkSparkle
                </a>
            </li>
            <li>
                <a class="theme-dropdown__item" href="#" data-theme="moonlight" role="menuitem">
                    <span class="theme-dropdown__swatch" data-theme="moonlight"></span>
                    Moonlight
                </a>
            </li>
            <!-- <li>
                <a class="theme-dropdown__item" href="#" data-theme="madness" role="menuitem">
                    <span class="theme-dropdown__swatch" data-theme="madness"></span>
                    Madness
                </a>
            </li> -->
        </ul>
    </div>
                    <button class="button" style="padding: 6px;" id="modeBtn">
                        <svg xmlns="http://www.w3.org/2000/svg"
                            width="24"
                            height="24"
                            viewBox="0 0 24 24"
                            fill="currentColor"
                            class="icon icon-tabler icons-tabler-filled icon-tabler-paw">
                            <path stroke="none"
                                d="M0 0h24v24H0z"
                                fill="none" />
                            <path d="M12 10c-1.32 0 -1.983 .421 -2.931 1.924l-.244 .398l-.395 .688a50.89 50.89 0 0 0 -.141 .254c-.24 .434 -.571 .753 -1.139 1.142l-.55 .365c-.94 .627 -1.432 1.118 -1.707 1.955c-.124 .338 -.196 .853 -.193 1.28c0 1.687 1.198 2.994 2.8 2.994l.242 -.006c.119 -.006 .234 -.017 .354 -.034l.248 -.043l.132 -.028l.291 -.073l.162 -.045l.57 -.17l.763 -.243l.455 -.136c.53 -.15 .94 -.222 1.283 -.222c.344 0 .753 .073 1.283 .222l.455 .136l.764 .242l.569 .171l.312 .084c.097 .024 .187 .045 .273 .062l.248 .043c.12 .017 .235 .028 .354 .034l.242 .006c1.602 0 2.8 -1.307 2.8 -3c0 -.427 -.073 -.939 -.207 -1.306c-.236 -.724 -.677 -1.223 -1.48 -1.83l-.257 -.19l-.528 -.38c-.642 -.47 -1.003 -.826 -1.253 -1.278l-.27 -.485l-.252 -.432c-1.011 -1.696 -1.618 -2.099 -3.053 -2.099z" />
                            <path d="M19.78 7h-.03c-1.219 .02 -2.35 1.066 -2.908 2.504c-.69 1.775 -.348 3.72 1.075 4.333c.256 .109 .527 .163 .801 .163c1.231 0 2.38 -1.053 2.943 -2.504c.686 -1.774 .34 -3.72 -1.076 -4.332a2.05 2.05 0 0 0 -.804 -.164z" />
                            <path d="M9.025 3c-.112 0 -.185 .002 -.27 .015l-.093 .016c-1.532 .206 -2.397 1.989 -2.108 3.855c.272 1.725 1.462 3.114 2.92 3.114l.187 -.005a1.26 1.26 0 0 0 .084 -.01l.092 -.016c1.533 -.206 2.397 -1.989 2.108 -3.855c-.27 -1.727 -1.46 -3.114 -2.92 -3.114z" />
                            <path d="M14.972 3c-1.459 0 -2.647 1.388 -2.916 3.113c-.29 1.867 .574 3.65 2.174 3.867c.103 .013 .2 .02 .296 .02c1.39 0 2.543 -1.265 2.877 -2.883l.041 -.23c.29 -1.867 -.574 -3.65 -2.174 -3.867a2.154 2.154 0 0 0 -.298 -.02z" />
                            <path d="M4.217 7c-.274 0 -.544 .054 -.797 .161c-1.426 .615 -1.767 2.562 -1.078 4.335c.563 1.451 1.71 2.504 2.941 2.504c.274 0 .544 -.054 .797 -.161c1.426 -.615 1.767 -2.562 1.078 -4.335c-.563 -1.451 -1.71 -2.504 -2.941 -2.504z" />
                        </svg>
                    </button>
                    <a class="button dxl-hbtn" href="/launcher" title="DustoreX — лаунчер для Windows и Android"
                        aria-label="Лаунчер DustoreX"
                        style="padding: 6px; position: relative; display: inline-flex; align-items: center; justify-content: center; box-sizing: border-box; text-decoration: none;"
                        onclick="try{localStorage.setItem('dxl_seen','1')}catch(e){}">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                            stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M4 16V6a2 2 0 0 1 2-2h11a2 2 0 0 1 2 2v1" />
                            <path d="M2 19h10" />
                            <rect x="15" y="10" width="7" height="11" rx="1.5" />
                            <path d="M18 18h1" />
                        </svg>
                        <span class="dxl-hbtn__dot" hidden style="position:absolute; top:4px; right:4px; width:8px; height:8px;
                            border-radius:50%; background:#6fe3d3; box-shadow:0 0 0 2px var(--header-bg, #160822), 0 0 8px rgba(111,227,211,.8);"></span>
                    </a>
                    <style>
                        @media (max-width: 900px) {
                            .user-menu .dxl-hbtn::after { content: "Лаунчер DustoreX"; }
                            .user-menu .dxl-hbtn .dxl-hbtn__dot { position: static !important; margin-left: auto; order: 2; }
                        }
                    </style>
                    <script>
                        try {
                            if (!localStorage.getItem('dxl_seen') && location.pathname !== '/launcher') {
                                document.querySelector('.dxl-hbtn__dot').hidden = false;
                            } else if (location.pathname === '/launcher') {
                                localStorage.setItem('dxl_seen', '1');
                            }
                        } catch (e) {}
                    </script>
                    <button class="button" style="padding: 6px; position: relative;" onclick="location.href='/chat'">
                        <?php if (!empty($unread_notif_count)): ?>
                            <span style="position:absolute; top:5px; right:5px; width:9px; height:9px;
                    border-radius:50%; background:#ff3b3b;
                    border:2px solid var(--header-bg, #160822);
                    box-shadow:0 0 6px rgba(255,59,59,.7);"></span>
                        <?php endif; ?>

                        <span id="msgBadge" style="display:none; position:absolute; top:-4px; right:-6px; min-width:18px; height:18px;
                padding:0 5px; border-radius:10px; background:#ff3b3b; color:#fff;
                font:700 10px/18px 'JetBrains Mono', monospace; text-align:center;
                border:2px solid var(--header-bg, #160822);
                box-shadow:0 0 12px rgba(255,59,59,.6);"></span>

                        <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="currentColor" class="icon icon-tabler icons-tabler-filled icon-tabler-message-circle">
                            <path stroke="none" d="M0 0h24v24H0z" fill="none" />
                            <path d="M5.821 4.91c3.899 -2.765 9.468 -2.539 13.073 .535c3.667 3.129 4.168 8.238 1.152 11.898c-2.841 3.447 -7.965 4.583 -12.231 2.805l-.233 -.101l-4.374 .931l-.04 .006l-.035 .007h-.018l-.022 .005h-.038l-.033 .004l-.021 -.001l-.023 .001l-.033 -.003h-.035l-.022 -.004l-.022 -.002l-.035 -.007l-.034 -.005l-.016 -.004l-.024 -.005l-.049 -.016l-.024 -.005l-.011 -.005l-.022 -.007l-.045 -.02l-.03 -.012l-.011 -.006l-.014 -.006l-.031 -.018l-.045 -.024l-.016 -.011l-.037 -.026l-.04 -.027l-.002 -.004l-.013 -.009l-.043 -.04l-.025 -.02l-.006 -.007l-.056 -.062l-.013 -.014l-.011 -.014l-.039 -.056l-.014 -.019l-.005 -.01l-.042 -.073l-.007 -.012l-.004 -.008l-.007 -.012l-.014 -.038l-.02 -.042l-.004 -.016l-.004 -.01l-.017 -.061l-.007 -.018l-.002 -.015l-.005 -.019l-.005 -.033l-.008 -.042l-.002 -.031l-.003 -.01v-.016l-.004 -.054l.001 -.036l.001 -.023l.002 -.053l.004 -.025v-.019l.008 -.035l.005 -.034l.005 -.02l.004 -.02l.018 -.06l.003 -.013l1.15 -3.45l-.022 -.037c-2.21 -3.747 -1.209 -8.391 2.413 -11.119z" />
                        </svg>
                    </button>

                    <?php if (empty($_SESSION['USERDATA']['id'])): ?>
                        <button class="button" onclick="location.href='/login'">
                            <svg class="btn-ico" width="24" height="24" viewBox="0 0 24 24" fill="none"
                                stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4M10 17l5-5-5-5M15 12H3" />
                            </svg>
                            <span class="header-profile-label">Войти в аккаунт</span>
                        </button>
                    <?php else: ?>
                        <?php
                        $__hdrAvatar = trim((string)($_SESSION['USERDATA']['profile_picture'] ?? ''));
                        $__hdrNick    = (string)($_SESSION['USERDATA']['username'] ?? '');
                        $__hdrProfile = $__hdrNick !== '' ? '/player/' . rawurlencode($__hdrNick) : '/me';
                        $__hdrLabel   = $__hdrNick !== '' ? $__hdrNick : ($_SESSION['USERDATA']['first_name'] ?? 'Профиль');
                        require_once __DIR__ . '/../../controllers/premium.php';
                        $__hdrPremium = $_SESSION['USERDATA']['premium_until'] ?? null;
                        ?>
                        <button class="button" data-profile-btn onclick="location.href='<?= htmlspecialchars($__hdrProfile) ?>'">
                            <?php if ($__hdrAvatar !== ''): ?>
                                <img class="header-avatar<?= dp_ring($__hdrPremium) ?>" src="<?= htmlspecialchars($__hdrAvatar) ?>" alt="" width="22" height="22">
                            <?php else: ?>
                                <svg class="btn-ico" width="24" height="24" viewBox="0 0 24 24" fill="none"
                                    stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <circle cx="12" cy="8" r="4" />
                                    <path d="M4 21v-1a6 6 0 0 1 6-6h4a6 6 0 0 1 6 6v1" />
                                </svg>
                            <?php endif; ?>
                            <span class="header-profile-label"><?= htmlspecialchars((string)$__hdrLabel) ?></span><?= dp_badge($__hdrPremium) ?>
                        </button>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div id="userMenu" class="user-menu" hidden></div>
        <script>
            function updateUserActivity() {
                fetch('/swad/controllers/activity.php', {
                        method: 'POST',
                        credentials: 'same-origin'
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            // console.log('Activity updated:', data.last_activity);
                        } else {
                            // console.error('Failed to update activity:', data.message);
                        }
                    })
                    .catch(error => {
                        // console.error('Error updating activity:', error);
                    });
            }

            document.addEventListener('DOMContentLoaded', function() {
                updateUserActivity();
            });

            let activityTimeout;

            function resetActivityTimer() {
                clearTimeout(activityTimeout);
                activityTimeout = setTimeout(updateUserActivity, 30000); // 30 секунд
            }

            ['mousemove', 'keypress', 'click', 'scroll'].forEach(event => {
                document.addEventListener(event, resetActivityTimer, {
                    passive: true
                });
            });

            document.addEventListener('visibilitychange', function() {
                if (!document.hidden) {
                    updateUserActivity();
                }
            });

            setInterval(updateUserActivity, 60000);
        </script>
        <script>
            const header = document.querySelector('.header');
            const floatingBlock = document.querySelector('.center-floating-block');
            header?.addEventListener('mouseenter', () => {
                floatingBlock?.classList.add('header-hovered');
            });
            header?.addEventListener('mouseleave', () => {
                floatingBlock?.classList.remove('header-hovered');
            });
            document.addEventListener('DOMContentLoaded', function() {
                const imageContainer = document.querySelector('.image');
                const logoImg = document.querySelector('.image img');
                if (!imageContainer || !logoImg) return;

                let isDragging = false;
                let startX, startY, originalX, originalY;

                function handleTilt(e) {
                    if (isDragging) return; 

                    const rect = logoImg.getBoundingClientRect();
                    const x = e.clientX - rect.left;
                    const y = e.clientY - rect.top;

                    const nx = (x / rect.width) * 2 - 1;
                    const ny = (y / rect.height) * 2 - 1;

                    const maxAngle = 25;
                    const rotateY = maxAngle * nx;
                    const rotateX = -maxAngle * ny;

                    imageContainer.style.transform = `perspective(600px) rotateX(${rotateX}deg) rotateY(${rotateY}deg) translateZ(10px)`;

                    const bgX = (nx * 50) + 50;
                    const bgY = (ny * 50) + 50;
                    imageContainer.style.setProperty('--bg-x', `${bgX}%`);
                    imageContainer.style.setProperty('--bg-y', `${bgY}%`);
                }

                function resetTilt() {
                    if (isDragging) return;
                    imageContainer.style.transform = 'perspective(600px) rotateX(0deg) rotateY(0deg) translateZ(0)';
                    imageContainer.style.setProperty('--bg-x', '0%');
                    imageContainer.style.setProperty('--bg-y', '0%');
                }

                logoImg.addEventListener('dragstart', (e) => e.preventDefault());

                imageContainer.addEventListener('mousedown', (e) => {
                    e.preventDefault(); 
                    isDragging = true;

                    startX = e.clientX;
                    startY = e.clientY;

                    const transform = logoImg.style.transform;
                    logoImg.style.transition = 'none'; 
                    logoImg.style.transform = ''; 
                    imageContainer.style.transform = '';
                    originalX = 0;
                    originalY = 0;
                });

                window.addEventListener('mousemove', (e) => {
                    if (!isDragging) return;

                    const dx = e.clientX - startX;
                    const dy = e.clientY - startY;

                    imageContainer.style.transform = `translate(${dx}px, ${dy}px)`;
                });

                window.addEventListener('mouseup', (e) => {
                    if (!isDragging) return;
                    isDragging = false;

                    imageContainer.style.transition = 'transform 0.3s ease-out';

                    imageContainer.style.transform = '';

                    setTimeout(() => {
                        imageContainer.style.transition = 'transform 0.01s ease-out'; 
                    }, 30); 
                });

                imageContainer.addEventListener('mousemove', handleTilt);
                imageContainer.addEventListener('mouseleave', resetTilt);
            });
            if (window.Float3D) {
                Float3D.register('.header .button, .version-badge');
                Float3D.register('.btn, .vote-btn');  
            }


            window.addEventListener('load', function() {
                const preloader = document.getElementById('preloader');
                if (preloader) {
                    preloader.classList.add('hidden');

                    setTimeout(() => preloader.remove(), 500);
                }
            });

            (function() {
                const dropdowns = document.querySelectorAll('.nav-dropdown');
                if (!dropdowns.length) return;

                let closeTimeout = null;

                function closeAllDropdowns(exceptDropdown = null) {
                    dropdowns.forEach(dd => {
                        if (exceptDropdown && dd === exceptDropdown) return;
                        dd.classList.remove('open');
                        const trig = dd.querySelector('.nav-dropdown__trigger');
                        if (trig) trig.setAttribute('aria-expanded', 'false');
                    });
                }

                function openDropdown(dropdown) {
                    if (closeTimeout) clearTimeout(closeTimeout);
                    closeAllDropdowns(dropdown);
                    dropdown.classList.add('open');
                    const trig = dropdown.querySelector('.nav-dropdown__trigger');
                    if (trig) trig.setAttribute('aria-expanded', 'true');
                }

                function scheduleClose(dropdown) {
                    if (closeTimeout) clearTimeout(closeTimeout);
                    closeTimeout = setTimeout(() => {
                        dropdown.classList.remove('open');
                        const trig = dropdown.querySelector('.nav-dropdown__trigger');
                        if (trig) trig.setAttribute('aria-expanded', 'false');
                    }, 200);
                }

                function cancelClose() {
                    if (closeTimeout) {
                        clearTimeout(closeTimeout);
                        closeTimeout = null;
                    }
                }

                dropdowns.forEach(dropdown => {
                    const trigger = dropdown.querySelector('.nav-dropdown__trigger');
                    if (!trigger) return;

                    trigger.addEventListener('click', (e) => {
                        e.stopPropagation();
                        if (dropdown.classList.contains('open')) {
                            dropdown.classList.remove('open');
                            trigger.setAttribute('aria-expanded', 'false');
                        } else {
                            openDropdown(dropdown);
                        }
                    });

                    dropdown.addEventListener('mouseenter', () => {
                        if (window.innerWidth <= 900) return;
                        cancelClose();
                        openDropdown(dropdown);
                    });

                    dropdown.addEventListener('mouseleave', () => {
                        if (window.innerWidth <= 900) return;
                        scheduleClose(dropdown);
                    });
                });

                document.addEventListener('click', (e) => {
                    let isInside = false;
                    dropdowns.forEach(dd => {
                        if (dd.contains(e.target)) isInside = true;
                    });
                    if (!isInside) closeAllDropdowns();
                });

                window.addEventListener('resize', () => {
                    closeAllDropdowns();
                });

                window.addEventListener('scroll', () => {
                    closeAllDropdowns();
                }, { passive: true, capture: true });
            })();
        </script>

        <script>
            (function() {
                const header = document.querySelector('.header');
                const floater = document.querySelector('.center-floating-block');

                function onScroll() {
                    const scrolled = window.scrollY > 4;
                    header?.classList.toggle('scrolled', scrolled);
                    floater?.classList.toggle('scrolled', scrolled);
                }

                window.addEventListener('scroll', onScroll, {
                    passive: true
                });
                onScroll(); 
            })();
        </script>

        <?php require_once('dusty_modal.php'); ?>

<script>
    (function() {
        const themeBtn = document.getElementById('themeToggleBtn');
        const themeDropdown = document.getElementById('themeDropdown');
        const logoImg = document.querySelector('.image img');
        if (!themeBtn || !themeDropdown) return;

            const logos = {
                pinksparkle: '/swad/static/img/LogoV3-Appolo_mini.png',
                moonlight:   '/swad/static/img/LogoV3-Moonlight_mini.png',
                madness:     '/swad/static/img/LogoV3-Madness.png'
            };

        const icons = {
            pinksparkle: `<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <circle cx="12" cy="12" r="5"/>
                <line x1="12" y1="1" x2="12" y2="3"/>
                <line x1="12" y1="21" x2="12" y2="23"/>
                <line x1="4.22" y1="4.22" x2="5.64" y2="5.64"/>
                <line x1="18.36" y1="18.36" x2="19.78" y2="19.78"/>
                <line x1="1" y1="12" x2="3" y2="12"/>
                <line x1="21" y1="12" x2="23" y2="12"/>
                <line x1="4.22" y1="19.78" x2="5.64" y2="18.36"/>
                <line x1="18.36" y1="5.64" x2="19.78" y2="4.22"/>
            </svg>`,
            moonlight: `<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/>
            </svg>`,
            madness: `<svg width="24" height="24" viewBox="0 0 24 24" fill="currentColor">
                <path d="M12 2c.4 2.8 2.2 4.6 3.9 6.2C17.8 10 19 11.8 19 14a7 7 0 1 1-14 0c0-2.4 1.4-4.4 3.2-6.1C9.9 6.5 11.4 4.6 12 2z"/>
                <path d="M12 11c.3 1.2 1 2 1.9 2.8.8.7 1.3 1.5 1.3 2.5a3.2 3.2 0 0 1-6.4 0c0-1 .5-1.9 1.4-2.6.8-.7 1.5-1.5 1.8-2.7z" opacity="0.55"/>
            </svg>`
        };

        const VALID = ['pinksparkle', 'moonlight', 'madness'];

        function applyTheme(theme, source) {
            document.body.classList.remove('moonlight-theme', 'madness-theme');

            if (theme === 'moonlight') {
                document.body.classList.add('moonlight-theme');
            } else if (theme === 'madness') {
                document.body.classList.add('moonlight-theme', 'madness-theme');
            }

            if (logoImg && logos[theme]) logoImg.src = logos[theme];
            (themeBtn.querySelector('.f3d-layer') || themeBtn).innerHTML = icons[theme] || icons.pinksparkle;

            document.querySelectorAll('.theme-dropdown__item').forEach(item => {
                item.classList.toggle('is-active', item.dataset.theme === theme);
            });

            try {
                window.dispatchEvent(new CustomEvent('dustore:themechange', {
                    detail: { theme: theme, source: source || 'load' }
                }));
            } catch (e) {}
        }

        let savedTheme = localStorage.getItem('dustore_theme') || 'pinksparkle';
        if (savedTheme === 'appollo') savedTheme = 'pinksparkle';
        if (VALID.indexOf(savedTheme) === -1) savedTheme = 'pinksparkle';
        localStorage.setItem('dustore_theme', savedTheme);

        applyTheme(savedTheme);

        themeBtn.addEventListener('click', function(e) {
            e.stopPropagation();
            const isOpen = themeDropdown.classList.toggle('open');
            themeBtn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
        });

        document.querySelectorAll('.theme-dropdown__item').forEach(item => {
            item.addEventListener('click', function(e) {
                e.preventDefault();
                e.stopPropagation();
                const theme = this.dataset.theme;
                if (VALID.indexOf(theme) === -1) return;
                localStorage.setItem('dustore_theme', theme);
                applyTheme(theme, 'user');
                themeDropdown.classList.remove('open');
                themeBtn.setAttribute('aria-expanded', 'false');
            });
        });

        document.addEventListener('click', function(e) {
            if (!themeDropdown.contains(e.target)) {
                themeDropdown.classList.remove('open');
                themeBtn.setAttribute('aria-expanded', 'false');
            }
        });
    })();
</script>
        <script>
            document.addEventListener('DOMContentLoaded', function() {

                const burger = document.getElementById('burger');
                const leftMenu = document.querySelector('.buttons-left');

                if (burger && leftMenu) {
                    burger.addEventListener('click', function(e) {
                        e.stopPropagation();
                        leftMenu.classList.toggle('mobile-open');
                        closeUserMenu();
                    });

                    document.addEventListener('click', function(e) {
                        if (leftMenu.classList.contains('mobile-open') &&
                            !leftMenu.contains(e.target) && !burger.contains(e.target)) {
                            leftMenu.classList.remove('mobile-open');
                        }
                    });

                    window.addEventListener('scroll', function() {
                        if (window.innerWidth <= 900) {
                            leftMenu.classList.remove('mobile-open', 'active');
                            closeUserMenu();
                        }
                    }, { passive: true, capture: true });
                }
                const chip = document.getElementById('userChip');
                const menu = document.getElementById('userMenu');
                const right = document.querySelector('.buttons-right');

                function closeUserMenu() {
                    if (!menu || !chip || menu.hidden) return;
                    menu.hidden = true;
                    chip.setAttribute('aria-expanded', 'false');
                    document.removeEventListener('click', onOutsideClick);
                }

                function onOutsideClick(e) {
                    if (!menu.contains(e.target) && !chip.contains(e.target)) closeUserMenu();
                }

                if (chip && menu && right) {
                    const home = right.parentNode;
                    const mq = window.matchMedia('(max-width: 900px)');
                    const profileBtn = right.querySelector('.button[data-profile-btn], .button[onclick*="/login"]');
                    const profileLabel = profileBtn ? (profileBtn.querySelector('.header-profile-label') || profileBtn) : null;
                    const profileName = profileLabel ? profileLabel.textContent.trim() : '';
                    const isAuth = !!(profileBtn && profileBtn.hasAttribute('data-profile-btn'));

                    chip.addEventListener('click', function(e) {
                        e.stopPropagation();
                        if (menu.hidden) {
                            menu.hidden = false;
                            chip.setAttribute('aria-expanded', 'true');
                            leftMenu?.classList.remove('mobile-open', 'active');
                            document.addEventListener('click', onOutsideClick);
                        } else {
                            closeUserMenu();
                        }
                    });

                    menu.addEventListener('click', function(e) {
                        if (e.target.closest('.button')) closeUserMenu();
                    });

                    function applyLayout() {
                        if (mq.matches) {
                            if (right.parentNode !== menu) menu.appendChild(right);
                            if (profileLabel && isAuth) profileLabel.textContent = 'Мой профиль';
                        } else {
                            if (right.parentNode !== home) home.appendChild(right);
                            if (profileLabel) profileLabel.textContent = profileName;
                            closeUserMenu();
                        }
                    }

                    mq.addEventListener('change', applyLayout);
                    applyLayout();
                }
            });
        </script>

        <script>
            function updateUnreadCount() {
                fetch('/chat/api.php?action=unread_total')
                    .then(r => r.json())
                    .then(data => {
                        if (data.ok) {
                            const badge = document.getElementById('msgBadge');
                            if (badge && data.total > 0) {
                                badge.textContent = data.total > 99 ? '99+' : data.total;
                                badge.style.display = 'block';
                            } else if (badge) {
                                badge.style.display = 'none';
                            }
                        }
                    })
                    .catch(() => {});
            }

            document.addEventListener('DOMContentLoaded', updateUnreadCount);

            setInterval(updateUnreadCount, 10000);

            document.addEventListener('visibilitychange', function() {
                if (!document.hidden) {
                    updateUnreadCount();
                }
            });
        </script>

        <script>
            (function() {
                let targetScrollY = window.scrollY;
                let currentScrollY = window.scrollY;
                let isScrolling = false;
                const easing = 0.12; 
                function hasOwnScrollableArea(element) {
                    while (element && element !== document.body) {
                        const style = window.getComputedStyle(element);
                        const overflowY = style.overflowY;
                        if (overflowY === 'auto' || overflowY === 'scroll') {
                            if (element.scrollHeight > element.clientHeight) {
                                return true;
                            }
                        }
                        element = element.parentElement;
                    }
                    return false;
                }

                document.addEventListener('wheel', function(e) {
                    if (hasOwnScrollableArea(e.target)) {
                        return; 
                    }

                    e.preventDefault();
                    targetScrollY += e.deltaY;

                    const maxScroll = document.documentElement.scrollHeight - window.innerHeight;
                    targetScrollY = Math.max(0, Math.min(targetScrollY, maxScroll));

                    if (!isScrolling) {
                        isScrolling = true;
                        requestAnimationFrame(smoothScroll);
                    }
                }, {
                    passive: false
                });

                function smoothScroll() {
                    const diff = targetScrollY - currentScrollY;

                    if (Math.abs(diff) < 0.5) {
                        currentScrollY = targetScrollY;
                        window.scrollTo(0, currentScrollY);
                        isScrolling = false;
                        return;
                    }

                    currentScrollY += diff * easing;
                    window.scrollTo(0, currentScrollY);
                    requestAnimationFrame(smoothScroll);
                }
            })();
        </script>

<script>
(function () {
  var overlay = document.getElementById('pageTransition');
  if (!overlay) return;

  var isTransitioning = false;

  function isSameOrigin(href) {
    try { return new URL(href, location.href).origin === location.origin; }
    catch (e) { return false; }
  }

  function urlFromOnclickAttr(onclick) {
    var m = onclick.match(/location\.href\s*=\s*['"]([^'"]+)['"]/);
    return m ? m[1] : null;
  }

  function resolveNavTarget(e) {
    var a = e.target.closest('a[href]');
    if (a) {
      if (a.target === '_blank') return null;
      if (a.hasAttribute('download')) return null;
      if (!isSameOrigin(a.href)) return null;
      var u = new URL(a.href, location.href);
      if (u.pathname === location.pathname && u.search === location.search) return null;
      return u.href;
    }
    var el = e.target.closest('[onclick]');
    if (el) {
      var onclick = el.getAttribute('onclick') || '';
      var url = urlFromOnclickAttr(onclick);
      if (!url) return null;
      if (!isSameOrigin(url)) return null;
      var abs = new URL(url, location.href).href;
      if (abs === location.href) return null;
      return abs;
    }
    return null;
  }

  document.addEventListener('click', function (e) {
    if (e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
    if (isTransitioning) return;

    var target = resolveNavTarget(e);
    if (!target) return;

    // Стоп оригинальной навигации и inline-обработчикам (button onclick=...).
    e.preventDefault();
    e.stopImmediatePropagation();
    isTransitioning = true;

    // 1. Плавно уходим в тёмный блюр.
    overlay.classList.add('is-active');

    // 2. Параллельно ставим флаг для новой страницы (с меткой времени).
    try { sessionStorage.setItem('dustore_page_transition_ts', String(Date.now())); } catch (err) {}

    // 3. Когда штора полностью встала — навигируем.
    var navigated = false;
    function go() {
      if (navigated) return;
      navigated = true;
      location.href = target;
    }
    overlay.addEventListener('transitionend', function onEnd(ev) {
      if (ev.propertyName !== 'opacity') return;
      overlay.removeEventListener('transitionend', onEnd);
      go();
    });
    // Страховка: если transitionend не пришёл (например, transition отключён
    // prefers-reduced-motion-ом или свойством) — не ждём вечно.
    setTimeout(go, 500);
  }, { capture: true });

  // Возврат через bfcache — сбрасываем всё в исходное.
  window.addEventListener('pageshow', function (e) {
    if (!e.persisted) return;
    try { sessionStorage.removeItem('dustore_page_transition_ts'); } catch (err) {}
    overlay.classList.remove('is-active', 'is-instant', 'is-revealing');
    isTransitioning = false;
  });
})();
</script>

</body>

</html>
