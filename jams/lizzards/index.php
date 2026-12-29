<?php
$tab = $_GET['tab'] ?? 'info';

if (!in_array($tab, ['participants', 'builds', 'info', 'partners'], true)) {
    $tab = 'info';
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>DUSTORE × Русы против Ящеров</title>
    <link rel="stylesheet" href="/jams/lizzards/style.css?v=<?= filemtime(__DIR__ . '/style.css') ?>">
    <link rel="stylesheet" href="/jams/lizzards/art.css?v=<?= filemtime(__DIR__ . '/art.css') ?>">
</head>
<body>

<?php require_once(__DIR__ . '/../../swad/static/elements/header.php'); ?>

<main class="jam-page" data-tab="<?= htmlspecialchars($tab, ENT_QUOTES, 'UTF-8') ?>">
    <div class="jam-background" aria-hidden="true"></div>

    <img
        class="jam-character jam-character-left"
        src="/jams/lizzards/assets/rus.webp"
        alt=""
        aria-hidden="true"
    >

    <img
        class="jam-character jam-character-right"
        src="/jams/lizzards/assets/lizard.webp"
        alt=""
        aria-hidden="true"
    >

    <section class="jam-container">

        <header class="jam-banner">
            <h1 class="jam-banner-title">
                <img src="/jams/lizzards/assets/title.webp" alt="DUSTORE × Русы против Ящеров">
            </h1>
            <img class="jam-ornament" src="/jams/lizzards/assets/ornament.webp" alt="" aria-hidden="true">
        </header>

        <div class="jam-stats">
            <div class="jam-stat">
                <div class="jam-stat-value">1352</div>
                <div class="jam-stat-label">УЧАСТНИКОВ</div>
            </div>

            <div class="jam-stat">
                <div class="jam-stat-value">125</div>
                <div class="jam-stat-label">КОМАНД</div>
            </div>

            <div class="jam-stat">
                <div class="jam-stat-value">576</div>
                <div class="jam-stat-label">СОЛО</div>
            </div>

        </div>

        <div class="jam-registration">
            <div class="jam-registration-info">
                <div class="jam-registration-title">
                    ТВОЯ БИТВА НАЧИНАЕТСЯ ЗДЕСЬ
                </div>

                <div class="jam-registration-description">
                    Собирай команду, придумывай игру и участвуй в великой битве Русов против Ящеров!
                </div>

                <div class="jam-registration-dates">
                    Регистрация
                    <span>01 ЯНВАРЯ</span>
                    <span class="jam-date-line"></span>
                    <span>15 ЯНВАРЯ 2027</span>
                </div>
            </div>

            <div class="jam-register-wrapper">
                <a href="https://dev.dustore.ru/jams" class="jam-register">
                    Зарегистрироваться на джем
                    <span>→</span>
                </a>
                <div class="jam-register-hint">
                    Участие бесплатное
                </div>
            </div>
        </div>

        <nav class="jam-navigation">
            <a href="?tab=info" class="<?= $tab === 'info' ? 'active' : '' ?>">
                Информация
            </a>
            <span class="jam-nav-divider">|</span>


            <a href="?tab=participants" class="<?= $tab === 'participants' ? 'active' : '' ?>">
                Участники
            </a>

            <span class="jam-nav-divider">|</span>

            <a href="?tab=builds" class="<?= $tab === 'builds' ? 'active' : '' ?>">
                Билды
            </a>

            <span class="jam-nav-divider">|</span>

            <a href="?tab=partners" class="<?= $tab === 'partners' ? 'active' : '' ?>">
                Партнёры
            </a>

        </nav>

        <div class="jam-content">

            <?php if ($tab === 'builds'): ?>

                <div class="jam-empty">
                    <span>Здесь будут опубликованы билды участников.</span>
                </div>

            <?php elseif ($tab === 'info'): ?>

                <div class="jam-info">

                    <section class="jam-info-prize">
                        <div>
                            <div class="jam-info-prize-value">300 000 ₽</div>
                            <div class="jam-info-muted">ПРИЗОВОЙ ФОНД И ЭКСКЛЮЗИВНЫЙ МЕРЧ</div>
                        </div>

                        <div class="jam-info-final">
                            <div class="jam-section-overline">ФИНАЛ И НАГРАЖДЕНИЕ</div>
                            <div class="jam-info-final-date">?? МАРТА 2027</div>
                            <div class="jam-info-muted">г. КРАСНОДАР</div>
                        </div>
                    </section>

                    <section class="jam-info-section">
                        <div class="jam-section-title">О ЧЁМ ДЖЕМ?</div>

                        <p>
                            Создай игру по мотивам вселенной «Русы против Ящеров».
                            Участвуй самостоятельно или собери команду с другими разработчиками.
                            За 31 день создай игру, представь её сообществу и поборись за призы.
                        </p>
                    </section>

                    <section class="jam-info-section">
                        <div class="jam-section-title">КАК УЧАСТВОВАТЬ?</div>

                        <ul class="jam-info-rules">
                            <li>Регистрация и формирование команд проходят с 1 по 15 января.</li>
                            <li>Участвовать можно командой или самостоятельно.</li>
                            <li>Разработка игры длится с 15 января по 15 февраля — 31 день.</li>
                            <li>Готовую игру необходимо представить в виде билда.</li>
                            <li>После технической проверки игры участвуют в голосовании.</li>
                        </ul>
                    </section>

                <?php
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
?>

                    <section class="jam-info-section">
                        <div class="jam-section-title">ЭТАПЫ ДЖЕМА</div>

                        <div class="jam-timeline-shell">
                            <button class="jam-timeline-arrow jam-timeline-prev" type="button" aria-label="Предыдущие этапы">
                                ‹
                            </button>

                            <div class="jam-timeline" id="jamTimeline">

                            <div class="jam-timeline-item <?= $activeStage === 0 ? 'active' : '' ?>" data-stage="0">
                                <div class="jam-timeline-marker">I</div>
                                <div class="jam-timeline-content">
                                    <div class="jam-timeline-date">01 — 15 ЯНВАРЯ</div>
                                    <div class="jam-timeline-title">Регистрация и поиск команды</div>
                                    <div class="jam-timeline-description">
                                        Регистрация участников, знакомство и формирование команд.
                                    </div>
                                </div>
                            </div>

                            <div class="jam-timeline-item <?= $activeStage === 1 ? 'active' : '' ?>" data-stage="1">
                                <div class="jam-timeline-marker">II</div>
                                <div class="jam-timeline-content">
                                    <div class="jam-timeline-date">15 ЯНВАРЯ, 18:00 МСК</div>
                                    <div class="jam-timeline-title">Раскрытие условия джема</div>
                                    <div class="jam-timeline-description">
                                        Фиксация составов команд и раскрытие секретного условия.
                                    </div>
                                </div>
                            </div>

                            <div class="jam-timeline-item <?= $activeStage === 2 ? 'active' : '' ?>" data-stage="2">
                                <div class="jam-timeline-marker">III</div>
                                <div class="jam-timeline-content">
                                    <div class="jam-timeline-date">15 ЯНВАРЯ — 15 ФЕВРАЛЯ</div>
                                    <div class="jam-timeline-title">Разработка игр</div>
                                    <div class="jam-timeline-description">
                                        31 день на создание игры.
                                    </div>
                                </div>
                            </div>

                            <div class="jam-timeline-item <?= $activeStage === 3 ? 'active' : '' ?>" data-stage="3">
                                <div class="jam-timeline-marker">IV</div>
                                <div class="jam-timeline-content">
                                    <div class="jam-timeline-date">16 — 21 ФЕВРАЛЯ</div>
                                    <div class="jam-timeline-title">Проверка билдов</div>
                                    <div class="jam-timeline-description">
                                        Техническая проверка представленных игр.
                                    </div>
                                </div>
                            </div>

                            <div class="jam-timeline-item <?= $activeStage === 4 ? 'active' : '' ?>" data-stage="4">
                                <div class="jam-timeline-marker">V</div>
                                <div class="jam-timeline-content">
                                    <div class="jam-timeline-date">22 — 24 ФЕВРАЛЯ</div>
                                    <div class="jam-timeline-title">Медиа-волна</div>
                                    <div class="jam-timeline-description">
                                        Публикация материалов об играх участников.
                                    </div>
                                </div>
                            </div>

                            <div class="jam-timeline-item <?= $activeStage === 5 ? 'active' : '' ?>" data-stage="5">
                                <div class="jam-timeline-marker">VI</div>
                                <div class="jam-timeline-content">
                                    <div class="jam-timeline-date">25 ФЕВРАЛЯ — 14 МАРТА</div>
                                    <div class="jam-timeline-title">Голосование</div>
                                    <div class="jam-timeline-description">
                                        Голосование сообщества. 8 марта — формирование шорт-листа.
                                    </div>
                                </div>
                            </div>

                            <div class="jam-timeline-item <?= $activeStage === 6 ? 'active' : '' ?>" data-stage="6">
                                <div class="jam-timeline-marker">VII</div>
                                <div class="jam-timeline-content">
                                    <div class="jam-timeline-date">15 — 19 МАРТА</div>
                                    <div class="jam-timeline-title">Подготовка финала</div>
                                    <div class="jam-timeline-description">
                                        Подготовка к очному финалу и награждению.
                                    </div>
                                </div>
                            </div>

                            <div class="jam-timeline-item <?= $activeStage === 7 ? 'active' : '' ?>" data-stage="7">
                                <div class="jam-timeline-marker">VIII</div>
                                <div class="jam-timeline-content">
                                    <div class="jam-timeline-date">20 МАРТА</div>
                                    <div class="jam-timeline-title">Финал в Краснодаре</div>
                                    <div class="jam-timeline-description">
                                        Очная встреча участников и награждение победителей.
                                    </div>
                                </div>
                            </div>
                      
                        </div>
                          <button class="jam-timeline-arrow jam-timeline-next" type="button" aria-label="Следующие этапы">
                                ›
                            </button>
                            </div>
                            </section>

                    <section class="jam-secret-condition">
                        <div class="jam-secret-title">СЕКРЕТНОЕ УСЛОВИЕ</div>
                        <div class="jam-secret-text">
                            «????»
                        </div>
                        <div class="jam-info-muted">
                            Условие будет раскрыто после закрытия регистрации.
                        </div>
                    </section>

                </div>

                <?php elseif ($tab === 'partners'): ?>

                <div class="jam-partners">

                    <div class="jam-section-title">ПАРТНЁРЫ ДЖЕМА</div>

                    <div class="jam-partners-list">

                        <div class="jam-partner">
                            <div class="jam-partner-logo">?</div>
                            <div class="jam-partner-name">Smola Games</div>
                            <div class="jam-partner-description">Правообладатель</div>
                        </div>

                        <div class="jam-partner">
                            <div class="jam-partner-logo">?</div>
                            <div class="jam-partner-name">Профессор Багиров</div>
                            <div class="jam-partner-description">Инициатор</div>
                        </div>

                        <div class="jam-partner">
                            <div class="jam-partner-logo">?</div>
                            <div class="jam-partner-name">Dustore</div>
                            <div class="jam-partner-description">Организатор</div>
                        </div>

                        <div class="jam-partner">
                            <div class="jam-partner-logo">?</div>
                            <div class="jam-partner-name">Краснодарский Геймдев</div>
                            <div class="jam-partner-description">Организационный партнёр</div>
                        </div>

                        <div class="jam-partner">
                            <div class="jam-partner-logo">?</div>
                            <div class="jam-partner-name">ООО "Фолкплей"</div>
                            <div class="jam-partner-description">Финансовый партнёр</div>
                        </div>

                    </div>

                </div>

            <?php else: ?>

                <div class="jam-participants">

                    <!-- <div class="jam-participants-header">
                        <div>
                            <div class="jam-section-overline">СООБЩЕСТВО ДЖЕМА</div>
                            <div class="jam-section-title">УЧАСТНИКИ</div>
                        </div>

                        <div class="jam-participants-count">
                            <span>—</span> УЧАСТНИКОВ
                        </div>
                    </div>

                    <div class="jam-participants-toolbar">
                        <div class="jam-search">
                            <span>⌕</span>
                            <input type="text" placeholder="Поиск участников...">
                        </div>

                        <div class="jam-filters">
                            <button class="active">Все</button>
                            <button>Ищут команду</button>
                            <button>В команде</button>
                            <button>Соло</button>
                        </div>
                    </div>

                    <div class="jam-table-wrapper">
                        <table class="jam-table">
                            <thead>
                                <tr>
                                    <th>УЧАСТНИК</th>
                                    <th>СПЕЦИАЛИЗАЦИЯ</th>
                                    <th>КОМАНДА</th>
                                    <th>ФОРМАТ</th>
                                </tr>
                            </thead>

                            <tbody>
                                <tr>
                                    <td>
                                        <div class="jam-user">
                                            <div class="jam-avatar">?</div>
                                            <span>Участник #001</span>
                                        </div>
                                    </td>
                                    <td><span class="jam-role">Программист</span></td>
                                    <td>—</td>
                                    <td><span class="jam-participant-status searching">Ищет команду</span></td>
                                </tr>

                                <tr>
                                    <td>
                                        <div class="jam-user">
                                            <div class="jam-avatar">?</div>
                                            <span>Участник #002</span>
                                        </div>
                                    </td>
                                    <td><span class="jam-role">2D-художник</span></td>
                                    <td>Команда #001</td>
                                    <td><span class="jam-participant-status teamed">В команде</span></td>
                                </tr>

                                <tr>
                                    <td>
                                        <div class="jam-user">
                                            <div class="jam-avatar">?</div>
                                            <span>Участник #003</span>
                                        </div>
                                    </td>
                                    <td><span class="jam-role">Геймдизайнер</span></td>
                                    <td>—</td>
                                    <td><span class="jam-participant-status solo">Соло</span></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <div class="jam-table-footer">
                        <span>ДЕМОНСТРАЦИОННЫЕ ДАННЫЕ</span>
                        <span>ПОКАЗАНО 3 УЧАСТНИКА</span>
                    </div> -->

                    <div class="jam-empty">
                        <span>Участников пока нет</span>
                    </div>
                </div>

            <?php endif; ?>

        </div>

    </section>
</main>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const timeline = document.getElementById('jamTimeline');

    if (!timeline) return;

    const items = [...timeline.querySelectorAll('.jam-timeline-item')];
    const prev = document.querySelector('.jam-timeline-prev');
    const next = document.querySelector('.jam-timeline-next');

    const activeItem = timeline.querySelector('.jam-timeline-item.active');

    function updateButtons() {
        prev.disabled = timeline.scrollLeft <= 2;
        next.disabled = timeline.scrollLeft + timeline.clientWidth >= timeline.scrollWidth - 2;
    }

    function scrollToItem(item) {
        if (!item) return;

        const left = item.offsetLeft - (timeline.clientWidth - item.offsetWidth) / 2;

        timeline.scrollTo({
            left: Math.max(0, left),
            behavior: 'smooth'
        });
    }

    prev.addEventListener('click', () => {
        timeline.scrollBy({
            left: -timeline.clientWidth * 0.75,
            behavior: 'smooth'
        });
    });

    next.addEventListener('click', () => {
        timeline.scrollBy({
            left: timeline.clientWidth * 0.75,
            behavior: 'smooth'
        });
    });

    timeline.addEventListener('scroll', updateButtons);

    timeline.addEventListener('wheel', (event) => {
        if (Math.abs(event.deltaY) > Math.abs(event.deltaX)) {
            event.preventDefault();
            timeline.scrollLeft += event.deltaY;
        }
    }, { passive: false });

    updateButtons();

    if (activeItem) {
        requestAnimationFrame(() => {
            scrollToItem(activeItem);
            updateButtons();
        });
    }
});
</script>
</body>
</html>
