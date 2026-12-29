<?php
$tab = $_GET['tab'] ?? 'info';

if (!in_array($tab, ['participants', 'builds', 'info', 'partners'], true)) {
    $tab = 'info';
}

$title = 'Русы против Ящеров — Dustore';
$bodyClass = 'p-jam';
$hideNav = true;
$hideHead = true;

$headExtra .= '<link rel="stylesheet" href="/m/css/jam.css?v=1">';

date_default_timezone_set('Europe/Moscow');

$now = new DateTimeImmutable();

$stages = [
    ['2027-01-01 00:00', '2027-01-15 17:59:59'],
    ['2027-01-15 18:00', '2027-01-15 23:59:59'],
    ['2027-01-16 00:00', '2027-02-15 23:59:59'],
    ['2027-02-16 00:00', '2027-02-21 23:59:59'],
    ['2027-02-22 00:00', '2027-02-24 23:59:59'],
    ['2027-02-25 00:00', '2027-03-14 23:59:59'],
    ['2027-03-15 00:00', '2027-03-19 23:59:59'],
    ['2027-03-20 00:00', '2027-03-20 23:59:59'],
];

$activeStage = 0;

foreach ($stages as $index => [$start, $end]) {
    $stageStart = new DateTimeImmutable($start);
    $stageEnd = new DateTimeImmutable($end);

    if ($now >= $stageStart && $now <= $stageEnd) {
        $activeStage = $index;
        break;
    }

    if ($now > $stageEnd) {
        $activeStage = min($index + 1, count($stages) - 1);
    }
}

$tabs = [
    'info' => 'Информация',
    'participants' => 'Участники',
    'builds' => 'Билды',
    'partners' => 'Партнёры',
];

$timeline = [
    ['I', '01 — 15 ЯНВАРЯ', 'Регистрация и поиск команды', 'Регистрация участников, знакомство и формирование команд.'],
    ['II', '15 ЯНВАРЯ, 18:00 МСК', 'Раскрытие условия джема', 'Фиксация составов команд и раскрытие секретного условия.'],
    ['III', '15 ЯНВАРЯ — 15 ФЕВРАЛЯ', 'Разработка игр', '31 день на создание игры.'],
    ['IV', '16 — 21 ФЕВРАЛЯ', 'Проверка билдов', 'Техническая проверка представленных игр.'],
    ['V', '22 — 24 ФЕВРАЛЯ', 'Медиа-волна', 'Публикация материалов об играх участников.'],
    ['VI', '25 ФЕВРАЛЯ — 14 МАРТА', 'Голосование', 'Голосование сообщества. 8 марта — формирование шорт-листа.'],
    ['VII', '15 — 19 МАРТА', 'Подготовка финала', 'Подготовка к очному финалу и награждению.'],
    ['VIII', '20 МАРТА', 'Финал в Краснодаре', 'Очная встреча участников и награждение победителей.'],
];

$footExtra .= <<<'HTML'
<script>
document.addEventListener('DOMContentLoaded', () => {
    const timeline = document.querySelector('.mj-timeline');
    const activeItem = timeline?.querySelector('.is-active');

    if (timeline && activeItem) {
        activeItem.scrollIntoView({
            behavior: 'instant',
            block: 'nearest',
            inline: 'center'
        });
    }
});
</script>
HTML;
?>

<div class="mj-page">
    <div class="mj-background"></div>

    <a class="mj-back" href="/m/">
        <span>‹</span>
        Dustore
    </a>

    <div class="mj-hero">
        <img class="mj-character mj-character-left" src="https://oddonegaming.gg/images/portraits/dobrynya.webp" alt="">
        <img class="mj-character mj-character-right" src="https://perwahl.github.io/SOVLRules/_astro/saurianWarlord.sgMy_OTi_Z1UQqTM.webp" alt="">

        <div class="mj-brand">
            <div class="mj-dustore">DUSTORE</div>
            <div class="mj-cross">×</div>
            <div class="mj-event">РУСЫ ПРОТИВ ЯЩЕРОВ</div>
        </div>

        <div class="mj-subtitle">БОЛЬШАЯ БИТВА НАЧИНАЕТСЯ</div>
    </div>

    <main class="mj-content">
        <section class="mj-stats">
            <div class="mj-stat">
                <strong>1352</strong>
                <span>УЧАСТНИКОВ</span>
            </div>
            <div class="mj-stat">
                <strong>125</strong>
                <span>КОМАНД</span>
            </div>
            <div class="mj-stat">
                <strong>576</strong>
                <span>СОЛО</span>
            </div>
        </section>

        <section class="mj-registration">
            <div class="mj-overline">ОТКРЫТАЯ РЕГИСТРАЦИЯ</div>
            <h1>ТВОЯ БИТВА НАЧИНАЕТСЯ ЗДЕСЬ</h1>
            <p>Собирай команду, придумывай игру и участвуй в великой битве Русов против Ящеров!</p>
            <div class="mj-dates">01 ЯНВАРЯ <span>—</span> 15 ЯНВАРЯ 2027</div>
            <a class="mj-register" href="#">Зарегистрироваться на джем <span>→</span></a>
            <div class="mj-free">Участие бесплатное</div>
        </section>

        <nav class="mj-tabs">
            <?php foreach ($tabs as $key => $label): ?>
                <a href="/m/jam?tab=<?= urlencode($key) ?>" class="<?= $tab === $key ? 'active' : '' ?>">
                    <?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?>
                </a>
            <?php endforeach; ?>
        </nav>

        <?php if ($tab === 'info'): ?>
            <div class="mj-section">
                <section class="mj-prize">
                    <div class="mj-overline">ПРИЗОВОЙ ФОНД</div>
                    <div class="mj-prize-value">300 000 ₽</div>
                    <div class="mj-muted">И ЭКСКЛЮЗИВНЫЙ МЕРЧ</div>
                    <div class="mj-final">
                        <div class="mj-overline">ФИНАЛ И НАГРАЖДЕНИЕ</div>
                        <strong>20 МАРТА 2027</strong>
                        <span>г. КРАСНОДАР</span>
                    </div>
                </section>

                <section class="mj-block">
                    <h2>О ЧЁМ ДЖЕМ?</h2>
                    <p>Создай игру по мотивам вселенной «Русы против Ящеров». Участвуй самостоятельно или собери команду с другими разработчиками. За 31 день создай игру, представь её сообществу и поборись за призы.</p>
                </section>

                <section class="mj-block">
                    <h2>КАК УЧАСТВОВАТЬ?</h2>
                    <ul>
                        <li>Регистрация и формирование команд проходят с 1 по 15 января.</li>
                        <li>Участвовать можно командой или самостоятельно.</li>
                        <li>Разработка игры длится с 15 января по 15 февраля — 31 день.</li>
                        <li>Готовую игру необходимо представить в виде билда.</li>
                        <li>После технической проверки игры участвуют в голосовании.</li>
                    </ul>
                </section>

                <section class="mj-block">
                    <div class="mj-heading">
                        <div class="mj-overline">КАЛЕНДАРЬ СОБЫТИЯ</div>
                        <h2>ЭТАПЫ ДЖЕМА</h2>
                    </div>

                    <div class="mj-timeline">
                        <?php foreach ($timeline as $index => $stage): ?>
                            <article class="mj-stage <?= $activeStage === $index ? 'is-active' : '' ?>">
                                <div class="mj-stage-marker"><?= $stage[0] ?></div>
                                <div class="mj-stage-date"><?= $stage[1] ?></div>
                                <h3><?= $stage[2] ?></h3>
                                <p><?= $stage[3] ?></p>
                                <?php if ($activeStage === $index): ?>
                                    <span class="mj-current">ТЕКУЩИЙ ЭТАП</span>
                                <?php endif; ?>
                            </article>
                        <?php endforeach; ?>
                    </div>
                </section>

                <section class="mj-secret">
                    <div class="mj-overline">СЕКРЕТНОЕ УСЛОВИЕ</div>
                    <h2>«????»</h2>
                    <p>Условие будет раскрыто после закрытия регистрации.</p>
                </section>
            </div>

        <?php elseif ($tab === 'partners'): ?>
            <section class="mj-section">
                <h2 class="mj-page-title">ПАРТНЁРЫ ДЖЕМА</h2>
                <div class="mj-partners">
                    <article class="mj-partner"><div class="mj-partner-logo">?</div><strong>Smola Games</strong><span>Правообладатель</span></article>
                    <article class="mj-partner"><div class="mj-partner-logo">?</div><strong>Профессор Багиров</strong><span>Инициатор</span></article>
                    <article class="mj-partner"><div class="mj-partner-logo">?</div><strong>Dustore</strong><span>Организатор</span></article>
                    <article class="mj-partner"><div class="mj-partner-logo">?</div><strong>Краснодарский Геймдев</strong><span>Организационный партнёр</span></article>
                    <article class="mj-partner"><div class="mj-partner-logo">?</div><strong>ООО «Фолкплей»</strong><span>Финансовый партнёр</span></article>
                </div>
            </section>

        <?php elseif ($tab === 'builds'): ?>
            <div class="mj-empty">Здесь будут опубликованы билды участников.</div>

        <?php else: ?>
            <div class="mj-empty">Участников пока нет.</div>
        <?php endif; ?>

        <a class="mj-desktop-link" href="/jams/lizzards/?desktop=1">Открыть полную версию сайта</a>
    </main>
</div>
