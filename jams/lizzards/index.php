
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>DUSTORE × Русы против Ящеров</title>
    <link rel="stylesheet" href="style.css?v=<?= rand(1, 100000) ?>">
</head>
<body>

    <?php require_once('../../swad/static/elements/header.php'); ?>

    <main class="jam-page">
        <div class="jam-background"></div>

        <img
            class="jam-character jam-character-left"
            src="https://oddonegaming.gg/images/portraits/dobrynya.webp"
            alt=""
        >

        <img
            class="jam-character jam-character-right"
            src="https://perwahl.github.io/SOVLRules/_astro/saurianWarlord.sgMy_OTi_Z1UQqTM.webp"
            alt=""
        >

        <section class="jam-container">

            <header class="jam-banner">
                <div class="jam-banner-title">
                    <span class="jam-dustore">DUSTORE</span>
                    <span class="jam-cross">×</span>
                    <span class="jam-event">РУСЫ ПРОТИВ ЯЩЕРОВ</span>
                </div>

                <div class="jam-ornament"></div>
            </header>

            <nav class="jam-navigation">
                <a href="?tab=participants"
                   class="<?= (!isset($_GET['tab']) || $_GET['tab'] === 'participants') ? 'active' : '' ?>">
                    Участники
                </a>

                <span class="jam-nav-divider">|</span>

                <a href="?tab=builds"
                   class="<?= ($_GET['tab'] ?? '') === 'builds' ? 'active' : '' ?>">
                    Билды
                </a>
            </nav>

            <div class="jam-content">

                <?php if (($_GET['tab'] ?? 'participants') === 'builds'): ?>

                    <div class="jam-empty">
                        <span>Здесь будут опубликованы билды участников.</span>
                    </div>

                <?php else: ?>

                    <div class="jam-register-wrapper">
                        <a href="#" class="jam-register">
                            Зарегистрироваться на джем
                        </a>
                    </div>

                <?php endif; ?>

            </div>

        </section>
    </main>

</body>
</html>
