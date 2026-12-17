<?php
session_start();
require_once('swad/config.php');
require_once('swad/controllers/game.php');
require_once __DIR__ . '/swad/controllers/deplex_web.php';
require_once __DIR__ . '/swad/controllers/trailer_embed.php';
require_once __DIR__ . '/swad/controllers/og.php';

$db  = new Database();
$pdo = $db->connect();

$game_id = $_GET['name'] ?? '';
if ($game_id <= 0) { header('Location: /explore'); exit(); }

$gameController = new Game();
$game = $gameController->getGameById($game_id);

if (!$game) { header('Location: /explore'); exit(); }

$viewerStudio = (int)($_SESSION['studio_id'] ?? 0);
$isAdminView  = ((int)($_SESSION['USERDATA']['global_role'] ?? 0)) === -1;
$viewerUserId = (int)($_SESSION['USERDATA']['id'] ?? 0);
$gameStudio   = (int)($game['developer'] ?? 0);

/* Было: владение определялось ТОЛЬКО по $_SESSION['studio_id'].
   Эта переменная ставится при выборе студии в консоли разработчика
   (/devs/select) и живёт в рамках сессии. Кто зашёл на сайт обычным входом
   и не заглядывал в консоль, студии в сессии не имеет — и собственная
   неопубликованная игра для него «чужая»: редирект на витрину, ни страницы
   билда, ни отзывов, ни кнопки «Опубликовать».
   Отсюда жалоба «режим разработчика куда-то делся»: он не делся, он
   зависел от того, заходил ли человек в консоль в этой же сессии.

   Теперь принадлежность берётся из БД — владелец студии или её сотрудник.
   Сессионная переменная осталась как быстрый путь: если она есть и совпадает,
   в базу не ходим вовсе. */
$isOwnerView = $isAdminView
            || ($viewerStudio > 0 && $gameStudio === $viewerStudio)
            || ($viewerUserId > 0 && $gameStudio > 0
                && viewer_owns_studio($pdo, $viewerUserId, $gameStudio));

/**
 * Владелец студии или её сотрудник.
 * staff.telegram_id BIGINT против users.telegram_id VARCHAR(32) — джойнить
 * напрямую нельзя, индекс при неявном касте не используется. Два запроса.
 */
function viewer_owns_studio(PDO $pdo, int $userId, int $studioId): bool
{
    static $cache = [];
    $k = "$userId:$studioId";
    if (isset($cache[$k])) return $cache[$k];

    $o = $pdo->prepare("SELECT 1 FROM studios WHERE id = ? AND owner_id = ? LIMIT 1");
    $o->execute([$studioId, $userId]);
    if ($o->fetchColumn()) return $cache[$k] = true;

    $t = $pdo->prepare("SELECT telegram_id FROM users WHERE id = ? LIMIT 1");
    $t->execute([$userId]);
    $tg = $t->fetchColumn();
    if ($tg === false || $tg === null || $tg === '') return $cache[$k] = false;

    $s = $pdo->prepare("SELECT 1 FROM staff WHERE org_id = ? AND telegram_id = ? LIMIT 1");
    $s->execute([$studioId, $tg]);
    return $cache[$k] = (bool)$s->fetchColumn();
}

$isPublished  = strtolower($game['status'] ?? '') === 'published';
$isHidden     = !empty($game['hidden']);

$previewToken = (string)($_GET['preview'] ?? '');
$isPreview    = $previewToken !== '' && !empty($game['preview_token'])
             && hash_equals((string)$game['preview_token'], $previewToken)
             && !empty($game['preview_expires']) && strtotime($game['preview_expires']) > time();

date_default_timezone_set('Europe/Moscow');

/* Джем: игра прикреплена к спринту → открыта на время голосования, даже если status='draft'. */
$jamInfo = null;
$isJamVisible = false;

$jq = $pdo->prepare("
    SELECT s.id, s.title, s.voting_start, s.voting_end, s.status AS sprint_status
    FROM games g
    JOIN sprints s ON s.id = g.sprint_id
    WHERE g.id = ?
    LIMIT 1");
$jq->execute([$game_id]);
$jamInfo = $jq->fetch(PDO::FETCH_ASSOC) ?: null;

if ($jamInfo) {
    $modOk = strtolower((string)($game['moderation_status'] ?? '')) === 'approved';
    $vs    = $jamInfo['voting_start'] ? strtotime($jamInfo['voting_start']) : null;
    $ve    = $jamInfo['voting_end']   ? strtotime($jamInfo['voting_end'])   : null;
    $nowTs = time();
    /* Было: $windowOpen с ВЕРХНЕЙ границей по voting_end.
       Работа джема почти всегда лежит со status='draft' — в магазин её не
       публикуют. Значит после окончания голосования $storeVisible = false
       и $isJamVisible = false одновременно, страница уходила редиректом
       на /explore. Именно это и видели «отдельные люди»: у них страницы
       работ джема, окно которого уже закрылось, открывали витрину.
       У админа всё работало, потому что $isOwnerView обходит проверку.

       Ссылки на такие страницы живут в результатах джема, в анонсах и в
       чужих сообщениях — закрывать их по таймеру нельзя. Оставляем нижнюю
       границу (до старта голосования работу показывать рано) и убираем
       верхнюю: открылась однажды — доступна дальше. */
    $jamStarted   = (!$vs || $vs <= $nowTs);
    $isJamVisible = $modOk && $jamStarted;
}

$storeVisible    = $isPublished && !$isHidden;
$publiclyVisible = $storeVisible || $isJamVisible;

// Не публична → пускаем только владельца/админа или по валидной превью-ссылке.
if (!$publiclyVisible && !$isOwnerView && !$isPreview) { header('Location: /explore'); exit(); }

// Плашку «предпросмотр» показываем только если игра открыта не по джем-правилу.
$isPreviewMode = !$storeVisible && !$isJamVisible;

$stmt = $pdo->prepare("SELECT COUNT(*) FROM library WHERE game_id = ?");
$stmt->execute([$game_id]);
$downloaded = (int)$stmt->fetchColumn();

$stmt = $pdo->prepare("SELECT * FROM studios WHERE name = ?");
$stmt->execute([$game['studio_name']]);
$studio_payment_data = $stmt->fetch(PDO::FETCH_ASSOC);
$stpd = $studio_payment_data;

$userRating = 0;
if (!empty($_SESSION['USERDATA']['id'])) {
    $userRating = $gameController->userHasRated($game_id, $_SESSION['USERDATA']['id']) ?? 0;
}

$screenshots  = json_decode($game['screenshots'],  true) ?: [];
/* Вертикальные скриншоты мобильных билдов (game_builds, iOS/Android) — раньше нигде не выводились. */
$mobShots = [];   // [['path'=>..., 'platform'=>...], ...]
try {
    $mb = $pdo->prepare("SELECT platform, screenshots FROM game_builds WHERE game_id = ? AND platform IN ('Android','iOS') ORDER BY platform");
    $mb->execute([$game_id]);
    foreach ($mb->fetchAll(PDO::FETCH_ASSOC) as $r_) {
        foreach (json_decode((string)($r_['screenshots'] ?? ''), true) ?: [] as $x_) {
            if (!empty($x_['path'])) $mobShots[] = ['path' => $x_['path'], 'platform' => $r_['platform']];
        }
    }
} catch (\Throwable $e) { }
$features     = json_decode($game['features'],     true) ?: [];
$requirements = json_decode($game['requirements'], true) ?: [];
$achievements = json_decode($game['achievements'], true) ?: [];
$badges       = !empty($game['badges'])    ? explode(',', $game['badges'])    : [];
$platforms    = !empty($game['platforms']) ? explode(',', $game['platforms']) : [];

/* Ownership */
$isOwned = false;
$purchasedDate = null;
if (!empty($_SESSION['USERDATA']['id'])) {
    $stmt = $pdo->prepare("SELECT 1, date FROM library WHERE player_id = ? AND game_id = ? LIMIT 1");
    $stmt->execute([$_SESSION['USERDATA']['id'], $game_id]);
    $res = $stmt->fetch();
    $isOwned = (bool)($res['1'] ?? false);
    if ($isOwned && !empty($res['date'])) {
        $dt = new DateTime($res['date']);
        $months = ['January'=>'января','February'=>'февраля','March'=>'марта','April'=>'апреля',
                   'May'=>'мая','June'=>'июня','July'=>'июля','August'=>'августа',
                   'September'=>'сентября','October'=>'октября','November'=>'ноября','December'=>'декабря'];
        $purchasedDate = $dt->format('d') . ' ' . $months[$dt->format('F')] . ' ' . $dt->format('Y');
    }
}

/* Library check */
$userHasGame = false;
if (!empty($_SESSION['USERDATA']['id'])) {
    $stmt = $pdo->prepare("SELECT id FROM library WHERE player_id = ? AND game_id = ?");
    $stmt->execute([$_SESSION['USERDATA']['id'], $game_id]);
    $userHasGame = (bool)$stmt->fetch();
}

$ratingData = $gameController->getAverageRating($game_id);

$expertPicks = [];
if ($jamInfo) {
    try {
        $ep = $pdo->prepare("
            SELECT COALESCE(se.external_name, u.username, 'Эксперт') AS name
            FROM sprint_expert_picks p
            JOIN sprint_experts se ON se.id = p.expert_id
            LEFT JOIN users u ON u.id = se.user_id
            WHERE p.game_id = ?");
        $ep->execute([$game_id]);
        $expertPicks = $ep->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {}
}

$platformsNorm = array_map(fn($p) => strtolower(trim($p)), $platforms);
$isWeb      = in_array('web', $platformsNorm) && count(array_filter($platformsNorm, fn($p) => $p !== 'web')) === 0;
/* $hasWeb — тег "web" среди прочих (не обязательно единственный). Отдельно
   от $isWeb: тот завязан на доступ к отзывам ($userCanReview ниже) и его
   семантику («чисто веб-игра») трогать не стали. $hasWeb решает только,
   какую кнопку показать основной в карточке покупки — если тег веб есть
   вообще, играть в браузере можно, даже если игра ещё и на Windows. */
$hasWeb     = in_array('web', $platformsNorm);
$hasAndroid = in_array('android', $platformsNorm);
$hasIos     = in_array('ios', $platformsNorm);
/* Десктоп — только если он реально заявлен. Без этого игра «только iOS/Android»
   получала кнопку «Скачать для Windows» (ОС выбиралась по User-Agent, а не по тегам игры).
   Игра вообще без распознанных тегов — старое поведение (считаем десктопной). */
$hasDesktop  = (bool)array_intersect($platformsNorm, ['windows', 'macos', 'linux']);
$showDesktop = $hasDesktop || (!$hasAndroid && !$hasIos && !$hasWeb);
$onlyAndroid = $hasAndroid && !$hasDesktop && !$hasWeb;   // Android(+iOS) без десктопа и веба

/* Review access: logged in AND (owns game OR web-only) */
$userCanReview = !empty($_SESSION['USERDATA']['id']) && ($isWeb || $userHasGame);

/* Вишлист / лайк. Раньше считался только для анонсов — теперь общий
   механизм для всех игр: $showWishlist решает лишь какую обвязку рисовать
   (большую карточку анонса с датой или маленькое сердечко у кнопки покупки),
   но обе используют одну и ту же таблицу wishlists и toggle-эндпоинт. */
$isInWishlist  = false;
$showWishlist  = !empty($game['announce_enabled']);
$wlc = $pdo->prepare("SELECT COUNT(*) FROM wishlists WHERE game_id = ?");
$wlc->execute([$game_id]);
$wishlistCount = (int)$wlc->fetchColumn();
if (!empty($_SESSION['USERDATA']['id'])) {
    $wlu = $pdo->prepare("SELECT id FROM wishlists WHERE user_id = ? AND game_id = ?");
    $wlu->execute([$_SESSION['USERDATA']['id'], $game_id]);
    $isInWishlist = (bool)$wlu->fetch();
}

function formatFileSize($bytes) {
    if ($bytes < 1024)       return $bytes . ' Б';
    if ($bytes < 1048576)    return round($bytes / 1024, 2) . ' КБ';
    if ($bytes < 1073741824) return round($bytes / 1048576, 2) . ' МБ';
    return round($bytes / 1073741824, 2) . ' ГБ';
}

$platformLabels = ['windows'=>'Windows','linux'=>'Linux','macos'=>'macOS','android'=>'Android','ios'=>'iOS','web'=>'Web'];
$platformStr = implode(', ', array_map(fn($p) => $platformLabels[$p] ?? ucfirst($p), $platformsNorm));

$isPaid = ($game['price'] ?? 0) > 0;
/* Цена для игрока = цена разработчика + комиссия платформы (MON_PLATFORM_FEE_PCT от неё).
   Считает mon_price_breakdown() — та же функция, что и при создании платежа, поэтому
   карточка, модалка и сумма в банке не расходятся. Суммы в копейках. */
require_once __DIR__ . '/swad/controllers/mon/lib.php';
require_once __DIR__ . '/swad/controllers/mon/price.php';
$pb      = $isPaid ? mon_price_breakdown($game) : null;
$gpPrice = $isPaid ? $pb['total'] / 100 : 0;   // ₽, для старых мест, где $gpPrice ещё читают

/* embed=1 — страница грузится в <iframe> (сейчас: правая панель «Моей
   коллекции», library.php). Логика владения/скачивания/цены та же самая —
   меняется только то, что НЕ дублируем сайтовый хедер/футер внутри чужого
   хедера. Специально сделано так, а не отдельным шаблоном: что бы сюда ни
   добавили позже (новое поле, кнопка, виджет) — в библиотеке оно появится
   само, без второй копии для синхронизации. */
$isEmbed = !empty($_GET['embed']);

/* ── ХАБ ИГРЫ (Fid Core): стена, обсуждения, DustHunt, статистика, модераторы ── */
require_once __DIR__ . '/swad/fx/pages.php';
Fx::use($pdo);
$fxId      = (int)$game_id;
$fxViewer  = Fx::uid();
$fxRole    = FxAuth::gameRole($fxId, $fxViewer);                    // admin | owner | staff | mod | null
$fxOwner   = in_array($fxRole, ['admin', 'owner'], true);           // шестерёнки настройки видит только владелец
$fxTeam    = in_array($fxRole, ['admin', 'owner', 'staff'], true);  // может писать от имени студии
$fxStudio  = FxPeople::studio($gameStudio);
$fxMonet   = FxMonet::get($gameStudio);
$fxHunt    = FxHunt::current($fxId, $fxViewer);
$fxStats   = FxStats::game($fxId);
$fxMods    = FxMods::list($fxId);
if (!$isOwnerView) FxStats::bump('game', $fxId);

$fxWall    = FxFeed::wall('game', $fxId, 'wall',  $fxViewer);
$fxForum   = FxFeed::wall('game', $fxId, 'forum', $fxViewer);
FxPosts::view(array_merge(array_column($fxWall['posts'], 'id'), array_column($fxForum['posts'], 'id')));
$fxTabs    = ['about' => ['gamepad', 'Об игре'], 'feed' => ['chat', 'Лента'], 'forum' => ['branch', 'Обсуждения'], 'reviews' => ['star', 'Отзывы']];
$fxTab     = (string)($_GET['tab'] ?? '');
if (!isset($fxTabs[$fxTab])) $fxTab = 'about';   // «Об игре» — главная вкладка (скриншоты, трейлер, описание); лента — по ?tab=feed
$fxCtx     = ['viewer' => $fxViewer, 'show_reason' => false, 'wall' => ['type' => 'game', 'id' => $fxId, 'channel' => 'wall'], 'wall_game' => $fxId];
$fxGear    = static fn(string $to, string $label, string $anchor = '', string $cls = 'fx-gear--icon') =>
    $fxOwner ? FxRenderHub::gear(FxPage::console($to, ['game' => $fxId], $anchor), $label, $cls) : '';
$fxSpark   = static fn(array $v, string $cls) => array_sum($v) > 0 ? FxRenderHub::spark($v, $cls) : '<div class="fx-cap">Пока нет данных</div>';
$fxBanner  = $game['banner_url'] ?: ($game['path_to_cover'] ?: '');
$fxArt     = $game['icon_url'] ?: ($game['path_to_cover'] ?: '/swad/static/img/hg-icon.jpg');
$fxShort   = trim((string)($game['short_description'] ?? '')) ?: trim((string)$game['description']);
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dustore — <?= htmlspecialchars($game['name']) ?></title>
    <?= strtolower((string)$game['status']) === 'published' && empty($game['hidden']) ? og_game($game) : '' ?>
    <link rel="stylesheet" href="/swad/css/gamepage.css">
    <?= FxPage::head() ?>
    <link rel="shortcut icon" href="/swad/static/img/logo.svg" type="image/x-icon">
    <script src="/swad/js/CartManager.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
    <style>
        *,*::before,*::after{box-sizing:border-box;}
        :root{
            --primary:#c32178;--primary-d:#74155d;--dark:#0d0118;
            --surface:rgba(255,255,255,.05);--border:rgba(255,255,255,.09);
            --text:#f0e6ff;--muted:rgba(255,255,255,.45);--success:#00ff99;
            --radius:14px;--sidebar-w:320px;
        }
        /* ── BANNER ── */
        .gp-banner{width:100%;height:320px;background-size:cover;background-position:center;background-repeat:no-repeat;position:relative;flex-shrink:0;}
        .gp-banner::after{content:'';position:absolute;inset:0;background:linear-gradient(to bottom,transparent 40%,var(--dark) 100%);}
        @media(max-width:768px){.gp-banner{height:200px;}}
        /* ── LAYOUT ── */
        .gp-wrap{max-width:1200px;margin:0 auto;padding:0 20px 60px;display:grid;
            grid-template-columns:1fr var(--sidebar-w);gap:0 32px;
            grid-template-areas:"header header" "main side";}
        @media(max-width:900px){.gp-wrap{grid-template-columns:1fr;grid-template-areas:"header" "side" "main";}}
        /* ── HEADER ── */
        .gp-header{grid-area:header;display:flex;gap:24px;align-items:flex-end;padding:28px 0 32px;}
        .gp-cover{width:120px;height:120px;border-radius:16px;object-fit:cover;flex-shrink:0;
            border:2px solid var(--border);box-shadow:0 8px 32px rgba(0,0,0,.5);}
        .gp-title-block{flex:1;min-width:0;}
        .gp-title-block h1{font-size:clamp(1.4rem,4vw,2.2rem);font-weight:800;color:#fff;
            letter-spacing:-.02em;margin:0 0 8px;line-height:1.15;}
        .gp-donate-link{font-size:.85rem;color:var(--muted);text-decoration:none;
            display:inline-flex;align-items:center;gap:5px;margin-bottom:10px;}
        .gp-donate-link:hover{color:#fff;}
        .gp-badges{display:flex;flex-wrap:wrap;gap:6px;margin-bottom:14px;}
        .gp-badge{padding:3px 10px;border-radius:20px;font-size:.72rem;font-weight:700;
            letter-spacing:.04em;background:rgba(var(--brand-rgb, 195, 33, 120), .15);border:1px solid rgba(var(--brand-rgb, 195, 33, 120), .3);color:rgb(var(--brand-hi-rgb, 232, 143, 192));}
        .gp-stats{display:flex;gap:20px;flex-wrap:wrap;}
        .gp-stat{text-align:center;}
        .gp-stat-val{font-size:1.05rem;font-weight:700;color:#fff;line-height:1;}
        .gp-stat-lbl{font-size:.72rem;color:var(--muted);margin-top:3px;}

        /* Нудж «оставить оценку» под кнопкой скачивания — показывается JS-ом после клика по скачиванию/запуску. */
        .gp-review-nudge{display:flex;align-items:center;gap:10px;margin-top:12px;padding:10px 14px;
            border-radius:10px;background:rgba(var(--brand-rgb, 195, 33, 120), .1);border:1px solid rgba(var(--brand-rgb, 195, 33, 120), .28);
            font-size:.82rem;color:#e5d9e0;animation:gpNudgeIn .35s ease both;}
        .gp-review-nudge[hidden]{display:none;}
        @keyframes gpNudgeIn{from{opacity:0;transform:translateY(-4px);}to{opacity:1;transform:translateY(0);}}
        .gp-review-nudge .rev-stars{display:flex;gap:2px;}
        .gp-review-nudge .rev-stars span{font-size:18px;color:rgba(255,255,255,.25);cursor:pointer;transition:color .15s;}
        .gp-review-nudge .rev-stars span.highlighted,.gp-review-nudge .rev-stars span:hover{color:#fbbf24;}
        .gp-review-nudge-link{margin-left:auto;color:rgb(var(--brand-hi-rgb, 232, 143, 192));text-decoration:none;font-weight:600;white-space:nowrap;}
        @media(max-width:540px){.gp-header{flex-direction:column;align-items:flex-start;padding-top:16px;}
            .gp-cover{width:90px;height:90px;}}
        /* ── MAIN ── */
        .gp-main{grid-area:main;min-width:0;position:relative;z-index:0;isolation:isolate;}
                .review-foot{display:flex;gap:8px;margin-top:12px;}
.rv-btn{background:rgba(255,255,255,.04);border:1px solid var(--border);color:var(--muted);border-radius:10px;
    padding:5px 12px;font-size:.82rem;cursor:pointer;font-family:inherit;display:inline-flex;align-items:center;gap:6px;transition:all .15s;}
.rv-btn:hover{color:#fff;border-color:rgba(255,255,255,.25);}
.rv-up-active{background:rgba(0,255,153,.12);border-color:rgba(0,255,153,.35);color:var(--success);}
.rv-down-active{background:rgba(255,80,80,.12);border-color:rgba(255,80,80,.35);color:#ff7070;}
.review-edit-btn{background:transparent;border:none;cursor:pointer;font-size:1rem;opacity:.6;transition:opacity .15s;}
.review-edit-btn:hover{opacity:1;}
.review-you{font-size:.68rem;background:rgba(var(--brand-rgb, 195, 33, 120), .18);color:rgb(var(--brand-hi-rgb, 232, 143, 192));padding:1px 7px;border-radius:10px;margin-left:6px;font-weight:700;}
.rev-stars span{font-size:20px;color:rgba(255,255,255,.2);cursor:pointer;transition:color .15s;}
.rev-stars span.highlighted{color:#fbbf24;}
.rev-edit-actions{display:flex;gap:8px;margin-top:10px;}
        .gp-section{margin-bottom:36px;}
        .gp-section-title{font-size:1.1rem;font-weight:700;color:#fff;margin:0 0 16px;
            padding-bottom:10px;border-bottom:1px solid var(--border);}
        .gp-description{font-size:.95rem;color:rgba(255,255,255,.7);line-height:1.75;}
        .gp-features{display:flex;flex-direction:column;gap:12px;}
        .gp-feature{display:flex;gap:14px;align-items:flex-start;background:var(--surface);
            border:1px solid var(--border);border-radius:var(--radius);padding:14px 16px;}
        .gp-feature-icon{font-size:1.5rem;flex-shrink:0;}
        .gp-feature-title{font-weight:600;font-size:.9rem;color:#fff;margin-bottom:3px;}
        .gp-feature-desc{font-size:.82rem;color:var(--muted);line-height:1.5;}
        .gp-trailer{position:relative;padding-bottom:56.25%;height:0;border-radius:var(--radius);
            overflow:hidden;border:1px solid var(--border);}
        .gp-trailer iframe{position:absolute;inset:0;width:100%;height:100%;border:none;}
        .gp-trailer-facade{position:absolute;inset:0;background-size:cover;background-position:center;
            display:flex;align-items:center;justify-content:center;cursor:pointer;background-color:#000;}
        .gp-trailer-facade::before{content:'';position:absolute;inset:0;background:rgba(0,0,0,.28);transition:background .15s;}
        .gp-trailer-facade:hover::before{background:rgba(0,0,0,.15);}
        .gp-trailer-play{position:relative;z-index:1;width:64px;height:64px;border-radius:50%;
            background:rgb(var(--brand-rgb, 195, 33, 120));color:#fff;display:flex;align-items:center;
            justify-content:center;padding-left:4px;transition:transform .15s;box-shadow:0 4px 18px rgba(0,0,0,.4);}
        .gp-trailer-facade:hover .gp-trailer-play{transform:scale(1.08);}
        /* ── SCREENSHOTS ── */
        .gp-screenshots{display:grid;grid-template-columns:repeat(auto-fill,minmax(180px,1fr));gap:10px;}
        .gp-screenshot{aspect-ratio:16/9;border-radius:10px;background-size:cover;
            background-position:center;cursor:zoom-in;border:1px solid var(--border);
            transition:transform .2s,box-shadow .2s;}
        .gp-screenshot:hover{transform:scale(1.03);box-shadow:0 8px 24px rgba(0,0,0,.4);}
        /* ── REQUIREMENTS ── */
        .gp-requirements{display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:10px;}
        .gp-req{background:var(--surface);border:1px solid var(--border);border-radius:var(--radius);padding:12px 14px;}
        .gp-req-label{font-size:.75rem;color:var(--muted);margin-bottom:4px;}
        .gp-req-value{font-size:.9rem;font-weight:600;color:#fff;}
        /* ── REVIEWS ── */
        .review-card{background:var(--surface);border:1px solid var(--border);border-radius:var(--radius);padding:16px;margin-bottom:12px;}
        .review-header{display:flex;justify-content:space-between;align-items:flex-start;gap:12px;margin-bottom:10px;}
        .review-author{display:flex;gap:10px;align-items:center;}
        .review-avatar{width:40px;height:40px;border-radius:50%;object-fit:cover;flex-shrink:0;}
        .review-name{font-weight:600;font-size:.9rem;color:#fff;}
        a.review-name{text-decoration:none;transition:color .15s;}
        a.review-name:hover{color:rgb(var(--brand-hi-rgb, 232, 143, 192));text-decoration:underline;}
        .review-author a{line-height:0;}
        .review-rating{font-size:.8rem;color:#fbbf24;margin-top:2px;}
        .review-date{font-size:.75rem;color:var(--muted);flex-shrink:0;}
        .review-text{font-size:.88rem;color:rgba(255,255,255,.7);line-height:1.6;white-space:pre-line;}
        .review-dev-reply{margin-top:10px;padding:10px 14px;background:rgba(var(--brand-deep-rgb, 116, 21, 93), .12);
            border-left:3px solid var(--primary-d);border-radius:0 8px 8px 0;
            font-size:.84rem;color:rgba(255,255,255,.65);line-height:1.55;white-space:pre-line;}
        .review-dev-badge{font-size:.75rem;font-weight:700;color:rgb(var(--brand-hi-rgb, 232, 143, 192));
            display:flex;align-items:center;gap:4px;margin-bottom:5px;flex-wrap:wrap;}
        .review-dev-meta{font-weight:500;color:var(--muted);}
        .review-form{background:var(--surface);border:1px solid var(--border);
            border-radius:var(--radius);padding:20px;margin-top:20px;
            scroll-margin-top:100px;} /* иначе якорь #review-form-wrap (баннер на
            главной, gp-review-nudge) приземляет форму прямо под sticky-хедер —
            верх формы оказывается перекрыт */
        .review-form h3{margin:0 0 14px;font-size:1rem;color:#fff;}
        .review-form textarea{width:100%;background:rgba(0,0,0,.3);border:1px solid var(--border);
            border-radius:10px;color:#fff;padding:10px 12px;font-size:.9rem;resize:vertical;
            min-height:90px;font-family:inherit;}
        .review-form textarea:focus{outline:none;border-color:var(--primary);}
        #review-stars span{font-size:22px;color:rgba(255,255,255,.2);cursor:pointer;transition:color .15s;}
        #review-stars span.highlighted,#review-stars span:hover{color:#fbbf24;}
        /* ── JAM NOTE (отзывы ≠ оценка джема) ── */
        .gp-jam-note{display:flex;gap:12px;align-items:flex-start;background:rgba(251,191,36,.06);
            border:1px solid rgba(251,191,36,.22);border-radius:var(--radius);padding:14px 16px;margin-bottom:18px;}
        .gp-jam-note-icon{font-size:1.2rem;line-height:1.35;flex-shrink:0;}
        .gp-jam-note-title{font-size:.88rem;font-weight:700;color:#fbbf24;margin-bottom:4px;}
        .gp-jam-note-text{font-size:.82rem;color:rgba(255,255,255,.62);line-height:1.6;}
        .gp-jam-note-link{display:inline-flex;align-items:center;gap:6px;margin-top:8px;font-size:.82rem;
            font-weight:700;color:#fbbf24;text-decoration:none;border-bottom:1px solid rgba(251,191,36,.35);}
        .gp-jam-note-link:hover{color:#fff;border-color:#fff;}
        /* ── SIDEBAR ── */.gp-side{grid-area:side;position:relative;z-index:5;}
        .gp-side-inner{position:sticky;top:20px;z-index:5;display:flex;flex-direction:column;gap:14px;}
        @media(max-width:900px){.gp-side-inner{position:static;}}
        .gp-buy-card{background:var(--surface);border:1px solid var(--border);border-radius:18px;padding:20px;}
        .gp-buy-head{display:flex;align-items:flex-start;justify-content:space-between;gap:10px;margin-bottom:14px;}
        .gp-price-tag{font-size:2rem;font-weight:800;color:#fff;letter-spacing:-.03em;margin-bottom:14px;}
        .gp-price-split{font-size:.78rem;color:var(--muted);margin-top:6px;line-height:1.4;}
        .gp-price-free{color:var(--success);}
        .gp-owned-badge{display:inline-flex;align-items:center;gap:6px;padding:6px 12px;
            border-radius:20px;background:rgba(0,255,153,.1);border:1px solid rgba(0,255,153,.2);
            color:var(--success);font-size:.82rem;font-weight:700;margin-bottom:14px;}
        button.gp-btn{display:flex;align-items:center;justify-content:center;gap:8px;width:100%;
            padding:13px 20px;border-radius:var(--radius);font-size:.95rem;font-weight:700;
            border:none;cursor:pointer;text-decoration:none;transition:transform .15s,box-shadow .15s,background .2s;
            font-family:inherit;margin-bottom:8px;}
        button.gp-btn:last-child{margin-bottom:0;}
        button.gp-btn:active{transform:scale(.97);}
        button.gp-btn-primary{background:linear-gradient(135deg,rgb(var(--brand-rgb, 195, 33, 120)),rgb(var(--brand-deep-rgb, 116, 21, 93)));color:#fff;
            box-shadow:0 4px 20px rgba(var(--brand-rgb, 195, 33, 120), .3);}
        button.gp-btn-primary:hover{box-shadow:0 6px 28px rgba(var(--brand-rgb, 195, 33, 120), .5);}
        button.gp-btn-secondary{background:transparent;border:1px solid var(--border);color:rgba(255,255,255,.7);}
        button.gp-btn-secondary:hover{background:var(--surface);color:#fff;}
        .gp-meta-row{font-size:.8rem;color:var(--muted);line-height:1.8;}
        .gp-dev-card{background:var(--surface);border:1px solid var(--border);border-radius:18px;
            padding:16px 20px;display:grid;align-items:center;gap:14px;justify-items: center;
            transition:border-color .2s;text-decoration:none;}
        .gp-dev-icon{font-size:1.8rem;flex-shrink:0;}
        .gp-dev-name{font-weight:700;font-size:.95rem;color:#fff;}
        .gp-dev-since{font-size:.78rem;color:var(--muted);margin-top:2px;}
        .gp-info-card{background:var(--surface);border:1px solid var(--border);border-radius:18px;padding:16px 20px;}
        .gp-info-card h3{font-size:.85rem;color:var(--muted);margin:0 0 12px;
            text-transform:uppercase;letter-spacing:.06em;}
        .gp-info-row{display:flex;justify-content:space-between;gap:12px;padding:8px 0;
            font-size:.85rem;border-bottom:1px solid var(--border);}
        .gp-info-row:last-child{border-bottom:none;padding-bottom:0;}
        .gp-info-label{color:var(--muted);}
        .gp-info-val{color:#fff;font-weight:500;text-align:right;}
        .gp-achievements{display:grid;grid-template-columns:repeat(2,1fr);gap:8px;}
        .gp-achievement{background:rgba(0,0,0,.2);border:1px solid var(--border);
            border-radius:10px;padding:10px;text-align:center;}
        .gp-achievement-icon{font-size:1.6rem;}
        .gp-achievement-name{font-size:.75rem;color:var(--muted);margin-top:4px;}
        .gp-subscription-note{font-size:.8rem;color:var(--muted);display:flex;align-items:center;gap:6px;padding:8px 0 0;}
        .gp-no-file{color:#f59e0b;font-size:.85rem;margin-bottom:8px;}
        /* ── ANDROID ── */
        .gp-btn-android{display:flex;align-items:center;justify-content:center;gap:10px;width:100%;
            padding:13px 20px;background:linear-gradient(135deg,#16a34a,#15803d);color:#fff;
            font-size:.95rem;font-weight:700;border:none;border-radius:var(--radius);cursor:pointer;
            text-decoration:none;font-family:inherit;transition:transform .15s,box-shadow .15s;
            box-shadow:0 4px 18px rgba(22,163,74,.3);}
        .gp-btn-android:hover{box-shadow:0 6px 26px rgba(22,163,74,.5);}
        .gp-btn-android:active{transform:scale(.97);}
        .gp-apk-btn-wrap{position:relative;margin-bottom:8px;}
        .gp-qr-popup{position:absolute;bottom:calc(100% + 12px);left:50%;
            transform:translateX(-50%) translateY(6px);background:#fff;border-radius:14px;
            padding:14px 14px 10px;text-align:center;box-shadow:0 12px 40px rgba(0,0,0,.5);
            z-index:200;width:210px;opacity:0;pointer-events:none;transition:opacity .2s,transform .2s;}
        .gp-qr-popup::after{content:'';position:absolute;top:100%;left:50%;transform:translateX(-50%);
            border:8px solid transparent;border-top-color:#fff;}
        @media(hover:hover) and (pointer:fine){
            .gp-apk-btn-wrap:hover .gp-qr-popup{opacity:1;transform:translateX(-50%) translateY(0);pointer-events:auto;}}
        .gp-qr-title{font-size:.72rem;font-weight:700;color:#1a0a2a;margin-bottom:10px;line-height:1.3;}
        #apkQrCode canvas,#apkQrCode img{border-radius:6px;display:block;margin:0 auto;}
        .gp-qr-hint{font-size:.65rem;color:#888;margin-top:8px;}
        .gp-apk-progress{display:none;flex-direction:column;gap:6px;margin-bottom:8px;}
        .gp-apk-progress.show{display:flex;}
        .gp-apk-track{height:5px;background:rgba(255,255,255,.1);border-radius:100px;overflow:hidden;}
        .gp-apk-fill{height:100%;background:linear-gradient(90deg,#16a34a,#4ade80);border-radius:100px;width:0%;transition:width .25s;}
        .gp-apk-label{font-size:.75rem;color:var(--muted);text-align:center;}
        .gp-android-steps{display:flex;flex-direction:column;gap:7px;padding-top:4px;border-top:1px solid rgba(66,211,125,.12);}
        .gp-android-step{display:flex;align-items:flex-start;gap:8px;font-size:.78rem;color:var(--muted);line-height:1.4;}
        .step-n{flex-shrink:0;width:18px;height:18px;background:rgba(66,211,125,.15);
            border:1px solid rgba(66,211,125,.3);border-radius:50%;display:flex;align-items:center;
            justify-content:center;font-size:.68rem;font-weight:700;color:#5eed9f;margin-top:1px;}
        .gp-android-card{background:rgba(66,211,125,.06);border:1px solid rgba(66,211,125,.18);
            border-radius:16px;padding:16px;display:flex;flex-direction:column;gap:12px;}
        .gp-android-header{display:flex;align-items:center;gap:10px;}
        .gp-android-icon{font-size:1.6rem;flex-shrink:0;}
        .gp-android-title{font-weight:700;font-size:.9rem;color:#5eed9f;}
        .gp-android-sub{font-size:.75rem;color:var(--muted);margin-top:1px;}
        /* ── LIKE (компактный вишлист) ── */
        .gp-like-btn{flex-shrink:0;width:40px;height:40px;border-radius:50%;display:flex;
            align-items:center;justify-content:center;background:transparent;border:1px solid var(--border);
            color:rgba(255,255,255,.5);font-size:1.15rem;line-height:1;cursor:pointer;text-decoration:none;
            transition:background .2s,border-color .2s,color .2s,transform .15s;}
        .gp-like-btn:hover{border-color:#ffaa00;color:#ffaa00;}
        .gp-like-btn:active{transform:scale(.9);}
        .gp-like-btn-active{background:rgba(255,170,0,.15);border-color:rgba(255,170,0,.5);color:#ffaa00;}
        /* ── ПЛАТФОРМЫ: «также доступна» ── */
        .gp-plat-row{display:flex;gap:8px;flex-wrap:wrap;margin:2px 0 8px;}
        .gp-plat-chip{display:inline-flex;align-items:center;gap:6px;padding:7px 12px;border-radius:100px;
            background:rgba(255,255,255,.04);border:1px solid var(--border);color:rgba(255,255,255,.6);
            font-size:.76rem;font-weight:600;cursor:pointer;text-decoration:none;
            transition:background .15s,border-color .15s,color .15s;}
        .gp-plat-chip:hover{background:var(--surface);border-color:rgba(255,255,255,.25);color:#fff;}
        .gp-plat-chip-icon{font-size:.9rem;}
        /* ── WISHLIST ── */
        .gp-wishlist-card{background:rgba(255,170,0,.06);border:1px solid rgba(255,170,0,.2);
            border-radius:18px;padding:16px 20px;display:flex;flex-direction:column;gap:10px;}
        .gp-announce-badge{font-size:.8rem;color:rgba(255,255,255,.55);display:flex;align-items:center;gap:6px;}
        .gp-announce-badge strong{color:#ffaa00;}
        .gp-btn-wishlist{background:transparent;border:1px solid rgba(255,170,0,.4);color:#ffaa00;
            transition:background .2s,border-color .2s;}
        .gp-btn-wishlist:hover{background:rgba(255,170,0,.1);border-color:#ffaa00;}
        .gp-btn-wishlist-active{background:rgba(255,170,0,.15);border:1px solid rgba(255,170,0,.5);
            color:#ffaa00;font-weight:700;}
        .gp-btn-wishlist-active:hover{background:rgba(255,80,80,.1);border-color:rgba(255,80,80,.4);color:#ff7070;}
        .gp-wishlist-count{font-size:.78rem;color:rgba(255,255,255,.4);text-align:center;}
        /* ── LIGHTBOX ── */
        .lightbox{position:fixed;inset:0;z-index:99999;background:rgba(0,0,0,.92);
            display:flex;align-items:center;justify-content:center;}
        .lightbox img{max-width:88%;max-height:88%;object-fit:contain;border-radius:8px;}
        .lb-btn{position:absolute;top:50%;transform:translateY(-50%);
            background:rgba(255,255,255,.1);border:none;color:#fff;
            width:48px;height:48px;border-radius:50%;cursor:pointer;font-size:20px;
            display:flex;align-items:center;justify-content:center;
            transition:background .2s;z-index:1;}
        .lb-btn:hover{background:rgba(255,255,255,.22);}
        .lb-prev{left:16px;} .lb-next{right:16px;}
        .lb-close{position:absolute;top:16px;right:16px;background:rgba(255,255,255,.1);
            border:none;color:#fff;width:40px;height:40px;border-radius:50%;cursor:pointer;
            font-size:18px;display:flex;align-items:center;justify-content:center;}
        .lb-close:hover{background:rgba(255,255,255,.2);}
        .lb-counter{position:absolute;bottom:20px;left:50%;transform:translateX(-50%);
            font-size:.8rem;color:rgba(255,255,255,.5);background:rgba(0,0,0,.4);
            padding:4px 12px;border-radius:20px;}
        /* ── MODAL ── */
        .modal{display:none;position:fixed;inset:0;z-index:9998;background:rgba(0,0,0,.75);
            backdrop-filter:blur(4px);align-items:center;justify-content:center;padding:20px;}
        .modal.is-open{display:flex;}
        .modal-content{background:#180626;border:1px solid var(--border);border-radius:20px;
            max-width:640px;width:100%;max-height:85vh;overflow-y:auto;padding:32px;position:relative;}
        .modal-close{position:absolute;top:14px;right:14px;width:32px;height:32px;
            background:var(--surface);border:none;border-radius:50%;color:var(--muted);
            cursor:pointer;font-size:16px;display:flex;align-items:center;justify-content:center;}
        .modal-close:hover{background:rgba(255,255,255,.1);color:#fff;}
        .offer-content h2{font-size:1.2rem;margin:0 0 20px;color:#fff;}
        .offer-content h3{font-size:.9rem;color:var(--primary);margin:18px 0 6px;}
        .offer-content p{font-size:.85rem;color:var(--muted);line-height:1.6;margin-bottom:4px;}
    </style>
</head>
<body<?= $isEmbed ? ' class="gp-embed"' : '' ?>>
    <?php if (!$isEmbed): ?>
        <?php require_once('swad/static/elements/header.php'); ?>
    <?php endif; ?>
    <?php if (!empty($isPreviewMode)): ?>
    <div style="background:#c32178;color:#fff;text-align:center;padding:10px 16px;font-size:13px;font-weight:600;">
        👁 Предпросмотр — игра <?= $isHidden ? 'скрыта из магазина' : 'ещё не опубликована' ?>. Видна только вам и по временной ссылке.
    </div>
    <?php endif; ?>
    <main>
        <?= FxPage::body() ?>
        <div class="fx fx-hub" data-game="<?= $fxId ?>">

            <!-- ══ БАННЕР ══ -->
            <section class="fx-banner">
                <div class="fx-banner__bg<?= $game['banner_url'] ? '' : ' fx-banner__bg--soft' ?>"<?= $fxBanner ? ' style="--bn:url(\'' . htmlspecialchars($fxBanner, ENT_QUOTES) . '\')"' : '' ?>></div>
                <?php if ($fxOwner): ?>
                    <div class="fx-gear-wrap"><?= FxRenderHub::gear(FxPage::console('edit', ['game' => $fxId], 'name'), 'Настроить страницу игры') ?></div>
                <?php endif; ?>
                <div class="fx-banner__in">
                    <div class="fx-banner__id">
                        <div class="fx-icon fx-px" style="background-image:url('<?= htmlspecialchars($fxArt, ENT_QUOTES) ?>')" role="img" aria-label="<?= htmlspecialchars($game['name']) ?>"></div>
                        <div class="fx-banner__t">
                            <h1><?= htmlspecialchars($game['name']) ?></h1>
                            <div class="fx-banner__by">
                                <span>от</span>
                                <a href="/d/<?= htmlspecialchars($game['studio_slug']) ?>"><?= htmlspecialchars($game['studio_name']) ?></a>
                                <?= FxRender::verified($fxStudio['verified'] ?? null) ?>
                            </div>
                            <?php if ($fxShort !== ''): ?><p class="fx-banner__d"><?= htmlspecialchars($fxShort) ?></p><?php endif; ?>
                            <div class="fx-chips">
                                <?php if ($ratingData['count'] > 0): ?>
                                    <span class="fx-chip" title="Оценок: <?= (int)$ratingData['count'] ?>"><?= fx_icon('star', 'ic--sm') ?><?= htmlspecialchars((string)$ratingData['avg']) ?>/10</span>
                                <?php endif; ?>
                                <?php if (!empty($game['genre'])): ?><span class="fx-chip"><?= htmlspecialchars($game['genre']) ?></span><?php endif; ?>
                                <span class="fx-chip"><?= htmlspecialchars($platformStr) ?></span>
                                <span class="fx-chip"><?= fx_icon('clock', 'ic--sm') ?><?= date('d.m.Y', strtotime($game['release_date'])) ?></span>
                                <?php if (!empty($game['age_rating'])): ?><span class="fx-chip"><?= htmlspecialchars($game['age_rating']) ?></span><?php endif; ?>
                                <?php foreach ($badges as $b): ?><span class="fx-chip"><?= htmlspecialchars(trim($b)) ?></span><?php endforeach; ?>
                                <?php if ($jamInfo): ?>
                                    <a class="fx-chip fx-chip--gold" href="/jams/vote.php?id=<?= (int)$jamInfo['id'] ?>"><?= fx_icon('trophy', 'ic--sm') ?>Джем: <?= htmlspecialchars($jamInfo['title']) ?></a>
                                    <?php foreach ($expertPicks as $ep_): ?><span class="fx-chip fx-chip--gold"><?= fx_icon('award', 'ic--sm') ?>Выбор эксперта: <?= htmlspecialchars($ep_['name']) ?></span><?php endforeach; ?>
                                <?php endif; ?>
                                <?php if (!empty($fxMonet['donate_on']) && !empty($fxMonet['donate_url'])): ?>
                                    <a class="fx-chip" href="<?= htmlspecialchars($fxMonet['donate_url']) ?>" target="_blank" rel="noopener nofollow"><?= fx_icon('coin', 'ic--sm') ?>Поддержать разработчика</a>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <div class="fx-banner__side">
                        <?= FxRenderHub::huntWidget($fxHunt, $fxOwner ? ['assign_url' => FxPage::console('coop', ['game' => $fxId], 'hunt')] : []) ?>
                    </div>
                </div>
            </section>

            <div class="fx-cols">

            <!-- ══ SIDEBAR ══ -->
            <aside class="fx-side">

                    <!-- Purchase card -->
                    <div class="gp-buy-card">
                        <?php
                        /* Сердечко «сохранить в коллекцию без скачивания» — компактный
                           вариант вишлиста для обычных (не анонсных) игр. Для анонсов
                           уже есть отдельная крупная карточка ниже (gp-wishlist-card,
                           с датой выхода) — второе сердечко рядом с ней было бы дублем,
                           поэтому здесь скрываем. Обе UI используют один toggle. */
                        $showLikeBtn = !$showWishlist;
                        ?>
                        <?php if ($isPaid && !$isOwned): ?>
                            <div class="gp-buy-head">
                                <div>
                                    <div class="gp-price-tag" style="margin-bottom:0;"><?= mon_fmt_rub($pb['total']) ?> ₽</div>
                                    <div class="gp-price-split">
                                        Игра <?= mon_fmt_rub($pb['base']) ?> ₽ + комиссия платформы <?= mon_fmt_rub($pb['fee']) ?> ₽ (<?= (int)MON_PLATFORM_FEE_PCT ?>%)
                                    </div>
                                </div>
                                <?php if ($showLikeBtn): ?><?php include(__DIR__ . '/swad/static/elements/gp_like_button.php'); ?><?php endif; ?>
                            </div>
                            <button class="gp-btn gp-btn-primary" onclick="openPaymentModal()">
                                Купить за <?= mon_fmt_rub($pb['total']) ?> ₽
                            </button>
                            <?php if (!empty($game['in_subscription'])): ?>
                                <p class="gp-subscription-note">✔ Включена в подписку</p>
                            <?php endif; ?>
                        <?php else: ?>
                            <div class="gp-buy-head">
                                <?php if ($isOwned): ?>
                                    <div class="gp-owned-badge" style="margin-bottom:0;">✔ В библиотеке<?= $purchasedDate ? ' c ' . htmlspecialchars($purchasedDate) : '' ?></div>
                                <?php else: ?>
                                    <div class="gp-price-tag gp-price-free" style="margin-bottom:0;">Бесплатно</div>
                                <?php endif; ?>
                                <?php if ($showLikeBtn): ?><?php include(__DIR__ . '/swad/static/elements/gp_like_button.php'); ?><?php endif; ?>
                            </div>

                            <?php
                            /* OS для загрузчика. Android-UA тоже содержит "Linux",
                               поэтому исключаем его явно. Раньше os был захардкожен
                               в windows, и на macOS приезжал виндовый установщик. */
                            $ua    = $_SERVER['HTTP_USER_AGENT'] ?? '';
                            $dpxOs = 'windows';
                            if (stripos($ua, 'Macintosh') !== false || stripos($ua, 'Mac OS X') !== false) {
                                $dpxOs = 'macos';
                            } elseif (stripos($ua, 'Linux') !== false && stripos($ua, 'Android') === false) {
                                $dpxOs = 'linux';
                            }
                            /* Посетитель на Windows, а игра только под macOS/Linux → предлагаем
                               первую заявленную ОС, а не «Скачать для Windows». */
                            if ($hasDesktop && !in_array($dpxOs, $platformsNorm, true)) {
                                foreach (['windows', 'macos', 'linux'] as $o_) {
                                    if (in_array($o_, $platformsNorm, true)) { $dpxOs = $o_; break; }
                                }
                            }
                            $distMode = deplex_dist_mode($pdo, (int)$game['id'], $game);
                            $iosApp = null;
                            if ($hasIos) {
                                try {
                                    require_once __DIR__ . '/swad/controllers/ios_source.php';
                                    ios_ensure_tables($pdo);
                                    $iq = $pdo->prepare("SELECT bundle_id, version, build, size FROM ios_app_versions WHERE game_id = ?");
                                    $iq->execute([(int)$game['id']]);
                                    $iv_ = $iq->fetchAll(PDO::FETCH_ASSOC);
                                    usort($iv_, fn($a, $b) => ios_is_newer($a['version'], $a['build'], $b['version'], $b['build']) ? -1 : 1);
                                    $iosApp = $iv_[0] ?? null;
                                } catch (\Throwable $e) { error_log('game.php ios: ' . $e->getMessage()); }
                            }
                            $osLabels = ['windows' => 'Windows', 'macos' => 'macOS', 'linux' => 'Linux'];
                            $osIcons  = ['windows' => '🪟', 'macos' => '🍎', 'linux' => '🐧'];
                            /* Другие заявленные десктоп-теги игры, кроме той ОС, что
                               уже определена основной кнопкой — под них выводим мелкие
                               "также доступна" чипы (только у deplex: там os= реально
                               переключает установщик под конкретную ОС; у обычного zip
                               файл один на всех, отдельных сборок под каждую ОС нет). */
                            $otherDesktopOs = array_filter(
                                ['windows', 'macos', 'linux'],
                                fn($os) => $os !== $dpxOs && in_array($os, $platformsNorm, true)
                            );
                            ?>
                            <?php /* Проверка антивируса поднята ВЫШЕ deplex-ветки.
                                     Раньше deplex перехватывал первым, и ветка
                                     vt_status === 'flagged' была недостижима: игра,
                                     помеченная антивирусом, спокойно отдавала кнопку. */ ?>
                            <?php if (($game['vt_status'] ?? '') === 'flagged'): ?>
                                <div class="gp-no-file" style="color:#ff5f57;">⚠ Скачивание заблокировано антивирусом</div>
                            <?php elseif ($showDesktop && $distMode === 'deplex'): ?>
                                <?php /* Ведём через свой контроллер, а не напрямую на
                                         api.dustore.ru. Прямая ссылка минует сайт, поэтому
                                         строка в `library` не создавалась — а именно её
                                         проверяет $userCanReview. Отсюда и жалоба
                                         «нельзя оставить отзыв к играм через установщик»:
                                         у бесплатной deplex-игры отзыв не мог оставить
                                         вообще никто. */ ?>
                                <a class="gp-btn gp-btn-primary" href="#"
                                    onclick="dpxDownload('/swad/controllers/download_deplex.php?game_id=<?= (int)$game_id ?>&amp;os=<?= $dpxOs ?>');return false;">⬇ Скачать для <?= $osLabels[$dpxOs] ?></a>
                                <?php if ($otherDesktopOs || ($hasAndroid && !empty($game['game_zip_url']))): ?>
                                <div class="gp-plat-row">
                                    <?php foreach ($otherDesktopOs as $os): ?>
                                        <a class="gp-plat-chip" href="#"
                                           onclick="dpxDownload('/swad/controllers/download_deplex.php?game_id=<?= (int)$game_id ?>&amp;os=<?= $os ?>');return false;">
                                            <span class="gp-plat-chip-icon"><?= $osIcons[$os] ?></span>также на <?= $osLabels[$os] ?>
                                        </a>
                                    <?php endforeach; ?>
                                </div>
                                <?php endif; ?>
                                <?php /* Android у deplex-игры раньше вообще не показывался —
                                         эта ветка обрывалась установщиком, не долистывая до
                                         проверки $hasAndroid. APK при этом качается отдельным,
                                         не зависящим от deplex контроллером (download_apk.php
                                         смотрит только на games.game_zip_url), так что если он
                                         реально загружен — честно показываем и его. */ ?>
                                <?php if ($hasAndroid && !empty($game['game_zip_url'])): ?>
                                    <?php include(__DIR__ . '/swad/static/elements/gp_android_secondary.php'); ?>
                                <?php endif; ?>
                            <?php elseif (!empty($game['game_zip_url']) && ($showDesktop || $hasWeb || $hasAndroid)): ?>
                                <?php if ($hasWeb): ?>
                                    <button class="gp-btn gp-btn-primary" onclick="location.href='/webplayer?id=<?= $game_id ?>'">▶ Играть в браузере</button>
                                    <?php if ($hasAndroid): ?>
                                        <?php include(__DIR__ . '/swad/static/elements/gp_android_secondary.php'); ?>
                                    <?php endif; ?>
                                <?php elseif ($onlyAndroid): ?>
                                    <div class="gp-apk-btn-wrap" id="apkBtnWrap">
                                        <a class="gp-btn gp-btn-android" id="apkMainBtn"
                                           href="/swad/controllers/download_apk.php?game_id=<?= $game_id ?>"
                                           onclick="handleApkClick(event)">
                                            <span>📲</span><span>Получить для Android</span>
                                        </a>
                                        <div class="gp-qr-popup">
                                            <div class="gp-qr-title">Сканируй — и скачаешь прямо на телефон</div>
                                            <div id="apkQrCode"></div>
                                            <div class="gp-qr-hint">Открой камеру и наведи на код</div>
                                        </div>
                                    </div>
                                    <div class="gp-apk-progress" id="apkProgress">
                                        <div class="gp-apk-track"><div class="gp-apk-fill" id="apkFill"></div></div>
                                        <div class="gp-apk-label" id="apkLabel">Подготовка…</div>
                                    </div>
                                    <div class="gp-android-steps" style="margin-top:4px">
                                        <div class="gp-android-step"><span class="step-n">1</span><span>Скачай APK на устройство</span></div>
                                        <div class="gp-android-step"><span class="step-n">2</span><span>Проверьте разработчика перед установкой</span></div>
                                    </div>
                                <?php elseif ($hasAndroid): ?>
                                    <button class="gp-btn gp-btn-primary" onclick="location.href='/swad/controllers/download_game.php?game_id=<?= $game_id ?>';if(typeof gpShowReviewNudge==='function')gpShowReviewNudge();">⬇ Скачать для <?= $osLabels[$dpxOs] ?></button>
                                    <?php include(__DIR__ . '/swad/static/elements/gp_android_secondary.php'); ?>
                                <?php else: ?>
                                    <button class="gp-btn gp-btn-primary"
    onclick="dpxDownload('/swad/controllers/download_game.php?game_id=<?= $game_id ?>')">⬇ Скачать для <?= $osLabels[$dpxOs] ?></button>
                                    <!-- <a href="hidl://install?game_id=123&game_name=TestGame&game_url=https://example.com/game.zip&exe=game.exe">Install</a> -->
                                    <!-- <?php
                                    $hidl_url = "hidl://install?game_id=" . urlencode($game_id)
                                            . "&game_name=" . urlencode($game['name'])
                                            . "&game_url=" . urlencode($game['game_zip_url'])
                                            . "&exe=" . urlencode($game['game_exec']);
                                    echo '<button onclick="location.href=\'' . $hidl_url . '\'">Установить через HidL</button>';
                                    ?> -->
                                <?php endif; ?>
                            <?php elseif (!$hasIos): ?>
                                <p class="gp-no-file">Файл игры пока не загружен</p>
                            <?php endif; ?>

                            <?php if ($hasIos && ($game['vt_status'] ?? '') !== 'flagged'): ?>
                                <?php /* iOS: ставится через AltStore (sideloading), сам .ipa напрямую не отдаём. */ ?>
                                <?php if ($iosApp): ?>
                                    <a class="gp-btn gp-btn-primary" href="altstore://source?url=<?= urlencode('https://dustore.ru/source.json') ?>">📲 Установить через AltStore</a>
                                    <div class="gp-meta-row">
                                        iOS · v<?= htmlspecialchars($iosApp['version']) ?> (<?= htmlspecialchars($iosApp['build']) ?>) · <?= formatFileSize((int)$iosApp['size']) ?><br>
                                        Нужен <a href="https://altstore.io" target="_blank" rel="noopener">AltStore</a>. Не открылось — добавьте источник вручную:
                                        <code style="user-select:all;">https://dustore.ru/source.json</code>
                                    </div>
                                <?php elseif (!$hasDesktop && !$hasAndroid && !$hasWeb): ?>
                                    <p class="gp-no-file">iOS-билд пока не загружен</p>
                                <?php endif; ?>
                            <?php endif; ?>

                            <?php if (!$isPaid || $isOwned): ?>
                                <div class="gp-review-nudge" id="gpReviewNudge" hidden>
                                    <span class="gp-review-nudge-q">Как вам игра?</span>
                                    <div class="rev-stars" id="nudgeStars"></div>
                                    <a href="#review-form-wrap" class="gp-review-nudge-link">Написать отзыв →</a>
                                </div>
                            <?php endif; ?>

                            <?php if (!empty($game['game_zip_size'])): ?>
                                <div class="gp-meta-row">
                                    <?php if ($hasWeb): ?>
                                        Веб-игра — скачивание не требуется
                                    <?php else: ?>
                                        Размер: <?= formatFileSize((int)$game['game_zip_size']) ?><br>
                                        <?= $isPaid ? 'Купили' : 'Скачали' ?>: <?= $downloaded ?> раз(а)
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                        <?php endif; ?>
                    <?php include($_SERVER['DOCUMENT_ROOT'] . '/swad/controllers/deplex_scan_widget.php'); ?>
                    <?php include($_SERVER['DOCUMENT_ROOT'] . '/swad/controllers/deplex_download_gate.php'); ?>
                    </div>


                    <!-- Wishlist (анонс) -->
                    <?php if ($showWishlist): ?>
                    <div class="gp-wishlist-card" id="wishlist-card">
                        <div class="gp-announce-badge">
                            🗓
                            <?php if (!empty($game['announce_tbd'])): ?>
                                Дата выхода: <strong>TBD</strong>
                            <?php elseif (!empty($game['announce_date'])): ?>
                                Выход: <strong><?= date('d.m.Y', strtotime($game['announce_date'])) ?></strong>
                            <?php else: ?>
                                Скоро
                            <?php endif; ?>
                        </div>
                        <?php if (!empty($_SESSION['USERDATA']['id'])): ?>
                            <button class="gp-btn <?= $isInWishlist ? 'gp-btn-wishlist-active' : 'gp-btn-wishlist' ?>"
                                    id="wishlist-btn"
                                    onclick="toggleWishlist(<?= $game_id ?>, this)">
                                <?= $isInWishlist ? '♥ В вишлисте' : '♡ Добавить в вишлист' ?>
                            </button>
                        <?php else: ?>
                            <a href="/login" class="gp-btn gp-btn-wishlist">♡ Добавить в вишлист</a>
                        <?php endif; ?>
                        <?php if ($wishlistCount > 0): ?>
                        <div class="gp-wishlist-count">
                            <?= $wishlistCount ?>
                            <?php
                            $n = $wishlistCount;
                            if ($n % 10 === 1 && $n % 100 !== 11) echo 'игрок ждёт';
                            elseif ($n % 10 >= 2 && $n % 10 <= 4 && ($n % 100 < 10 || $n % 100 >= 20)) echo 'игрока ждут';
                            else echo 'игроков ждут';
                            ?>
                        </div>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>

                    <!-- Статистика игры -->
                    <?= FxPages::gameStats($fxStats, $fxOwner, $fxId) ?>

                    <?= FxPages::gameMods($fxMods, $fxOwner, $fxId) ?>

                    <!-- Developer card -->
                    <a class="gp-dev-card" href="/d/<?= htmlspecialchars($game['studio_slug']) ?>">
                        <div class="gp-dev-icon">🏢</div>

                        <div>
                            <div class="gp-dev-name"><?= htmlspecialchars($game['studio_name']) ?></div>
                            <div class="gp-dev-since">Основана в <?= date('Y', strtotime($game['studio_founded'])) ?></div>
                        </div>
                            <button class="gp-btn gp-btn-secondary" onclick="location.href='/d/<?= htmlspecialchars($game['studio_slug']) ?>'">Все игры разработчика</button>

                            <!-- Оферта — только для платных игр -->
                            <?php if ($isPaid): ?>
                            <button class="gp-btn gp-btn-secondary" onclick="offerModal.classList.add('is-open')">Оферта разработчика</button>
                            <?php endif; ?>
                    </a>


                    <!-- Game info -->
                    <div class="gp-info-card">
                        <h3>Об игре</h3>
                        <div class="gp-info-row"><span class="gp-info-label">Жанр</span><span class="gp-info-val"><?= htmlspecialchars($game['genre']) ?></span></div>
                        <div class="gp-info-row"><span class="gp-info-label">Платформы</span><span class="gp-info-val"><?= htmlspecialchars($platformStr) ?></span></div>
                        <div class="gp-info-row"><span class="gp-info-label">Языки</span><span class="gp-info-val"><?= htmlspecialchars($game['languages']) ?></span></div>
                        <div class="gp-info-row"><span class="gp-info-label">Возраст</span><span class="gp-info-val"><?= htmlspecialchars($game['age_rating']) ?></span></div>
                    </div>

                    <?php require __DIR__ . '/l4t/views/game_credits.php'; ?>

                    <?php if (!empty($achievements)): ?>
                    <div class="gp-info-card">
                        <h3>Достижения</h3>
                        <div class="gp-achievements">
                            <?php foreach ($achievements as $ach): ?>
                                <div class="gp-achievement">
                                    <div class="gp-achievement-icon"><?= htmlspecialchars($ach['icon']) ?></div>
                                    <div class="gp-achievement-name"><?= htmlspecialchars($ach['title']) ?></div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <?php endif; ?>

            </aside>

            <!-- ══ ОСНОВНОЙ БЛОК ══ -->
            <div class="fx-main">
                <nav class="fx-tabs" role="tablist">
                    <?php foreach ($fxTabs as $k => [$ic_, $label_]): ?>
                        <button type="button" class="fx-tab<?= $fxTab === $k ? ' on' : '' ?>" role="tab" data-fx="tab" data-pane="<?= $k ?>">
                            <?= fx_icon($ic_, 'ic--sm') ?><?= Fx::e($label_) ?>
                            <?php if ($k === 'reviews' && $ratingData['count'] > 0): ?><span class="fx-tab__n"><?= (int)$ratingData['count'] ?></span><?php endif; ?>
                        </button>
                    <?php endforeach; ?>
                </nav>

                <!-- Лента: стена игры — пишет любой игрок; сюда же попадают посты из медиа с этой игрой -->
                <div class="fx-pane" data-pane="feed"<?= $fxTab === 'feed' ? '' : ' hidden' ?>>
                    <?= FxPages::gameFeed($game, $fxId, 'wall', $fxWall, $fxViewer, $fxTeam) ?>
                </div>

                <!-- Обсуждения: ветки, закреплённые модераторами игры, идут наверху -->
                <div class="fx-pane" data-pane="forum"<?= $fxTab === 'forum' ? '' : ' hidden' ?>>
                    <?= FxPages::gameFeed($game, $fxId, 'forum', $fxForum, $fxViewer, $fxTeam) ?>
                </div>

                <!-- Об игре: витрина -->
                <div class="fx-pane" data-pane="about"<?= $fxTab === 'about' ? '' : ' hidden' ?>>

                <?php if (!empty($screenshots)): ?>
                <div class="gp-section">
                    <h2 class="gp-section-title">Скриншоты <?= $fxGear('edit', 'Скриншоты', 'screenshots-card') ?></h2>
                    <div class="gp-screenshots" id="screenshots-grid">
                        <?php foreach ($screenshots as $idx => $s): ?>
                            <div class="gp-screenshot"
                                style="background-image:url('<?= htmlspecialchars($s['path']) ?>')"
                                data-fullsize="<?= htmlspecialchars($s['path']) ?>"
                                data-index="<?= $idx ?>"></div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>

                <?php if ($mobShots): ?>
                <div class="gp-section">
                    <h2 class="gp-section-title">Скриншоты · мобильная версия</h2>
                    <div class="gp-screenshots" style="grid-template-columns:repeat(auto-fill,minmax(120px,1fr));">
                        <?php foreach ($mobShots as $mi => $ms): ?>
                            <div class="gp-screenshot" title="<?= htmlspecialchars($ms['platform']) ?>"
                                style="aspect-ratio:9/16;background-image:url('<?= htmlspecialchars($ms['path']) ?>')"
                                data-fullsize="<?= htmlspecialchars($ms['path']) ?>"
                                data-index="<?= count($screenshots) + $mi ?>"></div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>

                <div class="gp-section">
                    <?php if ($fxOwner): ?><div class="fx-gear-wrap--in"><?= $fxGear('edit', 'Описание', 'description') ?></div><?php endif; ?>
                    <div class="gp-description"><?= nl2br(htmlspecialchars($game['description'])) ?></div>
                </div>

                <?php if (!empty($features)): ?>
                <div class="gp-section">
                    <h2 class="gp-section-title">Особенности</h2>
                    <div class="gp-features">
                        <?php foreach ($features as $f): ?>
                            <div class="gp-feature">
                                <div class="gp-feature-icon"><?= htmlspecialchars($f['icon']) ?></div>
                                <div>
                                    <div class="gp-feature-title"><?= htmlspecialchars($f['title']) ?></div>
                                    <div class="gp-feature-desc"><?= htmlspecialchars($f['description']) ?></div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>

                <?php if (!empty($game['trailer_url'])): $trailerHtml = trailer_facade_html($game['trailer_url'], $fxArt); ?>
                <?php if ($trailerHtml !== ''): ?>
                <div class="gp-section">
                    <h2 class="gp-section-title">Трейлер <?= $fxGear('edit', 'Трейлер', 'trailer_url') ?></h2>
                    <div class="gp-trailer"><?= $trailerHtml ?></div>
                </div>
                <?php endif; ?>
                <?php endif; ?>


                <?php if (!empty($requirements)): ?>
                <div class="gp-section">
                    <h2 class="gp-section-title">Системные требования</h2>
                    <div class="gp-requirements">
                        <?php foreach ($requirements as $r): ?>
                            <div class="gp-req">
                                <div class="gp-req-label"><?= htmlspecialchars($r['label']) ?></div>
                                <div class="gp-req-value"><?= htmlspecialchars($r['value']) ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>

                </div><!-- /pane about -->

                <!-- Отзывы -->
                <div class="fx-pane" data-pane="reviews"<?= $fxTab === 'reviews' ? '' : ' hidden' ?>>
                <div class="gp-section">
                    <h2 class="gp-section-title">Отзывы игроков</h2>

                    <?php if ($jamInfo):
                        $vS      = !empty($jamInfo['voting_start']) ? strtotime($jamInfo['voting_start']) : null;
                        $vE      = !empty($jamInfo['voting_end'])   ? strtotime($jamInfo['voting_end'])   : null;
                        $nowTs2  = time();
                        $vSoon   = $vS && $vS > $nowTs2;
                        $vClosed = $vE && $nowTs2 > $vE;
                        $vOpen   = !$vSoon && !$vClosed;
                    ?>
                    <div class="gp-jam-note">
                        <div class="gp-jam-note-icon">🏆</div>
                        <div>
                            <div class="gp-jam-note-title">Это отзывы каталога, а не оценка джема</div>
                            <div class="gp-jam-note-text">
                                Игра участвует в джеме «<?= htmlspecialchars($jamInfo['title']) ?>».
                                Отзывы и звёзды ниже — обычная оценка игры в Dustore, на итоги джема они не влияют
                                и жюри их не учитывает. Работы джема оцениваются баллами на отдельной странице голосования.
                            </div>
                            <?php if ($vOpen): ?>
                                <a class="gp-jam-note-link" href="/jams/vote.php?id=<?= (int)$jamInfo['id'] ?>">
                                    Оценить игру в рамках джема →
                                </a>
                            <?php elseif ($vSoon): ?>
                                <div class="gp-jam-note-text" style="margin-top:8px;">
                                    Голосование откроется <?= date('d.m.Y', $vS) ?> в <?= date('H:i', $vS) ?> по МСК.
                                </div>
                            <?php else: ?>
                                <a class="gp-jam-note-link" href="/jams/vote.php?id=<?= (int)$jamInfo['id'] ?>">
                                    Результаты голосования →
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endif; ?>

                    <div id="reviews-container">
                        <p style="color:var(--muted);font-size:.9rem;">Загрузка отзывов…</p>
                    </div>

                    <?php if ($userCanReview): ?>
                        <div class="review-form" id="review-form-wrap">
                            <h3>Оставить отзыв</h3>
                            <?php if ($jamInfo): ?>
                                <p style="font-size:.78rem;color:var(--muted);margin:-8px 0 12px;">
                                    Отзыв в каталоге. Баллы джема ставятся на странице голосования.
                                </p>
                            <?php endif; ?>
                            <textarea id="review-text" placeholder="Напишите ваш отзыв…"></textarea>
                            <div style="margin:10px 0 14px;display:flex;align-items:center;gap:8px;">
                                <span style="font-size:.85rem;color:var(--muted);">Оценка:</span>
                                <div id="review-stars" class="rev-stars"></div>
                            </div>
                            <button class="gp-btn gp-btn-primary" id="submit-review" style="width:auto;padding:10px 24px;">Отправить</button>
                        </div>
                    <?php elseif (!empty($_SESSION['USERDATA']['id'])): ?>
                        <p style="color:#f59e0b;font-size:.85rem;margin-top:12px;">Скачайте или купите игру, чтобы оставить отзыв.</p>
                    <?php else: ?>
                        <p style="color:#f59e0b;font-size:.85rem;margin-top:12px;"><a href="/login" style="color:#e88fc0;">Войдите</a>, чтобы оставить отзыв.</p>
                    <?php endif; ?>
                </div>
                </div><!-- /pane reviews -->

            </div><!-- /fx-main -->
            </div><!-- /fx-cols -->
        </div><!-- /fx -->
    </main>

    <!-- OFFER MODAL — только для платных -->
    <?php if ($isPaid): ?>
    <div id="offerModal" class="modal" onclick="if(event.target===this)this.classList.remove('is-open')">
        <div class="modal-content">
            <button class="modal-close" onclick="offerModal.classList.remove('is-open')">✕</button>
            <div class="offer-content">
                <h2>Публичная оферта</h2>
                <p><strong>г. <?= htmlspecialchars($stpd['city'] ?? 'Москва') ?></strong> &nbsp; <?= date('d.m.Y') ?></p>
                <p><strong><?= htmlspecialchars($stpd['name'] ?? '') ?></strong></p>
                <p>ИНН: <?= htmlspecialchars($stpd['INN'] ?? '—') ?></p>
                <p>Расчётный счёт: <?= htmlspecialchars($stpd['acc_num'] ?? '—') ?></p>
                <p>Банк: <?= htmlspecialchars($stpd['bank_name'] ?? '—') ?>, БИК: <?= htmlspecialchars($stpd['BIC'] ?? '—') ?></p>
                <h3>1. Предмет оферты</h3>
                <p><?= htmlspecialchars($game['studio_name']) ?> предлагает заключить договор купли-продажи цифрового товара — игры «<?= htmlspecialchars($game['name']) ?>».</p>
                <h3>2. Момент заключения договора</h3>
                <p>Акцептом оферты является совершение платежа за Товар.</p>
                <h3>3. Цена и расчёты</h3>
                <p>Цена указана на странице товара. Расчёты через ЮКасса.</p>
                <h3>4. Передача товара</h3>
                <p>Доступ к скачиванию предоставляется сразу после оплаты.</p>
                <h3>5. Возврат</h3>
                <p>Цифровые товары надлежащего качества возврату не подлежат (ст. 26.1 ЗоЗПП).</p>
                <h3>6. Реквизиты продавца</h3>
                <p><?= htmlspecialchars($game['studio_name']) ?>, ИНН: <?= htmlspecialchars($stpd['INN'] ?? '—') ?></p>
                <p>Email: <?= htmlspecialchars($stpd['contact_email'] ?? '—') ?></p>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <?php if (!$isEmbed): ?>
        <?php require_once('swad/static/elements/footer.php'); ?>
    <?php endif; ?>
    <?php if ($isPaid && !$isOwned): ?>
        <?php require_once('finv2/payment_modal.php'); ?>
    <?php endif; ?>

    <?php /*
       Блок, писавший jam_plays по факту открытия страницы (без скачивания),
       убран: download_game.php теперь сам ставит отметку при выдаче файла
       (как и download_deplex.php), а право голоса даёт именно скачивание/
       запуск, а не просмотр карточки. Заодно этот блок и так уже не
       работал: jam_play.php требует csrf_valid(), а этот fetch его не
       посылал — тихо получал 403 и ничего не писал.
    */ ?>

    <?= FxPage::scripts() ?>
    <script>
    /* «Написать отзыв →» ведёт на форму, а она теперь во вкладке «Отзывы» */
    document.addEventListener('click', function (e) {
        var a = e.target.closest && e.target.closest('a[href="#review-form-wrap"]');
        if (!a) return;
        e.preventDefault();
        var t = document.querySelector('.fx-tab[data-pane="reviews"]'); if (t) t.click();
        setTimeout(function () { var f = document.getElementById('review-form-wrap'); if (f) f.scrollIntoView({ behavior: 'smooth', block: 'center' }); }, 80);
    });

    /* Трейлер: постер-facade -> реальный эмбед лежит в <template> и не грузится,
       пока не кликнут — так iframe YouTube/VK не тянется каждому посетителю карточки. */
    function playTrailerFacade(f) {
        var tpl = f.querySelector('template');
        if (!tpl) return;
        f.replaceWith(tpl.content.cloneNode(true));
    }
    document.addEventListener('click', function (e) {
        var f = e.target.closest && e.target.closest('.gp-trailer-facade');
        if (f) playTrailerFacade(f);
    });
    document.addEventListener('keydown', function (e) {
        if (e.key !== 'Enter' && e.key !== ' ') return;
        var f = e.target.closest && e.target.closest('.gp-trailer-facade');
        if (!f) return;
        e.preventDefault();
        playTrailerFacade(f);
    });
    </script>
    <script>
    // ── Screenshots data ──
    const SCREENSHOTS = <?= json_encode(array_merge(array_values(array_column($screenshots, 'path')), array_column($mobShots, 'path'))) ?>;
    let lbIndex = 0;
    let lb = null;

    function openLightbox(startIndex) {
        lbIndex = startIndex;
        lb = document.createElement('div');
        lb.className = 'lightbox';
        lb.innerHTML = `
            <button class="lb-close" onclick="closeLb()">✕</button>
            <button class="lb-btn lb-prev" onclick="lbMove(-1)">‹</button>
            <img id="lb-img" src="${SCREENSHOTS[lbIndex]}" alt="">
            <button class="lb-btn lb-next" onclick="lbMove(1)">›</button>
            <div class="lb-counter" id="lb-cnt">${lbIndex+1} / ${SCREENSHOTS.length}</div>
        `;
        lb.addEventListener('click', e => { if (e.target === lb) closeLb(); });
        document.body.appendChild(lb);
        document.body.style.overflow = 'hidden';
    }

    function closeLb() {
        if (lb) { lb.remove(); lb = null; }
        document.body.style.overflow = '';
    }

    function lbMove(dir) {
        lbIndex = (lbIndex + dir + SCREENSHOTS.length) % SCREENSHOTS.length;
        document.getElementById('lb-img').src = SCREENSHOTS[lbIndex];
        document.getElementById('lb-cnt').textContent = `${lbIndex+1} / ${SCREENSHOTS.length}`;
    }

    document.querySelectorAll('.gp-screenshot').forEach(el => {
        el.addEventListener('click', () => openLightbox(parseInt(el.dataset.index)));
    });

    document.addEventListener('keydown', e => {
        if (!lb) return;
        if (e.key === 'ArrowLeft')  lbMove(-1);
        if (e.key === 'ArrowRight') lbMove(1);
        if (e.key === 'Escape')     closeLb();
    });

    // ── Нудж-показ формы отзыва после клика по скачиванию/запуску ──
    window.gpShowReviewNudge = function () {
        const el = document.getElementById('gpReviewNudge');
        if (el) el.hidden = false;
    };

    // ── Reviews (state-driven, без reload) ──
    (function () {
        const gameId = <?= (int)$game_id ?>;
        const ME = {
            id: <?= (int)($_SESSION['USERDATA']['id'] ?? 0) ?>,
            username: <?= json_encode($_SESSION['USERDATA']['username'] ?? 'Вы', JSON_UNESCAPED_UNICODE) ?>,
            avatar: <?= json_encode($_SESSION['USERDATA']['profile_picture'] ?? '/swad/static/img/logo.svg', JSON_UNESCAPED_UNICODE) ?>
        };
        const FALLBACK = '/swad/static/img/logo.svg';
        const container = document.getElementById('reviews-container');
        if (!container) return;

        let REVIEWS = [];
        let editingId = null, editRating = 10, newRating = 10;

        const esc = s => String(s ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
        const fmtDate = d => { try { return new Date(d).toLocaleDateString('ru-RU'); } catch (e) { return ''; } };
        const starStr = r => '★'.repeat(Math.max(0, Math.round(r / 2)));

        // хендлеры для inline-onclick
        window.startEditReview = startEdit;
        window.cancelEditReview = cancelEdit;
        window.saveEditReview = saveEdit;
        window.setEditRating = setEditRating;
        window.voteReview = voteReview;

        load();

        function load() {
            fetch(`/swad/controllers/get_reviews.php?game_id=${gameId}`, { credentials: 'same-origin' })
                .then(r => r.json())
                .then(d => {
                    if (!d.success) { container.innerHTML = '<p style="color:var(--muted)">Не удалось загрузить отзывы.</p>'; return; }
                    REVIEWS = Array.isArray(d.reviews) ? d.reviews : [];
                    render();
                })
                .catch(() => { container.innerHTML = '<p style="color:var(--muted)">Ошибка загрузки отзывов.</p>'; });
        }

        function render() {
            if (!REVIEWS.length) {
                container.innerHTML = '<p style="color:var(--muted);font-size:.9rem;">Отзывов пока нет. Будьте первым!</p>';
            } else {
                container.innerHTML = REVIEWS.map(cardHTML).join('');
                if (editingId != null) initEditStars();
            }
            syncForm();
        }

        // Ответ студии: приходит из get_reviews.php (таблица review_replies).
        function replyHTML(r) {
            if (!r.developer_reply) return '';
            const by   = r.developer_reply_by ? ' · ' + esc(r.developer_reply_by) : '';
            const when = r.developer_reply_at ? ' · ' + fmtDate(r.developer_reply_at) : '';
            return `<div class="review-dev-reply">
                        <div class="review-dev-badge">✔ Ответ разработчика<span class="review-dev-meta">${by}${when}</span></div>${esc(r.developer_reply)}</div>`;
        }

        function cardHTML(r) {
            const mine = Number(r.user_id) === ME.id;
            if (editingId === r.id) return editorHTML(r);
            const votes = mine ? '' :
                `<div class="review-foot">
                    <button class="rv-btn ${Number(r.my_vote) === 1 ? 'rv-up-active' : ''}" onclick="voteReview(${r.id},1)">👍 ${r.likes || 0}</button>
                    <button class="rv-btn ${Number(r.my_vote) === -1 ? 'rv-down-active' : ''}" onclick="voteReview(${r.id},-1)">👎 ${r.dislikes || 0}</button>
                 </div>`;
            const uname = esc(r.username || 'Аноним');
            const uhref = r.username ? `/player/${encodeURIComponent(r.username)}` : null;
            const avaImg = `<img class="review-avatar" src="${esc(r.profile_picture) || FALLBACK}" alt="">`;
            const avaHTML = uhref ? `<a href="${uhref}">${avaImg}</a>` : avaImg;
            const nameHTML = uhref ? `<a class="review-name" href="${uhref}">${uname}</a>` : `<span class="review-name">${uname}</span>`;
            return `
                <div class="review-card" data-id="${r.id}">
                    <div class="review-header">
                        <div class="review-author">
                            ${avaHTML}
                            <div>
                                <div>${nameHTML}${mine ? '<span class="review-you">вы</span>' : ''}</div>
                                <div class="review-rating">${starStr(r.rating)} ${esc(r.rating)}/10</div>
                            </div>
                        </div>
                        <div style="display:flex;align-items:center;gap:10px;">
                            <div class="review-date">${fmtDate(r.created_at)}</div>
                            ${mine ? `<button class="review-edit-btn" title="Редактировать" onclick="startEditReview(${r.id})">✏️</button>` : ''}
                        </div>
                    </div>
                    <div class="review-text">${esc(r.text)}</div>
                    ${votes}
                    ${replyHTML(r)}
                </div>`;
        }

        function editorHTML(r) {
            let stars = '';
            for (let i = 1; i <= 10; i++) stars += `<span onclick="setEditRating(${i})">★</span>`;
            return `
                <div class="review-card review-editor" data-id="${r.id}">
                    <h3 style="margin:0 0 10px;font-size:.95rem;color:#fff;">Редактировать отзыв</h3>
                    <textarea id="edit-text-${r.id}" style="width:100%;background:rgba(0,0,0,.3);border:1px solid var(--border);border-radius:10px;color:#fff;padding:10px 12px;font-size:.9rem;resize:vertical;min-height:80px;font-family:inherit;">${esc(r.text)}</textarea>
                    <div style="margin:10px 0;display:flex;align-items:center;gap:8px;">
                        <span style="font-size:.85rem;color:var(--muted);">Оценка:</span>
                        <div class="rev-stars" id="edit-stars-${r.id}">${stars}</div>
                    </div>
                    <div class="rev-edit-actions">
                        <button class="gp-btn gp-btn-primary" style="width:auto;padding:8px 20px;" onclick="saveEditReview(${r.id})">Сохранить</button>
                        <button class="gp-btn gp-btn-secondary" style="width:auto;padding:8px 20px;" onclick="cancelEditReview()">Отмена</button>
                    </div>
                </div>`;
        }

        function initEditStars() {
            const wrap = document.getElementById('edit-stars-' + editingId);
            if (!wrap) return;
            wrap.querySelectorAll('span').forEach((s, i) => s.classList.toggle('highlighted', i < editRating));
        }
        function setEditRating(n) { editRating = n; initEditStars(); }

        function startEdit(id) { const r = REVIEWS.find(x => x.id == id); if (!r) return; editingId = r.id; editRating = r.rating; render(); }
        function cancelEdit() { editingId = null; render(); }

        async function saveEdit(id) {
            const text = (document.getElementById('edit-text-' + id)?.value || '').trim();
            if (!text) { alert('Введите текст отзыва'); return; }
            try {
                const res = await fetch('/swad/controllers/update_review.php', { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, credentials: 'same-origin', body: `review_id=${id}&rating=${editRating}&text=${encodeURIComponent(text)}` });
                const d = await res.json();
                if (!d.success) { alert('Ошибка: ' + (d.error || d.message || '')); return; }
                const r = REVIEWS.find(x => x.id == id); if (r) { r.text = text; r.rating = editRating; }
                editingId = null; render();
            } catch (e) { alert('Сетевая ошибка'); }
        }

        async function voteReview(id, val) {
            if (!ME.id) { location.href = '/login'; return; }
            try {
                const res = await fetch('/swad/controllers/vote_review.php', { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, credentials: 'same-origin', body: `review_id=${id}&value=${val}` });
                const d = await res.json();
                if (!d.ok) { alert(d.message || 'Ошибка'); return; }
                const r = REVIEWS.find(x => x.id == id); if (r) { r.likes = d.likes; r.dislikes = d.dislikes; r.my_vote = d.my_vote; }
                render();
            } catch (e) { alert('Сетевая ошибка'); }
        }

        // ── нижняя форма нового отзыва ──
        const formWrap = document.getElementById('review-form-wrap');
        function syncForm() {
            if (!formWrap) return;
            formWrap.style.display = REVIEWS.some(r => Number(r.user_id) === ME.id) ? 'none' : '';
        }
        if (formWrap) {
            const sw = document.getElementById('review-stars');
            const hl = n => sw.querySelectorAll('span').forEach((s, i) => s.classList.toggle('highlighted', i < n));
            for (let i = 1; i <= 10; i++) {
                const s = document.createElement('span'); s.textContent = '★';
                s.addEventListener('mouseover', () => hl(i));
                s.addEventListener('mouseout', () => hl(newRating));
                s.addEventListener('click', () => { newRating = i; hl(i); });
                sw.appendChild(s);
            }
            hl(newRating);

            const nsw = document.getElementById('nudgeStars');
            if (nsw) {
                const hlNudge = n => nsw.querySelectorAll('span').forEach((s, i) => s.classList.toggle('highlighted', i < n));
                for (let i = 1; i <= 10; i++) {
                    const s = document.createElement('span'); s.textContent = '★';
                    s.addEventListener('mouseover', () => hlNudge(i));
                    s.addEventListener('mouseout', () => hlNudge(newRating));
                    s.addEventListener('click', () => {
                        newRating = i; hl(i); hlNudge(i);
                        formWrap.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        document.getElementById('review-text')?.focus();
                    });
                    nsw.appendChild(s);
                }
            }

            document.getElementById('submit-review').addEventListener('click', async () => {
                const text = (document.getElementById('review-text')?.value || '').trim();
                // Текст необязателен — можно отправить только оценку.
                try {
                    const res = await fetch('/swad/controllers/submit_review.php', { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, credentials: 'same-origin', body: `game_id=${gameId}&rating=${newRating}&text=${encodeURIComponent(text)}` });
                    const d = await res.json();
                    if (!d.success) { alert('Ошибка: ' + (d.error || d.message || '')); return; }
                    const newId = d.review_id ?? d.id;
                    if (!newId) { location.reload(); return; }
                    REVIEWS.unshift({ id: newId, user_id: ME.id, username: ME.username, profile_picture: ME.avatar, rating: newRating, text, created_at: new Date().toISOString(), developer_reply: null, developer_reply_at: null, developer_reply_by: null, likes: 0, dislikes: 0, my_vote: 0 });
                    editingId = null; render();
                } catch (e) { alert('Сетевая ошибка'); }
            });
        }
    })();

    // ── Wishlist ──
    async function toggleWishlist(gameId, btn) {
        const isActive = btn.classList.contains('gp-btn-wishlist-active');
        btn.disabled = true;
        try {
            const res  = await fetch('/api/wishlist/toggle.php',{method:'POST',headers:{'Content-Type':'application/json'},credentials:'same-origin',body:JSON.stringify({game_id:gameId})});
            const data = await res.json();
            if(!data.ok) throw new Error(data.message||'Ошибка');
            const added = data.action==='added';
            btn.textContent = added?'♥ В вишлисте':'♡ Добавить в вишлист';
            btn.className   = 'gp-btn '+(added?'gp-btn-wishlist-active':'gp-btn-wishlist');
            const counter = document.querySelector('.gp-wishlist-count');
            if(counter&&data.total!==undefined){
                const n=data.total;
                let word=n%10===1&&n%100!==11?'игрок ждёт':n%10>=2&&n%10<=4&&(n%100<10||n%100>=20)?'игрока ждут':'игроков ждут';
                counter.textContent=n>0?n+' '+word:'';
                counter.style.display=n>0?'':'none';
            }
        } catch(err) {
            console.error('[wishlist]',err);
            btn.textContent=isActive?'♥ В вишлисте':'♡ Добавить в вишлист';
            btn.className='gp-btn '+(isActive?'gp-btn-wishlist-active':'gp-btn-wishlist');
        } finally { btn.disabled=false; }
    }

    // ── Like (компактное сердечко, отдельно от toggleWishlist — та функция
    //    перерисовывает текст «В вишлисте», тут только иконка и класс) ──
    async function toggleLike(gameId, btn) {
        const wasActive = btn.classList.contains('gp-like-btn-active');
        btn.disabled = true;
        try {
            const res  = await fetch('/api/wishlist/toggle.php',{method:'POST',headers:{'Content-Type':'application/json'},credentials:'same-origin',body:JSON.stringify({game_id:gameId})});
            const data = await res.json();
            if(!data.ok) throw new Error(data.message||'Ошибка');
            const added = data.action==='added';
            btn.textContent = added?'♥':'♡';
            btn.classList.toggle('gp-like-btn-active', added);
            btn.title = added?'Убрать из коллекции':'Сохранить в коллекцию без скачивания';
        } catch(err) {
            console.error('[like]',err);
            btn.textContent = wasActive?'♥':'♡';
        } finally { btn.disabled=false; }
    }

    // ── APK QR ──
    (function(){
        const apkUrl=window.location.origin+'/swad/controllers/download_apk.php?game_id=<?= (int)$game_id ?>';
        const qrEl=document.getElementById('apkQrCode');
        if(qrEl&&typeof QRCode!=='undefined'){
            new QRCode(qrEl,{text:apkUrl,width:170,height:170,colorDark:'#1a0a2a',colorLight:'#ffffff',correctLevel:QRCode.CorrectLevel.M});
        }
    })();

    window.handleApkClick=function(e){
        const progress=document.getElementById('apkProgress');
        const fill=document.getElementById('apkFill');
        const label=document.getElementById('apkLabel');
        if(!progress)return;
        progress.classList.add('show');
        let pct=0;
        const iv=setInterval(()=>{
            pct+=Math.random()*10+4;
            if(pct>=100){pct=100;clearInterval(iv);label.textContent='Готово! Проверьте папку Загрузки.';setTimeout(()=>progress.classList.remove('show'),4000);if(typeof gpShowReviewNudge==='function')gpShowReviewNudge();}
            else{label.textContent='Скачивание… '+Math.round(pct)+'%';}
            fill.style.width=pct+'%';
        },200);
    };
    </script>
</body>
</html>