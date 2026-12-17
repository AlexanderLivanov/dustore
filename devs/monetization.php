<?php
/**
 * devs/monetization.php — монетизация студии.
 *
 * Пока не подключено: анкета (форма → данные → налоги → реквизиты → договор) → заявка
 * на проверку администратору (devs/mon_review.php). После активации — вкладки:
 * «Обзор», «Реквизиты» (изменения тоже через проверку), «Агрегатор» (только ИП/ООО),
 * «Цена и сбор», «Баланс», «Страница студии» (донаты, закрытая комната, ссылки — как раньше).
 *
 * Действия монетизации (поле mon) обрабатываются до header.php и уходят редиректом (PRG),
 * разделы страницы студии (поле section) — как раньше, после шапки.
 */
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/../swad/config.php';
require_once __DIR__ . '/../swad/controllers/csrf.php';
require_once __DIR__ . '/../swad/controllers/mon/pay.php';
require_once __DIR__ . '/../swad/controllers/mon/offer.php';

$mn_consent_template_url = '/PUT_CONSENT_TEMPLATE_PATH_HERE';

function mn_consent_schema(PDO $pdo): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS mon_parent_consents (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        studio_id BIGINT UNSIGNED NOT NULL,
        user_id BIGINT UNSIGNED NOT NULL,
        stored_name VARCHAR(80) NOT NULL,
        original_name VARCHAR(255) NOT NULL,
        mime_type VARCHAR(100) NOT NULL,
        file_size INT UNSIGNED NOT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_mon_parent_consents_studio (studio_id, id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

function mn_draft_schema(PDO $pdo): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS mon_form_drafts (
        studio_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
        payload MEDIUMTEXT NOT NULL,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

function mn_consent_dir(): string
{
    return dirname(__DIR__) . '/swad/private/mon-consents';
}

function mn_back(string $tab = '', array $flash = []): never
{
    if ($flash) $_SESSION['mon_flash'] = $flash;
    header('Location: /devs/monetization' . ($tab ? '?tab=' . $tab : ''));
    exit();
}

function mn_prefix(array $errors, string $prefix): array
{
    $out = [];
    foreach ($errors as $k => $v) $out[$prefix . $k] = $v;
    return $out;
}

$mn_studio = (int)($_SESSION['studio_id'] ?? 0);
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mon']) && $mn_studio && !empty($_SESSION['USERDATA'])) {
    $pdo = (new Database())->connect();
    mon_schema($pdo);
    mn_consent_schema($pdo);
    $act = (string)$_POST['mon'];
    $tab = preg_replace('/[^a-z]/', '', (string)($_POST['tab'] ?? ''));
    $uid = (int)($_SESSION['USERDATA']['id'] ?? 0);

    $r = $pdo->prepare("SELECT role FROM staff WHERE telegram_id = ? AND org_id = ? LIMIT 1");
    $r->execute([(string)($_SESSION['USERDATA']['telegram_id'] ?? ''), $mn_studio]);
    $owner = $r->fetchColumn() === 'Владелец' || (int)($_SESSION['USERDATA']['global_role'] ?? 0) === -1;

    if (!csrf_valid()) mn_back($tab, ['err', 'Сессия устарела — обновите страницу и повторите.']);
    if (!$owner)       mn_back($tab, ['err', 'Монетизацию меняет только владелец студии.']);

    if ($act === 'draft_save') {
        mn_draft_schema($pdo);
        $profile = mon_profile($pdo, $mn_studio);
        if (in_array($profile['status'], ['pending', 'active'], true)) {
            http_response_code(409);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'message' => 'Анкета уже отправлена.']);
            exit;
        }
        $allowed = [
            'legal' => ['name', 'fio', 'inn', 'kpp', 'ogrn', 'ogrnip', 'director', 'address', 'email', 'phone'],
            'tax' => ['system', 'vat'],
            'bank' => ['card', 'bik', 'bank_name', 'ks', 'account'],
        ];
        $draft = ['type' => in_array((string)($_POST['type'] ?? ''), array_keys(MON_TYPES), true) ? (string)$_POST['type'] : ''];
        foreach ($allowed as $group => $fields) {
            $draft[$group] = [];
            $source = (array)($_POST[$group] ?? []);
            foreach ($fields as $field) {
                if (isset($source[$field]) && is_scalar($source[$field])) {
                    $draft[$group][$field] = mb_substr((string)$source[$field], 0, 500);
                }
            }
        }
        $pdo->prepare("INSERT INTO mon_form_drafts (studio_id, payload) VALUES (?, ?)
                       ON DUPLICATE KEY UPDATE payload = VALUES(payload), updated_at = NOW()")
            ->execute([$mn_studio, json_encode($draft, JSON_UNESCAPED_UNICODE)]);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => true]);
        exit;
    }

    if ($act === 'consent_upload') {
        $isAjax = strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest';
        $reply = static function (bool $ok, string $message, array $extra = []) use ($isAjax): never {
            if ($isAjax) {
                if (!$ok) http_response_code(400);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['ok' => $ok, 'message' => $message] + $extra, JSON_UNESCAPED_UNICODE);
                exit;
            }
            mn_back('', [$ok ? 'ok' : 'err', $message]);
        };
        mn_consent_schema($pdo);
        $file = $_FILES['consent_file'] ?? null;
        if (!$file || !isset($file['error']) || $file['error'] !== UPLOAD_ERR_OK) $reply(false, 'Не удалось загрузить файл согласия.');
        if ((int)$file['size'] <= 0 || (int)$file['size'] > 10 * 1024 * 1024) $reply(false, 'Размер файла должен быть не более 10 МБ.');
        $original = basename((string)$file['name']);
        $ext = strtolower(pathinfo($original, PATHINFO_EXTENSION));
        $allowed = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png'];
        if (!isset($allowed[$ext])) $reply(false, 'Допустимы только PDF, JPG и PNG.');
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($file['tmp_name']);
        if ($mime !== $allowed[$ext] && !($ext === 'jpg' && $mime === 'image/pjpeg')) $reply(false, 'Содержимое файла не соответствует его формату.');
        $dir = mn_consent_dir();
        if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) $reply(false, 'Не удалось создать каталог хранения.');
        @file_put_contents($dir . '/.htaccess', "Require all denied\n");
        @file_put_contents($dir . '/index.php', '<?php http_response_code(404); exit;');
        $stored = bin2hex(random_bytes(24)) . '.' . $ext;
        if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $stored)) $reply(false, 'Не удалось сохранить файл.');
        $pdo->prepare('INSERT INTO mon_parent_consents (studio_id, user_id, stored_name, original_name, mime_type, file_size) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$mn_studio, $uid, $stored, $original, $mime, (int)$file['size']]);
        $reply(true, 'Согласие законного представителя загружено.', ['name' => $original]);
    }
    $p = mon_profile($pdo, $mn_studio);

    // ── Анкета ──
    if ($act === 'apply') {
        if (in_array($p['status'], ['pending', 'active'], true)) mn_back('', ['err', 'Анкета уже отправлена.']);
        [$clean, $errs] = mon_validate($_POST);
        if (empty($_POST['offer_accept'])) $errs['offer'] = 'Чтобы отправить анкету, примите договор';
        if ($errs) {
            $_SESSION['mon_form'] = ['in' => $_POST, 'errors' => $errs];
            mn_back('', ['err', 'Проверьте поля, отмеченные красным.']);
        }
        $pdo->prepare("INSERT INTO mon_requests (studio_id, kind, payload, user_id, offer_version, offer_hash, ip) VALUES (?, 'onboarding', ?, ?, ?, ?, ?)")
            ->execute([$mn_studio, json_encode($clean, JSON_UNESCAPED_UNICODE), $uid, MON_OFFER_VERSION, mon_offer_hash($clean['type']), $_SERVER['REMOTE_ADDR'] ?? '']);
        $pdo->prepare("INSERT INTO mon_profiles (studio_id, legal_type, status) VALUES (?, ?, 'pending')
                       ON DUPLICATE KEY UPDATE legal_type = VALUES(legal_type), status = 'pending'")
            ->execute([$mn_studio, $clean['type']]);
        $pdo->prepare('DELETE FROM mon_form_drafts WHERE studio_id = ?')->execute([$mn_studio]);
        mn_back('', ['ok', 'Анкета отправлена на проверку. Когда включим приём платежей, здесь откроются настройки.']);
    }
    if ($act === 'withdraw' && $p['status'] === 'pending') {
        $pdo->prepare("UPDATE mon_requests SET status = 'withdrawn' WHERE studio_id = ? AND kind = 'onboarding' AND status = 'pending'")->execute([$mn_studio]);
        $pdo->prepare("UPDATE mon_profiles SET status = 'draft' WHERE studio_id = ?")->execute([$mn_studio]);
        mn_back('', ['ok', 'Анкета отозвана — исправьте и отправьте заново.']);
    }
    if ($p['status'] !== 'active') mn_back('', ['err', 'Сначала подключите монетизацию.']);

    // ── Реквизиты: каждое изменение — новая заявка на проверку ──
    if ($act === 'bank') {
        $recipient = $p['legal_type'] === 'ooo' ? ($p['legal']['name'] ?? '') : ($p['legal']['fio'] ?? '');
        $bankInput = (array)($_POST['bank'] ?? []);
        if ($p['legal_type'] !== 'ooo' && empty($bankInput['phone'])) $bankInput['phone'] = $p['legal']['phone'] ?? '';
        [$bank, $e] = mon_validate_bank($p['legal_type'], $bankInput, $recipient);
        if ($e) {
            $_SESSION['mon_form'] = ['in' => $_POST, 'errors' => mn_prefix($e, 'bank.')];
            mn_back('bank', ['err', 'Реквизиты не прошли проверку.']);
        }
        if ($bank === array_intersect_key($p['bank'], $bank)) mn_back('bank', ['err', 'Реквизиты не изменились.']);
        $pdo->prepare("UPDATE mon_requests SET status = 'withdrawn' WHERE studio_id = ? AND kind = 'bank' AND status = 'pending'")->execute([$mn_studio]);
        $pdo->prepare("INSERT INTO mon_requests (studio_id, kind, payload, user_id, ip) VALUES (?, 'bank', ?, ?, ?)")
            ->execute([$mn_studio, json_encode(['bank' => $bank], JSON_UNESCAPED_UNICODE), $uid, $_SERVER['REMOTE_ADDR'] ?? '']);
        mn_back('bank', ['ok', 'Новые реквизиты отправлены на проверку. До одобрения действуют прежние.']);
    }

    // ── Агрегатор (ИП/ООО) ──
    if ($p['legal_type'] !== 'npd') {
        if ($act === 'agg_select') {
            $agg = (string)($_POST['agg'] ?? '');
            if (!(MON_AGGS[$agg]['active'] ?? false)) mn_back('agg', ['err', 'Этот агрегатор пока недоступен.']);
            if ($agg !== $p['agg']) {
                $pdo->prepare("UPDATE mon_profiles SET agg = ?, agg_test = NULL, agg_test_ok = NULL, agg_live = NULL, agg_live_ok = NULL WHERE studio_id = ?")
                    ->execute([$agg, $mn_studio]);
            }
            mn_back('agg', ['ok', MON_AGGS[$agg]['label'] . ' выбрана. Дальше — тестовые ключи.']);
        }
        if ($act === 'agg_test' || $act === 'agg_live') {
            $mode = $act === 'agg_test' ? 'test' : 'live';
            if (!$p['agg']) mn_back('agg', ['err', 'Сначала выберите агрегатора.']);
            if ($mode === 'live' && !$p['agg_test_ok']) mn_back('agg', ['err', 'Сначала пройдите тестовую оплату.']);
            [$c, $e] = mon_agg_clean_creds($p['agg'], $mode, (array)($_POST['creds'] ?? []));
            if ($e) {
                $_SESSION['mon_form'] = ['in' => ['creds' => [$mode => array_diff_key((array)($_POST['creds'] ?? []), ['secret' => 1, 'password' => 1])]], 'errors' => mn_prefix($e, "creds.$mode.")];
                mn_back('agg', ['err', reset($e)]);
            }
            if ($mode === 'test') {
                $pdo->prepare("UPDATE mon_profiles SET agg_test = ?, agg_test_ok = NULL WHERE studio_id = ?")->execute([mon_encrypt($c), $mn_studio]);
                mn_back('agg', ['ok', 'Тестовые ключи сохранены. Теперь проведите тестовую оплату.']);
            }
            if ($err = mon_agg_verify($p['agg'], $c, 'live')) mn_back('agg', ['err', $err]);
            $pdo->prepare("UPDATE mon_profiles SET agg_live = ?, agg_live_ok = NOW() WHERE studio_id = ?")->execute([mon_encrypt($c), $mn_studio]);
            mn_back('agg', ['ok', 'Боевые ключи проверены — оплаты за игры пойдут через ' . MON_AGGS[$p['agg']]['label'] . '.']);
        }
        if ($act === 'receipt') {
            $pdo->prepare("UPDATE mon_profiles SET send_receipt = ? WHERE studio_id = ?")->execute([empty($_POST['send_receipt']) ? 0 : 1, $mn_studio]);
            mn_back('agg', ['ok', 'Настройка чеков сохранена.']);
        }
    }

    // ── Цена и сбор ──
    if ($act === 'pricing') {
        $feeOff = empty($_POST['fee_off']) ? 0 : 1;
        if ($feeOff && mon_month_income($pdo, $mn_studio) >= MON_FEE_FREE_UPTO) {
            mn_back('pricing', ['err', 'Отключить сбор можно, пока доход за месяц меньше ' . mon_money(MON_FEE_FREE_UPTO) . '.']);
        }
        $pdo->prepare("UPDATE mon_profiles SET fee_payer = ?, fee_pct = ?, fee_off = ?, tax_on = ?, tax_pct = ? WHERE studio_id = ?")->execute([
            ($_POST['fee_payer'] ?? '') === 'dev' ? 'dev' : 'player',
            max(MON_FEE_MIN, min(MON_FEE_MAX, round((float)($_POST['fee_pct'] ?? MON_FEE_DEFAULT)))),
            $feeOff,
            empty($_POST['tax_on']) ? 0 : 1,
            max(MON_TAX_MIN, min(MON_TAX_MAX, round((float)($_POST['tax_pct'] ?? 6)))),
            $mn_studio,
        ]);
        mn_back('pricing', ['ok', 'Сохранено — цены на витрине уже пересчитаны.']);
    }
    mn_back($tab);
}

$page_title = 'Монетизация';
$active_nav = 'monetization';
require_once(__DIR__ . '/includes/header.php');
require_once(__DIR__ . '/../swad/fx/boot.php');

$conn = $db->connect();
Fx::use($conn);
mon_schema($conn);
mn_consent_schema($conn);
mn_draft_schema($conn);

$stmt = $conn->prepare("SELECT * FROM studios WHERE id = ?");
$stmt->execute([$studio_id]);
$pay = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

$success_msg = '';
$error_msg   = '';

/* Донаты, закрытая комната и ссылки обратной связи — то, что видно на публичной странице студии */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && str_starts_with((string)($_POST['section'] ?? ''), 'fx_')) {
    $section = (string)$_POST['section'];
    if (!csrf_valid()) {
        $error_msg = 'Сессия устарела — обновите страницу и повторите.';
    } elseif (!FxAuth::isStudioOwner($studio_id, (int)$user_id)) {
        $error_msg = 'Менять это может владелец или администратор студии.';
    } else {
        $cur = FxMonet::get($studio_id);
        if ($section === 'fx_donate') {
            $cur['donate_on']   = !empty($_POST['donate_on']) ? 1 : 0;
            $cur['donate_url']  = trim((string)($_POST['donate_url'] ?? ''));
            $cur['donate_note'] = (string)($_POST['donate_note'] ?? '');
            FxMonet::save($studio_id, $cur);
            $success_msg = 'Настройки донатов сохранены.';
        } elseif ($section === 'fx_room') {
            $cur['room_on']    = !empty($_POST['room_on']) ? 1 : 0;
            $cur['room_title'] = (string)($_POST['room_title'] ?? '');
            $cur['room_desc']  = (string)($_POST['room_desc'] ?? '');
            $cur['room_price'] = (string)($_POST['room_price'] ?? '');
            FxMonet::save($studio_id, $cur);
            $success_msg = 'Закрытая комната сохранена.';
        } elseif ($section === 'fx_links') {
            $rows = [];
            foreach ((array)($_POST['link_label'] ?? []) as $i => $label) {
                $rows[] = ['label' => (string)$label, 'url' => (string)($_POST['link_url'][$i] ?? '')];
            }
            FxMonet::saveLinks($studio_id, $rows);
            $success_msg = 'Ссылки обратной связи сохранены.';
        }
    }
}

if ($f = $_SESSION['mon_flash'] ?? null) {
    $f[0] === 'ok' ? $success_msg = $f[1] : $error_msg = $f[1];
    unset($_SESSION['mon_flash']);
}
$form = $_SESSION['mon_form'] ?? null;
unset($_SESSION['mon_form']);
$errs = $form['errors'] ?? [];

$p       = mon_profile($conn, $studio_id);
$consentStmt = $conn->prepare('SELECT id, original_name, file_size, created_at FROM mon_parent_consents WHERE studio_id = ? ORDER BY id DESC LIMIT 1');
$consentStmt->execute([$studio_id]);
$parentConsent = $consentStmt->fetch(PDO::FETCH_ASSOC) ?: null;
$can     = $is_owner;
$type    = $p['legal_type'] ?? '';
$income  = mon_month_income($conn, $studio_id);
$balance = mon_balance($conn, $studio_id);

$reqs = $conn->prepare("SELECT * FROM mon_requests WHERE studio_id = ? ORDER BY id DESC LIMIT 30");
$reqs->execute([$studio_id]);
$reqs = $reqs->fetchAll(PDO::FETCH_ASSOC);
$last_onb  = current(array_filter($reqs, fn($r) => $r['kind'] === 'onboarding')) ?: null;
$draftStmt = $conn->prepare('SELECT payload FROM mon_form_drafts WHERE studio_id = ? LIMIT 1');
$draftStmt->execute([$studio_id]);
$draftPayload = json_decode((string)$draftStmt->fetchColumn(), true) ?: null;
$bank_reqs = array_values(array_filter($reqs, fn($r) => $r['kind'] === 'bank'));
$bank_pend = current(array_filter($bank_reqs, fn($r) => $r['status'] === 'pending')) ?: null;

// Данные для анкеты: после ошибки — введённое, иначе последняя заявка, иначе старые поля студии
$wz = $form['in'] ?? $draftPayload ?? (json_decode((string)($last_onb['payload'] ?? ''), true) ?: [
    'type'  => '',
    'legal' => ['inn' => $pay['INN'] ?? ''],
    'bank'  => ['bank_name' => $pay['bank_name'] ?? '', 'bik' => $pay['BIC'] ?? '', 'account' => $pay['acc_num'] ?? ''],
]);
$v  = function (string $path, $src = null) use (&$wz) {
    $cur = $src ?? $wz;
    foreach (explode('.', $path) as $k) $cur = is_array($cur) ? ($cur[$k] ?? '') : '';
    return htmlspecialchars(is_scalar($cur) ? (string)$cur : '');
};
$er = fn(string $k) => isset($errs[$k]) ? '<div class="mn-err">' . htmlspecialchars($errs[$k]) . '</div>' : '';
$ec = fn(string $k) => isset($errs[$k]) ? ' mn-bad' : '';

$tabs = ['overview' => ['dashboard', 'Обзор'], 'bank' => ['account_balance', 'Реквизиты'], 'page' => ['storefront', 'Страница студии']];
$is_active = $p['status'] === 'active';
$tab = (string)($_GET['tab'] ?? '');
if (!isset($tabs[$tab])) $tab = $is_active ? 'overview' : 'page';
if (!$is_active && $tab !== 'page') $tab = 'page';
[$sell_ok, $sell_why] = mon_sell_state($p);

function mn_status_badge(string $s): string
{
    [$cls, $t] = ['pending' => ['badge-rev', 'на проверке'], 'approved' => ['badge-pub', 'одобрено'], 'rejected' => ['badge-err', 'отклонено'],
                  'withdrawn' => ['badge-draft', 'отозвано']][$s] ?? ['badge-draft', $s];
    return "<span class=\"badge {$cls}\">{$t}</span>";
}

function mn_mask(string $acc): string { return strlen($acc) > 8 ? substr($acc, 0, 5) . ' •••• ' . substr($acc, -4) : $acc; }
?>

<?php if ($success_msg): ?><div class="alert alert-ok"><span class="material-icons">check_circle</span><?= htmlspecialchars($success_msg) ?></div><?php endif; ?>
<?php if ($error_msg):   ?><div class="alert alert-err"><span class="material-icons">error</span><?= htmlspecialchars($error_msg) ?></div><?php endif; ?>
<?php if (!$can): ?>
<div class="alert" style="background:rgba(255,255,255,.04);border:1px solid var(--bd);color:var(--ts);">
    <span class="material-icons">lock</span>Смотреть можно всем сотрудникам, менять — только владелец студии.
</div>
<?php endif; ?>

<?php if (in_array($p['status'], ['draft', 'rejected'], true)): /* ═══════════ АНКЕТА ═══════════ */ ?>

<?php if ($p['status'] === 'rejected' && $last_onb): ?>
<div class="alert alert-err"><span class="material-icons">report</span>
    <div>Анкета отклонена<?= $last_onb['comment'] ? ': ' . htmlspecialchars($last_onb['comment']) : '' ?>. Исправьте и отправьте снова.</div>
</div>
<?php endif; ?>

<div class="mn-hero">
    <div>
        <div class="mn-hero-title">Подключите продажу игр</div>
        <div class="mn-hero-sub">Пять шагов: форма, данные, налоги, реквизиты и договор. Мы проверим анкету и подключим выплаты.</div>
    </div>
    <span class="material-icons mn-hero-ico">storefront</span>
</div>

<form method="POST" id="mn-wizard" class="card mn-wizard" data-autosave="<?= $can ? '1' : '0' ?>" novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="mon" value="apply">

    <div id="mn-draft-status" class="mn-note" aria-live="polite" style="margin-bottom:10px;">Изменения сохраняются автоматически.</div>
    <ol class="mn-steps">
        <li data-step="1">Форма</li><li data-step="2">Данные</li><li data-step="3" data-only="ip ooo">Налоги</li><li data-step="4">Реквизиты</li><li data-step="5">Договор</li>
    </ol>

    <!-- 1. Форма -->
    <section class="mn-step" data-step="1">
        <div class="mn-h">Кто будет продавать игры?</div>
        <div class="mn-types">
            <?php foreach ([
                'ip'  => ['person', 'ИП', 'Выплаты на указанные банковские реквизиты.'],
                'ooo' => ['apartment', 'ООО', 'Выплаты на расчётный счёт организации.'],
                'npd' => ['badge', 'Самозанятый', 'Выплаты на банковские реквизиты физического лица. Налог 4–6%.'],
            ] as $k => [$ico, $t, $d]): ?>
            <label class="mn-type">
                <input type="radio" name="type" value="<?= $k ?>"<?= ($wz['type'] ?? '') === $k ? ' checked' : '' ?><?= $can ? '' : ' disabled' ?>>
                <span class="material-icons"><?= $ico ?></span><b><?= $t ?></b><small><?= $d ?></small>
            </label>
            <?php endforeach; ?>
        </div>
        <?= $er('type') ?>
    </section>

    <!-- 2. Данные -->
    <section class="mn-step" data-step="2" hidden>
        <div class="mn-h">Данные <span data-only="ip">индивидуального предпринимателя</span><span data-only="ooo">организации</span><span data-only="npd">самозанятого</span></div>
        <div class="grid-2">
            <div class="field col-full" data-only="ooo"><label>Наименование</label>
                <input name="legal[name]" value="<?= $v('legal.name') ?>" placeholder="ООО «Пыль»" class="<?= $ec('legal.name') ?>"><?= $er('legal.name') ?></div>
            <div class="field col-full" data-only="ip npd"><label>ФИО полностью</label>
                <input name="legal[fio]" value="<?= $v('legal.fio') ?>" placeholder="Иванов Иван Иванович" autocomplete="name" class="<?= $ec('legal.fio') ?>"><?= $er('legal.fio') ?></div>
            <div class="field"><label>ИНН</label>
                <input name="legal[inn]" value="<?= $v('legal.inn') ?>" inputmode="numeric" data-check="inn" class="<?= $ec('legal.inn') ?>"><?= $er('legal.inn') ?></div>
            <div class="field" data-only="ooo"><label>КПП</label>
                <input name="legal[kpp]" value="<?= $v('legal.kpp') ?>" maxlength="9" class="<?= $ec('legal.kpp') ?>"><?= $er('legal.kpp') ?></div>
            <div class="field" data-only="ooo"><label>ОГРН</label>
                <input name="legal[ogrn]" value="<?= $v('legal.ogrn') ?>" inputmode="numeric" data-check="ogrn" class="<?= $ec('legal.ogrn') ?>"><?= $er('legal.ogrn') ?></div>
            <div class="field" data-only="ip"><label>ОГРНИП</label>
                <input name="legal[ogrnip]" value="<?= $v('legal.ogrnip') ?>" inputmode="numeric" data-check="ogrnip" class="<?= $ec('legal.ogrnip') ?>"><?= $er('legal.ogrnip') ?></div>
            <div class="field" data-only="ooo"><label>Руководитель (ФИО)</label>
                <input name="legal[director]" value="<?= $v('legal.director') ?>" class="<?= $ec('legal.director') ?>"><?= $er('legal.director') ?></div>
            <div class="field col-full" data-only="ip ooo"><label><span data-only="ip">Адрес регистрации</span><span data-only="ooo">Юридический адрес</span></label>
                <input name="legal[address]" value="<?= $v('legal.address') ?>" class="<?= $ec('legal.address') ?>"><?= $er('legal.address') ?></div>
            <div class="field"><label>Почта для документов</label>
                <input name="legal[email]" type="email" value="<?= $v('legal.email') ?>" autocomplete="email" class="<?= $ec('legal.email') ?>"><?= $er('legal.email') ?></div>
            <div class="field"><label>Телефон</label>
                <input name="legal[phone]" value="<?= $v('legal.phone') ?>" inputmode="tel" placeholder="+7 900 000-00-00" autocomplete="tel" class="<?= $ec('legal.phone') ?>"><?= $er('legal.phone') ?></div>
        </div>
        <div class="mn-note" data-only="npd">Статус самозанятого проверим по ИНН в сервисе ФНС. Зарегистрироваться можно в приложении «Мой налог».</div>
    </section>

    <!-- 3. Налоги (ИП/ООО) -->
    <section class="mn-step" data-step="3" data-only="ip ooo" hidden>
        <div class="mn-h">Система налогообложения</div>
        <div class="mn-tax">
            <?php foreach (mon_tax_systems('ip') as $k => [$t, $d]): ?>
            <label class="mn-opt" data-only="<?= $k === 'psn' ? 'ip' : 'ip ooo' ?>">
                <input type="radio" name="tax[system]" value="<?= $k ?>"<?= ($wz['tax']['system'] ?? '') === $k ? ' checked' : '' ?>>
                <span><b><?= $t ?></b><small data-osno-ooo="<?= $k === 'osno' ? htmlspecialchars(mon_tax_systems('ooo')['osno'][1]) : '' ?>"><?= $d ?></small></span>
            </label>
            <?php endforeach; ?>
        </div>
        <?= $er('tax.system') ?>
        <div class="field" id="mn-vat-wrap" style="margin-top:14px;">
            <label>НДС</label>
            <select name="tax[vat]" id="mn-vat" data-value="<?= $v('tax.vat') ?>"></select>
            <div class="mn-note" id="mn-vat-note">С 2026 года основная ставка НДС — 22%. На УСН НДС не нужен, пока доход за год меньше 20 млн ₽.</div>
        </div>
    </section>

    <!-- 4. Реквизиты -->
    <section class="mn-step" data-step="4" hidden>
        <div class="mn-h">Реквизиты для выплат</div>
        <div class="grid-2">
            <div class="field" data-only="ip npd"><label>Номер карты</label>
                <input name="bank[card]" value="<?= $v('bank.card') ?>" inputmode="numeric" autocomplete="cc-number" class="<?= $ec('bank.card') ?>"><?= $er('bank.card') ?></div>
            <div class="field"><label>БИК</label>
                <input name="bank[bik]" value="<?= $v('bank.bik') ?>" inputmode="numeric" maxlength="9" data-check="bik" class="<?= $ec('bank.bik') ?>"><?= $er('bank.bik') ?></div>
            <div class="field"><label>Банк</label>
                <input name="bank[bank_name]" value="<?= $v('bank.bank_name') ?>" placeholder="ПАО Сбербанк" class="<?= $ec('bank.bank_name') ?>"><?= $er('bank.bank_name') ?></div>
            <div class="field" data-only="ooo"><label>Корреспондентский счёт</label>
                <input name="bank[ks]" value="<?= $v('bank.ks') ?>" inputmode="numeric" maxlength="20" data-check="ks" class="<?= $ec('bank.ks') ?>"><?= $er('bank.ks') ?></div>
            <div class="field"><label><span data-only="ip ooo">Расчётный счёт</span><span data-only="npd">Счёт физлица</span></label>
                <input name="bank[account]" value="<?= $v('bank.account') ?>" inputmode="numeric" maxlength="20" data-check="account" class="<?= $ec('bank.account') ?>"><?= $er('bank.account') ?></div>
        </div>
        <div class="mn-note">Телефон для выплат указывается в разделе «Данные». Для ИП и самозанятых также нужна карта; банковский счёт и БИК используются для проверки реквизитов.</div>
    </section>

    <!-- 5. Договор -->
    <section class="mn-step" data-step="5" hidden>
        <div class="mn-h">Проверьте данные и примите договор</div>
        <div class="mn-summary" id="mn-summary"></div>
        <div class="mn-offer">
            <iframe src="/developer_agreement.pdf" style="width:100%;height:650px;border:1px solid var(--bd);border-radius:10px;" title="Соглашение с разработчиком Dustore"></iframe>
            <a href="/developer_agreement.pdf" target="_blank" rel="noopener" class="btn btn-g" style="margin-top:12px;">
                <span class="material-icons">open_in_new</span>Открыть договор в отдельной вкладке
            </a>
        </div>
        <label class="mn-accept<?= $ec('offer') ?>">
            <input type="checkbox" name="offer_accept" value="1">
            <span>Я принимаю условия договора-оферты (редакция <?= MON_OFFER_VERSION ?>) и согласен на обработку персональных данных</span>
        </label>
        <?= $er('offer') ?>
        <div class="mn-consent" style="margin-top:20px;padding:14px;border:1px solid var(--bd);border-radius:10px;">
            <div class="mn-h">Если разработчик несовершеннолетний</div>
            <p>Загрузите письменное согласие родителя или другого законного представителя на заключение и исполнение договора с Dustore. Проверка и загрузка паспорта разработчика не требуются.</p>
            <a class="btn btn-g" href="<?= htmlspecialchars($mn_consent_template_url) ?>" target="_blank" rel="noopener"><span class="material-icons">download</span>Скачать шаблон согласия</a>
            <div class="mn-note" id="mn-consent-status" aria-live="polite"><?php if ($parentConsent): ?>Загружено: <?= htmlspecialchars($parentConsent['original_name']) ?> · <?= date('d.m.Y H:i', strtotime($parentConsent['created_at'])) ?><?php else: ?>Согласие пока не загружено. Его можно добавить отдельно, если разработчик несовершеннолетний.<?php endif; ?></div>
            <?php if ($can): ?>
            <div class="mn-consent-upload">
                <input type="file" name="consent_file" form="mn-consent-upload" accept=".pdf,.jpg,.jpeg,.png" required>
                <button type="submit" form="mn-consent-upload" class="btn btn-g"><span class="material-icons">upload_file</span>Загрузить согласие</button>
                <small>PDF, JPG или PNG, до 10 МБ.</small>
            </div>
            <?php endif; ?>
        </div>
    </section>

    <div class="mn-nav">
        <button type="button" class="btn btn-g" id="mn-prev"><span class="material-icons">arrow_back</span>Назад</button>
        <button type="button" class="btn btn-p" id="mn-next">Далее<span class="material-icons">arrow_forward</span></button>
        <button type="submit" class="btn btn-p" id="mn-submit" hidden<?= $can ? '' : ' disabled' ?>><span class="material-icons">send</span>Принимаю условия и отправляю анкету</button>
    </div>
</form>
<form id="mn-consent-upload" method="POST" enctype="multipart/form-data" hidden>
    <?= csrf_field() ?>
    <input type="hidden" name="mon" value="consent_upload">
</form>

<?php elseif ($p['status'] === 'pending'): /* ═══════════ НА ПРОВЕРКЕ ═══════════ */
    $pl = json_decode((string)($last_onb['payload'] ?? ''), true) ?: []; ?>
<div class="mn-hero mn-hero-wait">
    <div>
        <div class="mn-hero-title">Анкета на проверке</div>
        <div class="mn-hero-sub">Отправлена <?= $last_onb ? date('d.m.Y в H:i', strtotime($last_onb['created_at'])) : '' ?>. Обычно проверяем за 1–2 рабочих дня. Когда включим приём платежей, здесь откроются настройки.</div>
    </div>
    <span class="material-icons mn-hero-ico">hourglass_top</span>
</div>
<div class="card">
    <div class="card-title"><span class="material-icons">description</span>Что отправлено</div>
    <dl class="mn-dl">
        <dt>Форма</dt><dd><?= MON_TYPES[$pl['type'] ?? ''] ?? '—' ?></dd>
        <dt><?= ($pl['type'] ?? '') === 'ooo' ? 'Наименование' : 'ФИО' ?></dt><dd><?= htmlspecialchars($pl['legal']['name'] ?? $pl['legal']['fio'] ?? '') ?></dd>
        <dt>ИНН</dt><dd><?= htmlspecialchars($pl['legal']['inn'] ?? '') ?></dd>
        <?php if (!empty($pl['tax']['system'])): ?><dt>Налоги</dt><dd><?= htmlspecialchars(mon_tax_systems($pl['type'])[$pl['tax']['system']][0] ?? '') ?>, <?= htmlspecialchars(mon_vat_options($pl['tax']['system'])[$pl['tax']['vat']] ?? '') ?></dd><?php endif; ?>
        <dt>Счёт</dt><dd><?= htmlspecialchars(mn_mask($pl['bank']['account'] ?? '')) ?> · <?= htmlspecialchars($pl['bank']['bank_name'] ?? '') ?></dd>
        <dt>Договор</dt><dd>редакция <?= htmlspecialchars($last_onb['offer_version'] ?? '') ?>, принят</dd>
    </dl>
    <form method="POST" onsubmit="return confirm('Отозвать анкету? Её можно будет исправить и отправить снова.')">
        <?= csrf_field() ?><input type="hidden" name="mon" value="withdraw">
        <button class="btn btn-g"<?= $can ? '' : ' disabled' ?>><span class="material-icons">undo</span>Отозвать и исправить</button>
    </form>
</div>

<?php endif; ?>

<?php if ($is_active): /* ═══════════ ВКЛАДКИ ═══════════ */ ?>
<nav class="mn-tabs">
    <?php foreach ($tabs as $k => [$ico, $t]): ?>
    <a href="?tab=<?= $k ?>" class="mn-tab<?= $tab === $k ? ' on' : '' ?>" data-tab="<?= $k ?>"><span class="material-icons"><?= $ico ?></span><?= $t ?></a>
    <?php endforeach; ?>
</nav>
<?php endif; ?>

<?php if ($is_active):
    $legal_name = $type === 'ooo' ? ($p['legal']['name'] ?? '') : ($p['legal']['fio'] ?? '');
    $sys = $p['tax']['system'] ?? '';
?>

<!-- ─────────── Обзор ─────────── -->
<section class="mn-pane" data-tab="overview"<?= $tab === 'overview' ? '' : ' hidden' ?>>
    <div class="stats-grid">
        <div class="stat-card">
            <div class="stat-icon"><span class="material-icons"><?= $sell_ok ? 'check_circle' : 'pause_circle' ?></span></div>
            <div class="stat-num" style="font-size:16px;"><?= $sell_ok ? 'Продажи включены' : 'Продажи на паузе' ?></div>
            <div class="stat-label"><?= $sell_ok ? 'игроки могут покупать ваши игры' : htmlspecialchars($sell_why) ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-icon"><span class="material-icons">trending_up</span></div>
            <div class="stat-num"><?= mon_money($income) ?></div>
            <div class="stat-label">доход в этом месяце</div>
        </div>
        <div class="stat-card">
            <div class="stat-icon"><span class="material-icons">percent</span></div>
            <div class="stat-num"><?= mon_fee_pct($p, $income) ?>%</div>
            <div class="stat-label">инфраструктурный сбор</div>
        </div>
    </div>

    <div class="ed-cols-mn">
        <div class="card">
            <div class="card-title"><span class="material-icons">badge</span><?= MON_TYPES[$type] ?></div>
            <dl class="mn-dl">
                <dt><?= $type === 'ooo' ? 'Наименование' : 'ФИО' ?></dt><dd><?= htmlspecialchars($legal_name) ?></dd>
                <dt>ИНН</dt><dd><?= htmlspecialchars($p['legal']['inn'] ?? '') ?></dd>
                <?php if ($type === 'ip'): ?><dt>ОГРНИП</dt><dd><?= htmlspecialchars($p['legal']['ogrnip'] ?? '') ?></dd><?php endif; ?>
                <?php if ($type === 'ooo'): ?><dt>ОГРН / КПП</dt><dd><?= htmlspecialchars(($p['legal']['ogrn'] ?? '') . ' / ' . ($p['legal']['kpp'] ?? '')) ?></dd><?php endif; ?>
                <dt>Налоги</dt><dd><?= $type === 'npd' ? 'НПД: 4% с физлиц, 6% с компаний' : htmlspecialchars((mon_tax_systems($type)[$sys][0] ?? '') . ' · ' . (mon_vat_options($sys)[$p['tax']['vat'] ?? ''] ?? '')) ?></dd>
                <dt>Договор</dt><dd>редакция <?= htmlspecialchars((string)$p['offer_version']) ?></dd>
            </dl>
        </div>
        <div class="card">
            <div class="card-title"><span class="material-icons">checklist</span>Что осталось</div>
            <div class="mn-note">Разработчик задаёт цену игры. Инфраструктурный сбор Dustore рассчитывается отдельно — его плательщик и ставка указаны в действующих настройках оплаты. При включённой налоговой надбавке она также учитывается в итоговой цене.</div>
            <div class="mn-note" style="margin-top:12px;">Условия работы платформы и выплаты разработчикам:</div>
            <ul class="mn-check">
                <li><a href="https://dustore.ru/developer_agreement.pdf" target="_blank" rel="noopener">Договор с разработчиком</a></li>
                <li><a href="https://dustore.ru/agreement.pdf" target="_blank" rel="noopener">Пользовательское соглашение</a></li>
            </ul>
        </div>
    </div>
</section>

<!-- ─────────── Реквизиты ─────────── -->
<section class="mn-pane" data-tab="bank"<?= $tab === 'bank' ? '' : ' hidden' ?>>
    <div class="ed-cols-mn">
        <div class="card">
            <div class="card-title"><span class="material-icons">account_balance</span>Действующие реквизиты</div>
            <dl class="mn-dl">
                <dt>Получатель</dt><dd><?= htmlspecialchars($p['bank']['recipient'] ?? $legal_name) ?></dd>
                <?php if ($type !== 'ooo'): ?>
                <dt>Телефон</dt><dd><?= htmlspecialchars($p['bank']['phone'] ?? ($p['legal']['phone'] ?? '')) ?></dd>
                <dt>Карта</dt><dd><?= htmlspecialchars(mn_mask($p['bank']['card'] ?? '')) ?></dd>
                <?php else: ?>
                <dt>ИНН</dt><dd><?= htmlspecialchars($p['legal']['inn'] ?? '') ?></dd>
                <dt>КПП</dt><dd><?= htmlspecialchars($p['legal']['kpp'] ?? '') ?></dd>
                <dt>ОГРН</dt><dd><?= htmlspecialchars($p['legal']['ogrn'] ?? '') ?></dd>
                <dt>Юридический адрес</dt><dd><?= htmlspecialchars($p['legal']['address'] ?? '') ?></dd>
                <dt>Руководитель</dt><dd><?= htmlspecialchars($p['legal']['director'] ?? '') ?></dd>
                <?php endif; ?>
                <dt>Банк</dt><dd><?= htmlspecialchars($p['bank']['bank_name'] ?? '') ?></dd>
                <dt>БИК</dt><dd><?= htmlspecialchars($p['bank']['bik'] ?? '') ?></dd>
                <?php if ($type === 'ooo'): ?><dt>Корр. счёт</dt><dd><?= htmlspecialchars($p['bank']['ks'] ?? '') ?></dd><?php endif; ?>
                <dt>Счёт</dt><dd><?= htmlspecialchars(mn_mask($p['bank']['account'] ?? '')) ?></dd>
            </dl>
            <?php if ($bank_pend): $bp = json_decode($bank_pend['payload'], true)['bank'] ?? []; ?>
            <div class="alert alert-warn" style="margin:14px 0 0;"><span class="material-icons">hourglass_top</span>
                <div>Новые реквизиты отправлены на проверку. До одобрения действуют прежние.</div></div>
            <?php endif; ?>
        </div>
        <form method="POST" class="card">
            <?= csrf_field() ?><input type="hidden" name="mon" value="bank"><input type="hidden" name="tab" value="bank">
            <div class="card-title"><span class="material-icons">edit</span>Изменить реквизиты</div>
            <div class="mn-note" style="margin-top:-6px;margin-bottom:12px;">Каждое изменение проверяем вручную — так никто не подменит реквизиты для выплат.</div>
            <?php $bv = fn($k) => $v('bank.' . $k, $form['in'] ?? ['bank' => $p['bank']]); ?>
            <?php if ($type !== 'ooo'): ?>
            <div class="field"><label>Телефон для выплат</label><input name="bank[phone]" value="<?= $bv('phone') ?: htmlspecialchars($p['legal']['phone'] ?? '') ?>" inputmode="tel" placeholder="+7 900 000-00-00" class="<?= $ec('bank.phone') ?>"><?= $er('bank.phone') ?></div>
            <div class="field"><label>Номер карты</label><input name="bank[card]" value="<?= $bv('card') ?>" inputmode="numeric" autocomplete="cc-number" class="<?= $ec('bank.card') ?>"><?= $er('bank.card') ?></div>
            <?php endif; ?>
            <div class="field"><label>БИК</label><input name="bank[bik]" value="<?= $bv('bik') ?>" maxlength="9" inputmode="numeric" data-check="bik" class="<?= $ec('bank.bik') ?>"><?= $er('bank.bik') ?></div>
            <div class="field"><label>Банк</label><input name="bank[bank_name]" value="<?= $bv('bank_name') ?>" class="<?= $ec('bank.bank_name') ?>"><?= $er('bank.bank_name') ?></div>
            <?php if ($type === 'ooo'): ?>
            <div class="field"><label>Корр. счёт</label><input name="bank[ks]" value="<?= $bv('ks') ?>" maxlength="20" inputmode="numeric" data-check="ks" class="<?= $ec('bank.ks') ?>"><?= $er('bank.ks') ?></div>
            <?php endif; ?>
            <div class="field"><label>Счёт</label><input name="bank[account]" value="<?= $bv('account') ?>" maxlength="20" inputmode="numeric" data-check="account" class="<?= $ec('bank.account') ?>"><?= $er('bank.account') ?></div>
            <button class="btn btn-p"<?= $can ? '' : ' disabled' ?>><span class="material-icons">send</span>Отправить на проверку</button>
        </form>
    </div>
    <?php if ($bank_reqs): ?>
    <div class="card" style="margin-top:14px;">
        <div class="card-title"><span class="material-icons">history</span>История изменений</div>
        <table class="mn-table">
            <tr><th>Дата</th><th>Счёт</th><th>Банк</th><th>Статус</th><th>Комментарий</th></tr>
            <?php foreach ($bank_reqs as $r): $b = json_decode($r['payload'], true)['bank'] ?? []; ?>
            <tr><td><?= date('d.m.Y H:i', strtotime($r['created_at'])) ?></td><td><?= htmlspecialchars(mn_mask($b['account'] ?? '')) ?></td>
                <td><?= htmlspecialchars($b['bank_name'] ?? '') ?></td><td><?= mn_status_badge($r['status']) ?></td><td><?= htmlspecialchars((string)$r['comment']) ?></td></tr>
            <?php endforeach; ?>
        </table>
    </div>
    <?php endif; ?>
</section>

<?php endif; /* active */ ?>

<section class="mn-pane" data-tab="page"<?= $tab === 'page' ? '' : ' hidden' ?>>
<div style="display:flex;align-items:center;gap:10px;margin:<?= $is_active ? '0' : '28px' ?> 0 12px;">
    <span class="material-icons" style="color:var(--p);">storefront</span>
    <div>
        <div style="font-size:15px;font-weight:700;">Страница студии</div>
        <div style="font-size:12px;color:var(--tm);">Эти настройки видят посетители на <a href="/d/<?= htmlspecialchars((string)($pay['tiker'] ?? '')) ?>" target="_blank" style="color:var(--p);text-decoration:none;">публичной странице студии ↗</a></div>
    </div>
</div>

<div class="grid-2" style="gap:16px;align-items:start;">
    <div style="display:flex;flex-direction:column;gap:16px;">

        <!-- Донаты -->
        <div class="card" id="donate">
            <div class="card-title"><span class="material-icons">volunteer_activism</span>Донаты</div>
            <div style="font-size:12px;color:var(--ts);line-height:1.6;margin-bottom:14px;">
                В баннере студии появится кнопка «Задонатить». Она открывает вашу ссылку в новой вкладке — Boosty, Patreon, DonationAlerts, СБП-ссылку и т. п.
            </div>
            <form method="POST">
                <?= csrf_field() ?><input type="hidden" name="section" value="fx_donate">
                <label style="display:flex;align-items:center;gap:10px;cursor:pointer;margin-bottom:14px;">
                    <input type="checkbox" name="donate_on" value="1" style="accent-color:var(--p);width:16px;height:16px;" <?= !empty($fxMon['donate_on']) ? 'checked' : '' ?>>
                    <span style="font-size:13px;font-weight:600;">Показывать кнопку «Задонатить»</span>
                </label>
                <div class="field"><label>Ссылка для донатов</label>
                    <input type="text" inputmode="url" autocapitalize="off" name="donate_url" value="<?= htmlspecialchars((string)($fxMon['donate_url'] ?? '')) ?>" placeholder="https://boosty.to/…" maxlength="255"></div>
                <div class="field"><label>Подпись под кнопкой <small style="color:var(--tm);">(необязательно)</small></label>
                    <input type="text" name="donate_note" value="<?= htmlspecialchars((string)($fxMon['donate_note'] ?? '')) ?>" placeholder="Все донаты идут на новые уровни" maxlength="160"></div>
                <button type="submit" class="btn btn-p" style="width:100%;justify-content:center;" <?= $fxCan ? '' : 'disabled' ?>>
                    <span class="material-icons">save</span>Сохранить донаты
                </button>
            </form>
        </div>

        <!-- Закрытая комната -->
        <div class="card" id="room">
            <div class="card-title"><span class="material-icons">lock</span>Закрытая комната
                <span style="margin-left:auto;font-size:10px;background:var(--elev);color:var(--tm);padding:1px 8px;border-radius:4px;border:1px solid var(--bd);">скоро</span></div>
            <div style="font-size:12px;color:var(--ts);line-height:1.6;margin-bottom:14px;">
                Платный контент для тех, кто поддерживает студию: ранние сборки, закулисье, наброски. Вход пока не открыт — кнопка на странице студии
                будет неактивной, а вторая вкладка рядом с девблогом появится позже. Настройки сохранятся и подхватятся автоматически.
            </div>
            <form method="POST">
                <?= csrf_field() ?><input type="hidden" name="section" value="fx_room">
                <label style="display:flex;align-items:center;gap:10px;cursor:pointer;margin-bottom:14px;">
                    <input type="checkbox" name="room_on" value="1" style="accent-color:var(--p);width:16px;height:16px;" <?= !empty($fxMon['room_on']) ? 'checked' : '' ?>>
                    <span style="font-size:13px;font-weight:600;">Показывать «Закрытую комнату»</span>
                </label>
                <div class="field"><label>Название</label>
                    <input type="text" name="room_title" value="<?= htmlspecialchars((string)($fxMon['room_title'] ?? '')) ?>" placeholder="Закулисье" maxlength="80"></div>
                <div class="field"><label>Что внутри</label>
                    <textarea name="room_desc" maxlength="400" style="min-height:80px;" placeholder="Ранние сборки, наброски, голосования"><?= htmlspecialchars((string)($fxMon['room_desc'] ?? '')) ?></textarea></div>
                <div class="field"><label>Цена доступа, монет <small style="color:var(--tm);">(пусто — без цены)</small></label>
                    <input type="number" name="room_price" min="0" value="<?= htmlspecialchars((string)($fxMon['room_price'] ?? '')) ?>" placeholder="150"></div>
                <button type="submit" class="btn btn-p" style="width:100%;justify-content:center;" <?= $fxCan ? '' : 'disabled' ?>>
                    <span class="material-icons">save</span>Сохранить комнату
                </button>
            </form>
        </div>
    </div>

    <!-- Обратная связь -->
    <div class="card" id="links">
        <div class="card-title"><span class="material-icons">forum</span>Обратная связь</div>
        <div style="font-size:12px;color:var(--ts);line-height:1.6;margin-bottom:14px;">
            Куда посетителям писать студии: Telegram, Discord, почта, сайт. До 8 ссылок — они покажутся в блоке «Обратная связь» на странице студии.
            Почту можно указать просто адресом, схему <code>https://</code> добавим сами.
        </div>
        <form method="POST">
            <?= csrf_field() ?><input type="hidden" name="section" value="fx_links">
            <div id="fx-link-rows">
                <?php foreach ($fxLinks as $l): ?>
                    <div style="display:grid;grid-template-columns:130px 1fr;gap:8px;margin-bottom:8px;">
                        <div class="field" style="margin:0;"><input type="text" name="link_label[]" value="<?= htmlspecialchars((string)$l['label']) ?>" placeholder="Название" maxlength="48"></div>
                        <div class="field" style="margin:0;"><input type="text" name="link_url[]" value="<?= htmlspecialchars((string)$l['url']) ?>" placeholder="t.me/… или почта" maxlength="255"></div>
                    </div>
                <?php endforeach; ?>
            </div>
            <button type="button" class="btn btn-g" id="fx-link-add" style="margin-bottom:12px;"><span class="material-icons">add</span>Ещё ссылка</button>
            <button type="submit" class="btn btn-p" style="width:100%;justify-content:center;" <?= $fxCan ? '' : 'disabled' ?>>
                <span class="material-icons">save</span>Сохранить ссылки
            </button>
        </form>
    </div>
</div>
</section>

<?php include __DIR__ . '/includes/mon_assets.php'; ?>
<script>
(function () {
    var CFG = <?= json_encode([
        'csrf' => csrf_token(),
        'profile' => ['fee_payer' => $p['fee_payer'], 'fee_pct' => (float)$p['fee_pct'], 'fee_off' => (int)$p['fee_off'],
                      'tax_on' => (int)$p['tax_on'], 'tax_pct' => (float)$p['tax_pct']],
        'income' => $income, 'free_upto' => MON_FEE_FREE_UPTO, 'balance' => $balance,
        // списком пар, а не объектом: в JS ключи-числа ('5', '22') встают перед 'none', и порядок ломается
        'vat' => array_map(fn($s) => array_map(null, array_keys(mon_vat_options($s)), mon_vat_options($s)),
                           array_combine(array_keys(mon_tax_systems('ip')), array_keys(mon_tax_systems('ip')))),
    ], JSON_UNESCAPED_UNICODE) ?>;
    window.MN && MN.init(CFG);

    var wizard = document.getElementById('mn-wizard');
    var draftStatus = document.getElementById('mn-draft-status');
    if (wizard && wizard.dataset.autosave === '1') {
        var draftTimer = null;
        var draftRunning = false;
        var draftQueued = false;
        var wizardSubmitting = false;

        var saveDraft = async function () {
            if (draftRunning) {
                draftQueued = true;
                return;
            }
            draftRunning = true;
            var fd = new FormData(wizard);
            fd.set('mon', 'draft_save');
            fd.delete('offer_accept');
            if (draftStatus) draftStatus.textContent = 'Сохраняю черновик…';
            try {
                var response = await fetch(window.location.pathname, {
                    method: 'POST',
                    body: fd,
                    credentials: 'same-origin',
                    headers: {'X-Requested-With': 'XMLHttpRequest'}
                });
                var result = await response.json();
                if (!response.ok || !result.ok) throw new Error(result.message || 'Не удалось сохранить черновик.');
                if (draftStatus) draftStatus.textContent = 'Черновик сохранён';
            } catch (error) {
                if (draftStatus) draftStatus.textContent = error.message || 'Ошибка сохранения черновика';
            } finally {
                draftRunning = false;
                if (draftQueued) {
                    draftQueued = false;
                    saveDraft();
                }
            }
        };

        var scheduleDraft = function (delay) {
            clearTimeout(draftTimer);
            draftTimer = setTimeout(saveDraft, delay);
        };

        wizard.addEventListener('input', function () { scheduleDraft(650); });
        wizard.addEventListener('change', function () { scheduleDraft(250); });
        wizard.addEventListener('click', function (event) {
            if (event.target.closest('#mn-next, #mn-prev')) scheduleDraft(100);
        });
        wizard.addEventListener('submit', function () {
            wizardSubmitting = true;
            clearTimeout(draftTimer);
        });
        document.addEventListener('visibilitychange', function () {
            if (document.hidden && !wizardSubmitting) {
                clearTimeout(draftTimer);
                var data = new FormData(wizard);
                data.set('mon', 'draft_save');
                data.delete('offer_accept');
                navigator.sendBeacon(window.location.pathname, data);
            }
        });
    }

    var consentForm = document.getElementById('mn-consent-upload');
    var consentInput = document.querySelector('input[name="consent_file"]');
    var consentStatus = document.getElementById('mn-consent-status');
    var consentButton = consentForm && document.querySelector('[form="mn-consent-upload"][type="submit"]');
    if (consentForm && consentInput) {
        consentForm.addEventListener('submit', async function (event) {
            event.preventDefault();
            if (!consentInput.files || !consentInput.files.length) {
                if (consentStatus) consentStatus.textContent = 'Сначала выберите файл.';
                return;
            }
            var data = new FormData(consentForm);
            if (!data.has('consent_file')) data.append('consent_file', consentInput.files[0]);
            if (consentButton) consentButton.disabled = true;
            if (consentStatus) consentStatus.textContent = 'Загружаю согласие…';
            try {
                var response = await fetch(window.location.pathname, {
                    method: 'POST',
                    body: data,
                    credentials: 'same-origin',
                    headers: {'X-Requested-With': 'XMLHttpRequest'}
                });
                var result = await response.json();
                if (!response.ok || !result.ok) throw new Error(result.message || 'Не удалось загрузить файл.');
                if (consentStatus) consentStatus.textContent = 'Загружено: ' + result.name;
                consentInput.value = '';
            } catch (error) {
                if (consentStatus) consentStatus.textContent = error.message || 'Ошибка загрузки согласия.';
            } finally {
                if (consentButton) consentButton.disabled = false;
            }
        });
    }
})();
</script>
<?php require_once(__DIR__ . '/includes/footer.php'); ?>
