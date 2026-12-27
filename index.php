<?php
ob_start();
session_start();

require_once __DIR__ . '/swad/controllers/mobile_redirect.php';
mobile_redirect_if_needed();
?>
<!DOCTYPE html>
<html lang="ru">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dustore - Игровая платформа для разработчиков и игроков</title>
    <link rel="manifest" crossorigin="use-credentials" href="manifest.json">
    <link rel="stylesheet" href="swad/css/pages.css">
    <link href="https://fonts.googleapis.com/css2?family=Press+Start+2P&display=swap" rel="stylesheet">

    <?php require_once('swad/controllers/ymcounter.php'); ?>
</head>

<!-- ===== HELLFIRE BACKGROUND ===== -->
<style>
    .hellfire-bg {
        position: fixed;
        left: 0;
        right: 0;
        bottom: 0;
        height: 65vh;
        z-index: 1;
        pointer-events: none;
        overflow: hidden;
        display: none;
        /* пламя реагирует на курсор, поэтому слой должен перерисовываться
     синхронно с движением мыши, но сам события не перехватывает */
    }

    body.madness-theme .hellfire-bg {
        display: block;
    }

    /* тёплое свечение по низу экрана — то, что «идёт» от огня */
    .hellfire-bg::after {
        content: "";
        position: absolute;
        left: 0;
        right: 0;
        bottom: 0;
        height: 16vh;
        background: linear-gradient(to top,
                rgba(255, 70, 10, 0.16) 0%,
                rgba(255, 40, 0, 0.06) 40%,
                transparent 100%);
        pointer-events: none;
        mix-blend-mode: screen;
        animation: hellAmbient 4.2s ease-in-out infinite;
    }

    @keyframes hellAmbient {

        0%,
        100% {
            opacity: 0.7;
        }

        50% {
            opacity: 1;
        }
    }

    .hellfire-bg__inner {
        position: absolute;
        left: 0;
        right: 0;
        bottom: 0;
        height: 100%;
        will-change: transform;
        /* начальная позиция: огонь спрятан почти целиком, торчат только кончики */
        transform: translateY(var(--fire-shift, 92%));
    }

    .hellfire-bg__inner canvas {
        position: absolute;
        left: 0;
        bottom: 0;
        width: 100%;
        height: 100%;
        display: block;
        image-rendering: pixelated;
        image-rendering: crisp-edges;
    }

    /* мягкий ореол вокруг самого пламени — не «шар», а свет, что даёт огонь */
    .hellfire-bg__halo {
        position: absolute;
        left: -6%;
        right: -6%;
        bottom: -4%;
        height: 70%;
        background: radial-gradient(ellipse 65% 60% at 50% 100%,
                rgba(255, 90, 20, 0.28) 0%,
                rgba(255, 40, 0, 0.10) 45%,
                transparent 78%);
        pointer-events: none;
        animation: hellHalo 3.2s ease-in-out infinite;
        mix-blend-mode: screen;
    }

    @keyframes hellHalo {

        0%,
        100% {
            opacity: 0.75;
        }

        50% {
            opacity: 1;
        }
    }

    /* Поднимаем основной контент над фоном. Плавающие элементы
   (header, vote-banner, quick-access, Дасти) уже имеют z-index
   выше 2, поэтому их трогать не нужно. */
    main,
    .footer {
        position: relative;
        z-index: 2;
    }

    @media (prefers-reduced-motion: reduce) {

        .hellfire-bg::after,
        .hellfire-bg__halo {
            animation: none;
        }
    }

/* ===== PROMO TILES — три баннера новых сервисов =====
   Идут сразу под hero-текстом, читаются как «продолжение» той же связки.
   Отрицательный margin-top подтягивает блок ближе, чтобы между h1/p и
   баннерами не зияла дырка: .hero имеет min-height:100vh, но контент
   внутри по центру, поэтому внизу остаётся пустое место. */
.promo-strip {
    padding: 0 0 60px;
    margin-top: -360px;
    position: relative;
    z-index: 2;
}

.promo-strip--off { visibility: hidden; pointer-events: none; }

.promo-row {
    max-width: 1200px;
    margin: 0 auto;
    padding: 0 20px;
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 24px;
}

.promo-tile {
    position: relative;
    display: block;
    padding: 28px 26px 24px;
    border-radius: 18px;
    background: linear-gradient(180deg, rgba(255,255,255,0.06), rgba(255,255,255,0.015));
    border: 1px solid rgba(255,255,255,0.08);
    text-decoration: none;
    color: var(--light);
    overflow: hidden;
    cursor: pointer;
    isolation: isolate;
    transform-style: preserve-3d;
    will-change: transform;
    transition: transform .3s ease, background .3s ease, border-color .3s ease, box-shadow .3s ease;
}

/* Мягкое цветное свечение сверху — проявляется на hover */
.promo-tile::before {
    content: '';
    position: absolute;
    inset: 0;
    background: radial-gradient(120% 55% at 50% -10%,
        rgba(var(--brand-rgb, 195, 33, 120), 0.35) 0%,
        rgba(var(--brand-rgb, 195, 33, 120), 0.08) 45%,
        transparent 70%);
    opacity: 0;
    transition: opacity .4s ease;
    pointer-events: none;
    z-index: -1;
}

.promo-tile:hover {
    transform: translateY(-6px);
    background: linear-gradient(180deg,
        rgba(var(--brand-deep-rgb, 116, 21, 93), 0.55),
        rgba(20, 4, 29, 0.85));
    border-color: rgba(var(--brand-rgb, 195, 33, 120), 0.45);
    box-shadow: 0 20px 40px -20px rgba(var(--brand-rgb, 195, 33, 120), 0.4);
}

.promo-tile:hover::before {
    opacity: 1;
}

.promo-tile__badge {
    position: absolute;
    top: 14px;
    right: 14px;
    padding: 3px 10px;
    border-radius: 999px;
    font-size: 10px;
    font-weight: 700;
    letter-spacing: .1em;
    text-transform: uppercase;
    color: #fff;
    background: rgba(var(--brand-rgb, 195, 33, 120), 0.22);
    border: 1px solid rgba(var(--brand-rgb, 195, 33, 120), 0.55);
    pointer-events: none;
}

.promo-tile__icon {
    width: 44px;
    height: 44px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 12px;
    background: rgba(var(--brand-rgb, 195, 33, 120), 0.15);
    color: rgb(var(--brand-rgb, 195, 33, 120));
    margin-bottom: 18px;
    transition: background .3s ease, color .3s ease, transform .3s ease;
}

.promo-tile__icon svg {
    width: 26px;
    height: 26px;
}

.promo-tile:hover .promo-tile__icon {
    background: rgba(var(--brand-rgb, 195, 33, 120), 0.3);
    color: rgb(var(--brand-hi-rgb, 230, 46, 138));
    transform: scale(1.06);
}

.promo-tile h3 {
    font-family: 'PixelizerBold', 'Gill Sans', sans-serif;
    font-size: 1.35rem;
    line-height: 1.15;
    margin: 0 0 10px;
    color: var(--light);
    transition: color .3s ease;
}

.promo-tile:hover h3 {
    color: rgb(var(--brand-hi-rgb, 230, 46, 138));
}

.promo-tile p {
    font-size: .95rem;
    line-height: 1.55;
    color: rgba(248, 249, 250, 0.72);
    margin: 0 0 18px;
    max-width: none;
}

.promo-tile__cta {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    font-size: .85rem;
    font-weight: 700;
    letter-spacing: .04em;
    text-transform: uppercase;
    color: rgb(var(--brand-rgb, 195, 33, 120));
    transition: color .3s ease, gap .3s ease;
}

.promo-tile:hover .promo-tile__cta {
    color: rgb(var(--brand-hi-rgb, 230, 46, 138));
    gap: 10px;
}

/* ── Moonlight ── */
body.moonlight-theme .promo-tile {
    background: linear-gradient(180deg, rgba(255,255,255,0.08), rgba(255,255,255,0.02));
    border-color: rgba(var(--moon-ink-rgb, 184, 200, 255), 0.14);
}

body.moonlight-theme .promo-tile::before {
    background: radial-gradient(120% 55% at 50% -10%,
        rgba(var(--moon-accent-rgb, 62, 122, 217), 0.35) 0%,
        rgba(var(--moon-accent-rgb, 62, 122, 217), 0.08) 45%,
        transparent 70%);
}

body.moonlight-theme .promo-tile:hover {
    background: linear-gradient(180deg,
        rgba(var(--moon-raised-rgb, 24, 34, 56), 0.75),
        rgba(10, 15, 28, 0.9));
    border-color: rgba(var(--moon-accent-rgb, 62, 122, 217), 0.45);
    box-shadow: 0 20px 40px -20px rgba(var(--moon-accent-rgb, 62, 122, 217), 0.4);
}

body.moonlight-theme .promo-tile__badge {
    background: rgba(var(--moon-accent-rgb, 62, 122, 217), 0.22);
    border-color: rgba(var(--moon-accent-rgb, 62, 122, 217), 0.55);
}

body.moonlight-theme .promo-tile__icon {
    background: rgba(var(--moon-accent-rgb, 62, 122, 217), 0.15);
    color: rgb(var(--moon-accent-rgb, 62, 122, 217));
}

body.moonlight-theme .promo-tile:hover .promo-tile__icon {
    background: rgba(var(--moon-accent-rgb, 62, 122, 217), 0.3);
    color: rgb(var(--moon-hi-rgb, 86, 144, 240));
}

body.moonlight-theme .promo-tile:hover h3 {
    color: rgb(var(--moon-hi-rgb, 86, 144, 240));
}

body.moonlight-theme .promo-tile__cta {
    color: rgb(var(--moon-accent-rgb, 62, 122, 217));
}

body.moonlight-theme .promo-tile:hover .promo-tile__cta {
    color: rgb(var(--moon-hi-rgb, 86, 144, 240));
}

/* ── Адаптив ── */
@media (max-width: 900px) {
    .promo-strip {
        margin-top: -20px;
        padding-bottom: 40px;
    }
    .promo-row {
        grid-template-columns: 1fr;
        gap: 16px;
    }
    .promo-tile {
        padding: 22px 20px 20px;
    }
    .promo-tile h3 {
        font-size: 1.2rem;
    }
}
</style>

<div class="hellfire-bg" aria-hidden="true">
    <div class="hellfire-bg__inner" id="hellfireBgInner">
        <div class="hellfire-bg__halo"></div>
        <canvas id="hellfireBgCanvas" width="240" height="120"></canvas>
    </div>
</div>

<script>
    (function() {
        const W = 240,
            H = 120;
        const canvas = document.getElementById('hellfireBgCanvas');
        const inner = document.getElementById('hellfireBgInner');
        if (!canvas || !inner) return;
        const ctx = canvas.getContext('2d');
        ctx.imageSmoothingEnabled = false;

        // ---- Палитра огня: 64 ступени от прозрачного к белому ----
        const PAL = new Uint8Array(64 * 4);
        (function buildPalette() {
            for (let i = 0; i < 64; i++) {
                const t = i / 63;
                let r, g, b, a;
                if (t < 0.05) {
                    r = 0;
                    g = 0;
                    b = 0;
                    a = 0;
                } else if (t < 0.20) {
                    const k = (t - 0.05) / 0.15;
                    r = Math.round(70 * k);
                    g = Math.round(8 * k);
                    b = 0;
                    a = Math.round(255 * k);
                } else if (t < 0.40) {
                    const k = (t - 0.20) / 0.20;
                    r = Math.round(70 + 155 * k);
                    g = Math.round(8 + 32 * k);
                    b = 0;
                    a = 255;
                } else if (t < 0.62) {
                    const k = (t - 0.40) / 0.22;
                    r = 255;
                    g = Math.round(40 + 140 * k);
                    b = 0;
                    a = 255;
                } else if (t < 0.82) {
                    const k = (t - 0.62) / 0.20;
                    r = 255;
                    g = Math.round(180 + 60 * k);
                    b = Math.round(20 * k);
                    a = 255;
                } else {
                    const k = (t - 0.82) / 0.18;
                    r = 255;
                    g = Math.round(240 + 15 * k);
                    b = Math.round(20 + 235 * k);
                    a = 255;
                }
                PAL[i * 4] = r;
                PAL[i * 4 + 1] = g;
                PAL[i * 4 + 2] = b;
                PAL[i * 4 + 3] = a;
            }
        })();

        // ---- Профиль основания: три языка пламени ----
        // Каждый — гауссов бугор. Сумма даёт три «горячих точки» на нижней строке,
        // из которых вырастают отдельные языки. Значения подобраны так, чтобы
        // языки не слипались в один костёр и между ними были видны «проталины».
        const SPOTS = [{
                cx: W * 0.20,
                w: W * 0.14,
                amp: 1.00
            },
            {
                cx: W * 0.50,
                w: W * 0.17,
                amp: 1.15
            },
            {
                cx: W * 0.80,
                w: W * 0.14,
                amp: 0.95
            }
        ];

        function baseDensity(x) {
            let sum = 0;
            for (let i = 0; i < SPOTS.length; i++) {
                const s = SPOTS[i];
                const d = (x - s.cx) / s.w;
                sum += s.amp * Math.exp(-d * d);
            }
            return sum > 1 ? 1 : sum;
        }

        const fire = new Float32Array(W * H);
        const img = ctx.createImageData(W, H);
        const data = img.data;

        const embers = [];
        const sparks = [];

        // ---- Мышь: позиция в координатах канваса ----
        let mouseX = -9999;
        let mouseY = -9999;
        let mouseIn = false;

        function updateMouseFromEvent(clientX, clientY) {
            const r = canvas.getBoundingClientRect();
            if (!r.width || !r.height) return;
            const cx = (clientX - r.left) / r.width * W;
            const cy = (clientY - r.top) / r.height * H;
            // считаем «внутри», если курсор не слишком далеко от канваса —
            // так пламя начинает реагировать ещё до того, как мышь войдёт в него
            if (cx > -40 && cx < W + 40 && cy > -40 && cy < H + 40) {
                mouseX = cx;
                mouseY = cy;
                mouseIn = true;
            } else {
                mouseIn = false;
            }
        }

        window.addEventListener('mousemove', function(e) {
            updateMouseFromEvent(e.clientX, e.clientY);
        }, {
            passive: true
        });

        window.addEventListener('mouseleave', function() {
            mouseIn = false;
        });

        window.addEventListener('touchmove', function(e) {
            if (e.touches && e.touches[0]) {
                updateMouseFromEvent(e.touches[0].clientX, e.touches[0].clientY);
            }
        }, {
            passive: true
        });

        window.addEventListener('touchend', function() {
            mouseIn = false;
        });

        // ---- Частицы ----
        // Угольки: большинство — серый пепел разной степени выгорания.
        // Часть — «бродяги», которые долго кружат по нижней части экрана.
        function spawnEmber() {
            const spot = SPOTS[Math.floor(Math.random() * SPOTS.length)];
            const cx = spot.cx + (Math.random() - 0.5) * W * 0.08;
            const y = H - 1 - Math.random() * 10;

            // ~14% — «бродяги», летают долго и по сторонам
            const isWanderer = Math.random() < 0.14;

            if (isWanderer) {
                embers.push({
                    x: cx,
                    y: y,
                    vx: (Math.random() - 0.5) * 22,
                    vy: -8 - Math.random() * 18,
                    life: 4.5 + Math.random() * 3.5,
                    age: 0,
                    size: Math.random() < 0.35 ? 2 : 1,
                    phase: Math.random() * Math.PI * 2,
                    flick: 2 + Math.random() * 3.5,
                    wander: true,
                    shade: Math.random() // 0..1 — разброс яркости серого
                });
            } else {
                embers.push({
                    x: cx,
                    y: y,
                    vx: (Math.random() - 0.5) * 14,
                    vy: -22 - Math.random() * 42,
                    life: 1.6 + Math.random() * 2.6,
                    age: 0,
                    size: Math.random() < 0.22 ? 2 : 1,
                    phase: Math.random() * Math.PI * 2,
                    flick: 4 + Math.random() * 7,
                    wander: false,
                    shade: Math.random()
                });
            }
        }

        function spawnSpark() {
            const spot = SPOTS[Math.floor(Math.random() * SPOTS.length)];
            const cx = spot.cx + (Math.random() - 0.5) * W * 0.07;
            const y = H - 1 - Math.random() * 5;
            const ang = -Math.PI / 2 + (Math.random() - 0.5) * Math.PI * 1.15;
            const sp = 30 + Math.random() * 110;
            sparks.push({
                x: cx,
                y: y,
                vx: Math.cos(ang) * sp,
                vy: Math.sin(ang) * sp,
                life: 0.22 + Math.random() * 0.6,
                age: 0
            });
        }

        function updateParticles(dt) {
            for (let i = embers.length - 1; i >= 0; i--) {
                const e = embers[i];
                e.age += dt;
                e.phase += dt * e.flick;

                if (e.wander) {
                    // «бродяги»: почти не набирают высоту, качаются по сторонам,
                    // мягко отскакивают от краёв канваса вместо того, чтобы улетать
                    e.vy -= 3 * dt;
                    e.x += (e.vx + Math.sin(e.phase * 0.8) * 26) * dt;
                    e.y += e.vy * dt;

                    if (e.x < 3 && e.vx < 0) e.vx = -e.vx * 0.85;
                    if (e.x > W - 3 && e.vx > 0) e.vx = -e.vx * 0.85;
                    if (e.y < 3 && e.vy < 0) e.vy = -e.vy * 0.7;
                } else {
                    // обычный пепел: поднимается вверх, слегка колеблется
                    e.vy -= 7 * dt;
                    e.x += (e.vx + Math.sin(e.phase) * 8) * dt;
                    e.y += e.vy * dt;
                }

                if (e.age >= e.life || e.y < -3) embers.splice(i, 1);
            }
            for (let i = sparks.length - 1; i >= 0; i--) {
                const s = sparks[i];
                s.age += dt;
                s.vy += 80 * dt;
                s.vx *= 0.955;
                s.x += s.vx * dt;
                s.y += s.vy * dt;
                if (s.age >= s.life) sparks.splice(i, 1);
            }
        }


        function drawParticles() {
            for (const e of embers) {
                const t = 1 - e.age / e.life; // 1 = свежий, 0 = угасающий
                const flick = 0.62 + 0.38 * Math.sin(e.phase * 2.1);
                const a = Math.max(0, t * t * flick);

                // Серый тон: свежий уголь светлый, к концу — тёмный пепел.
                // shade даёт разброс ±15% яркости, чтобы не было одинаковых точек.
                let base = t > 0.7 ?
                    200 + 45 * ((t - 0.7) / 0.3) // 200 → 245, свежий светлый
                    :
                    55 + 145 * (t / 0.7); //  55 → 200, угасающий тёмный
                base *= 0.85 + 0.3 * e.shade;
                if (base > 255) base = 255;
                if (base < 25) base = 25;

                // Пока уголь ещё горячий (t>0.6) — лёгкая тёплая примесь,
                // к концу уходит в чистый холодный серый.
                const warm = Math.max(0, (t - 0.6) / 0.4);
                const r = Math.min(255, Math.round(base + warm * 75));
                const g = Math.min(255, Math.round(base + warm * 108));
                const b = Math.max(0, Math.round(base - warm * 1002));

                ctx.fillStyle = 'rgba(' + r + ',' + g + ',' + b + ',' + a.toFixed(3) + ')';
                ctx.fillRect(e.x | 0, e.y | 0, e.size, e.size);
            }

            // Искры — оставляем тёплыми: это именно огоньки, а не пепел
            for (const s of sparks) {
                const t = 1 - s.age / s.life;
                const a = t * t;
                const g = Math.round(190 + 65 * t);
                const b = Math.round(140 * t);
                ctx.fillStyle = 'rgba(255,' + g + ',' + b + ',' + a.toFixed(3) + ')';
                ctx.fillRect(s.x | 0, s.y | 0, 1, 1);
            }
        }

        // ---- Сам огонь ----
        function updateFire(t) {
            const breathe = 0.85 + 0.15 * Math.sin(t * 2.1) + 0.05 * Math.sin(t * 7.3);

            // Нижняя строка — три гауссовых источника + лёгкий шум.
            // Шум нужен, чтобы пламя «дышало» и не выглядело нарисованным.
            const bottom = (H - 1) * W;
            for (let x = 0; x < W; x++) {
                const d = baseDensity(x);
                fire[bottom + x] = d * (200 + 55 * Math.random()) * breathe;
            }

            // Реакция на мышь: считаем заранее, где курсор и активен ли он.
            // Сила влияния гасится квадратом расстояния — по краям огня мышь
            // не ощущается вообще.
            const mx = mouseIn ? mouseX : -9999;
            const my = mouseIn ? mouseY : -9999;
            const INFLUENCE_R = 42;
            const INFLUENCE_R2 = INFLUENCE_R * INFLUENCE_R;

            for (let y = 0; y < H - 1; y++) {
                const row = y * W;
                const below = (y + 1) * W;
                // покачивание: у каждого ряда своя фаза, поэтому язык не «единый
                // столб», а живой, слегка изгибающийся вверх
                const sway = Math.sin(t * 1.35 + y * 0.24) * 1.7;
                // боковое охлаждение — держит пламя узким, сужает кверху
                const lateralK = 0.018;

                for (let x = 0; x < W; x++) {
                    let localX = x + sway;

                    // отталкивание от курсора: каждая ячейка «убегает» от мыши по
                    // горизонтали. Знак подбираем так, чтобы пламя именно отклонялось
                    // в сторону от курсора, а не тянулось к нему.
                    if (mouseIn) {
                        const dmx = x - mx;
                        const dmy = y - my;
                        const dist2 = dmx * dmx + dmy * dmy * 0.55;
                        if (dist2 < INFLUENCE_R2) {
                            const k = 1 - dist2 / INFLUENCE_R2; // 1 в центре, 0 на краю
                            const strength = k * k * 5.5; // квадрат — резче в центре
                            // знак dmx: если мышь слева, dmx > 0, толкаем вправо (+)
                            localX -= Math.sign(dmx) * strength;
                        }
                    }

                    let sx = Math.round(localX);
                    if (sx < 0) sx = 0;
                    else if (sx > W - 1) sx = W - 1;

                    const vMid = fire[below + sx];
                    const vL = fire[below + (sx > 0 ? sx - 1 : 0)];
                    const vR = fire[below + (sx < W - 1 ? sx + 1 : W - 1)];

                    // классическое усреднение 3-в-1 + остывание
                    let v = (vMid * 3 + vL + vR) * 0.2;
                    v -= 2.6 + Math.random() * 7.4;

                    // боковое сужение
                    const dxn = (x - W / 2) / (W / 2);
                    v -= dxn * dxn * lateralK * 240;

                    fire[row + x] = v > 0 ? v : 0;
                }
            }
        }

        function renderFire() {
            const total = W * H;
            for (let i = 0; i < total; i++) {
                let v = fire[i];
                if (v < 0) v = 0;
                else if (v > 255) v = 255;
                const idx = (v | 0) >> 2;
                const p = idx * 4;
                const o = i * 4;
                data[o] = PAL[p];
                data[o + 1] = PAL[p + 1];
                data[o + 2] = PAL[p + 2];
                data[o + 3] = PAL[p + 3];
            }
            ctx.putImageData(img, 0, 0);
        }

        // ---- Параллакс по скроллу ----
        // Верх страницы: пламя спрятано почти целиком (92% вниз).
        // Низ страницы: пламя поднимается до 0% и раскрывается полностью.
        // progress считается по общему скроллу документа, поэтому высота
        // страницы на позицию не влияет.
        let targetShift = 92;
        let currentShift = 92;

        function computeShift() {
            const doc = document.documentElement;
            const maxScroll = Math.max(1, doc.scrollHeight - window.innerHeight);
            let p = window.scrollY / maxScroll;
            if (p < 0) p = 0;
            else if (p > 1) p = 1;
            // лёгкая кривая: сначала пламя поднимается медленнее, ближе к низу
            // страницы — быстрее, чтобы раскрыться заметно и «вовремя»
            const eased = p * p * 0.35 + p * 0.65;
            targetShift = 92 * (1 - eased);
        }

        window.addEventListener('scroll', computeShift, {
            passive: true
        });
        window.addEventListener('resize', computeShift, {
            passive: true
        });
        computeShift();

        // ---- Главный цикл ----
        let last = performance.now();
        let emberAcc = 0,
            sparkAcc = 0;
        const EMBER_RATE = 60;
        const SPARK_RATE = 15;

        function frame(now) {
            let dt = (now - last) / 1000;
            last = now;
            if (dt > 0.05) dt = 0.05;

            if (!document.body.classList.contains('madness-theme')) {
                requestAnimationFrame(frame);
                return;
            }

            // параллакс: сглаживаем рывки, чтобы даже при быстром скролле
            // огонь поднимался плавно, а не дёргался по кадрам
            currentShift += (targetShift - currentShift) * 0.14;
            inner.style.setProperty('--fire-shift', currentShift.toFixed(2) + '%');

            const t = now / 1000;

            updateFire(t);
            renderFire();

            emberAcc += dt * EMBER_RATE;
            while (emberAcc >= 1) {
                spawnEmber();
                emberAcc -= 1;
            }
            sparkAcc += dt * SPARK_RATE;
            while (sparkAcc >= 1) {
                spawnSpark();
                sparkAcc -= 1;
            }

            updateParticles(dt);
            drawParticles();

            requestAnimationFrame(frame);
        }

        last = performance.now();
        requestAnimationFrame(frame);
    })();
</script>
<!-- ===== /HELLFIRE BACKGROUND ===== -->

<body>


    <?php require_once('swad/static/elements/header.php'); ?>
    <?php require_once('swad/static/elements/promo_banner.php'); ?>

    <main>
        <section class="hero">
            <div class="hero-bg">

            </div>
            <div class="container">
                <div class="hero-content">
                    <h1 class="pixel-title">DUSTORE — свободная open-source платформа для игр и джемов</h1>
                    <p style="font-weight: 300; opacity: 0.8;">
                        Мы верим, что творчество не зависит от того, где вы находитесь и кто вы есть. Здесь можно создавать, делиться и находить единомышленников.
                    </p>
                </div>
            </div>
        </section>

        <?php
        require_once('swad/config.php');
        $db = new Database();
        $conn = $db->connect();
        $sql = "SELECT
            (SELECT COUNT(*) FROM studios) AS count_user_organization,
            (SELECT COUNT(*) FROM users) AS count_users,
            (SELECT COUNT(*) FROM games) AS count_games,
            (SELECT COUNT(*) FROM games where status = 'published') AS published_games";

        $result = $conn->query($sql);
        $row = $result->fetchAll();

        $count_user_organization = $row[0]['count_user_organization'];
        $count_users = $row[0]['count_users'];
        $count_games = $row[0]['count_games'];
        $published_games = $row[0]['published_games'];
        ?>

<!-- ===== PROMO TILES — три баннера новых сервисов ===== -->
<?php /* Баннеры временно скрыты. visibility:hidden, а не удаление: блок остаётся
         в потоке с тем же размером и отрицательным margin-top, поэтому всё, что
         под ним, стоит ровно там же. Вернуть — убрать класс promo-strip--off. */ ?>
<section class="promo-strip promo-strip--off" aria-hidden="true">
    <div class="promo-row">

        <a class="promo-tile" href="/live">
            <span class="promo-tile__badge">скоро</span>
            <div class="promo-tile__icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="12" cy="12" r="3"/>
                    <path d="M5.6 5.6a9 9 0 0 0 0 12.8M18.4 5.6a9 9 0 0 1 0 12.8"/>
                    <path d="M2.5 2.5a13.5 13.5 0 0 0 0 19M21.5 2.5a13.5 13.5 0 0 1 0 19"/>
                </svg>
            </div>
            <h3>Dustore.Live</h3>
            <p>Стримы разработчиков, презентации проектов и девлоги — в реальном времени.</p>
            <span class="promo-tile__cta">Узнать больше <span aria-hidden="true">→</span></span>
        </a>

        <a class="promo-tile" href="/crew">
            <span class="promo-tile__badge">скоро</span>
            <div class="promo-tile__icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="9" cy="8" r="3"/>
                    <circle cx="17" cy="10" r="2.4"/>
                    <path d="M3 20a6 6 0 0 1 12 0"/>
                    <path d="M14 20a5 5 0 0 1 7-4.58"/>
                </svg>
            </div>
            <h3>Dustore.Crew</h3>
            <p>Расширенный подбор команды: навыки, проекты, часовые пояса — всё в одном месте.</p>
            <span class="promo-tile__cta">Узнать больше <span aria-hidden="true">→</span></span>
        </a>

        <a class="promo-tile" href="/play">
            <span class="promo-tile__badge">скоро</span>
            <div class="promo-tile__icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M7 18h10a4 4 0 0 0 .5-7.97A6 6 0 0 0 6 10.5A3.5 3.5 0 0 0 7 18z"/>
                    <path d="M10 14l2 2 2-2M12 12v4"/>
                </svg>
            </div>
            <h3>Dustore.Play</h3>
            <p>Облачный запуск игр прямо в браузере — без установки и мощного железа.</p>
            <span class="promo-tile__cta">Узнать больше <span aria-hidden="true">→</span></span>
        </a>

    </div>
</section>
<!-- ===== /PROMO TILES ===== -->

        <section class="slider-section" style="padding: 0">
            <div class="slider-container">
                <div class="slider-track">
                    <div class="slider-slide" style="background-image: url('/swad/static/img/KNTR_X_DSTR2.jpg');">
                        <div class="slide-content">
                            <h2>Джем DUSTORE X К.О.Н.Т.У.Р</h2>
                            <p>Регистрация на джем с 20 июня до 5 июля, сроки джема - с 5 июля по 5 августа, оценивание и финал - с 15 августа по 15 сентября.</p>
                            <a href="https://t.me/+T5CajyXvgvpmMjRi" target="_blank" class="btn">Группа для участников джема</a>
                            <a href="https://dustore.ru/jams/vote" target="_blank" class="btn">Посмотреть игры</a>
                        </div>
                    </div>

                    <!-- <div class="slider-slide" style="background-image: url('https://images.unsplash.com/photo-1511512578047-dfb367046420?ixlib=rb-4.0.3&auto=format&fit=crop&w=1351&q=80');">
                        <div class="slide-overlay"></div>
                        <div class="slide-content">
                            <h2>С 1 августа проходит первое бета-тестирование платформы</h2>
                            <p>Загрузите свои проекты до 3 сентября и получите уникальные бейджи!</p>
                            <a href="https://github.com/AlexanderLivanov/dustore-docs/wiki/Программа-Предварительной-Оценки" target="_blank" class="btn">Подробнее</a>
                        </div>
                    </div>

                    <div class="slider-slide" style="background-image: url('https://images.unsplash.com/photo-1552820728-8b83bb6b773f?ixlib=rb-4.0.3&auto=format&fit=crop&w=1350&q=80');">
                        <div class="slide-overlay"></div>
                        <div class="slide-content">
                            <h2>Dustore Premium подписка</h2>
                            <p>Доступ ко всем играм по меньшей цене</p>
                            <a href="/finance" class="btn">Исследовать цены</a>
                        </div>
                    </div>

                    <div class="slider-slide" style="background-image: url('https://images.unsplash.com/photo-1542751110-97427bbecf20?ixlib=rb-4.0.3&auto=format&fit=crop&w=1350&q=80');">
                        <div class="slide-overlay"></div>
                        <div class="slide-content">
                            <h2>shaurMA - консоль для разработчиков</h2>
                            <p>Новые инструменты для управления играми и аналитики будут доступны всем разработчикам.</p>
                            <a href="https://dev.dustore.ru/" class="btn">Начать разработку</a>
                        </div>
                    </div>
                </div> -->

                    <div class="slider-arrows">
                        <!-- <div class="slider-arrow prev">❮</div>
                    <div class="slider-arrow next">❯</div> -->
                    </div>

                    <div class="slider-nav">
                        <div class="slider-dot active"></div>
                        <!-- <div class="slider-dot"></div>
                    <div class="slider-dot"></div>
                    <div class="slider-dot"></div> -->
                    </div>
                </div>
        </section>

        <!-- Статистика -->
        <section class="stats">
            <div class="container">
                <h2>DUSTORE в цифрах</h2>
                <div class="stats-container">
                    <div class="stat-item">
                        <div class="stat-number"><?= $count_user_organization ?></div>
                        <div class="stat-label">Зарегистрированых студий</div>
                    </div>
                    <div class="stat-item">
                        <div class="stat-number"><?= $count_games ?></div>
                        <div class="stat-label">Всего игр</div>
                    </div>
                    <div class="stat-item">
                        <div class="stat-number"><?= $published_games ?></div>
                        <div class="stat-label">Опубликованных игр</div>
                    </div>
                    <div class="stat-item">
                        <div class="stat-number"><?= $count_users ?></div>
                        <div class="stat-label">Регистраций игроков</div>
                    </div>
                </div>
                <div class="hero-buttons">
                    <a href="/stat" class="btn">Подробная статистика</a>
                </div>
            </div>
        </section>


        <<!-- Что это? -->
            <section class="stats">
                <div class="container">
                    <h2>Что входит в экосистему Dustore?</h2>
                    <div class="platform-grid">
                        <!-- ===== РАБОТАЮЩИЕ СЕРВИСЫ (кликабельны) ===== -->

                        <!-- 1. Платформа DUSTORE.ru — ссылка на главную -->
                        <div class="platform-card" onclick="location.href='/'">
                            <div class="platform-icon">
                                <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z" />
                                    <polyline points="9 22 9 12 15 12 15 22" />
                                </svg>
                            </div>
                            <h3>Платформа DUSTORE.ru</h3>
                            <p>Главный узел в экосистеме. Это центр, где связываются все части Платформы. Преимущественно здесь находится каталог игр.</p>
                        </div>

                        <!-- 2. Dustore.L4T — ссылка на /l4t -->
                        <div class="platform-card" onclick="location.href='/l4t'">
                            <div class="platform-icon">
                                <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                                    <circle cx="12" cy="8" r="3" />
                                    <circle cx="6" cy="18" r="3" />
                                    <circle cx="18" cy="18" r="3" />
                                    <line x1="8.21" y1="13.89" x2="10" y2="17" />
                                    <line x1="15.79" y1="13.89" x2="14" y2="17" />
                                </svg>
                            </div>
                            <h3>Dustore.L4T</h3>
                            <p>Looking For a Team — наше решение для поиска команд на джемы, партнёров в проекты и исполнителей для решения своих задач.</p>
                        </div>

                        <!-- 3. Dustore.Devs — ссылка на /devs -->
                        <div class="platform-card" onclick="location.href='/devs'">
                            <div class="platform-icon">
                                <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                                    <polyline points="16 18 22 12 16 6" />
                                    <polyline points="8 6 2 12 8 18" />
                                </svg>
                            </div>
                            <h3>Dustore.Devs</h3>
                            <p>Портал для разработчиков из студий. Публикация проектов, аналитика, монетизация.</p>
                        </div>

                        <!-- 4. Джемы — ссылка на /jams -->
                        <div class="platform-card" onclick="location.href='/jams'">
                            <div class="platform-icon">
                                <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                                    <rect x="2" y="6" width="20" height="12" rx="2" />
                                    <path d="M6 12h4" />
                                    <path d="M15 12h3" />
                                    <path d="M6 9h2" />
                                    <path d="M17 9h1" />
                                </svg>
                            </div>
                            <h3>Джемы</h3>
                            <p>Тут можно проводить джемы.</p>
                        </div>

                        <!-- 5. DustAsset — ссылка на /assetstore -->
                        <div class="platform-card" onclick="location.href='/assetstore'">
                            <div class="platform-icon">
                                <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M12 2v20" />
                                    <path d="M2 12h20" />
                                    <circle cx="12" cy="12" r="9" />
                                </svg>
                            </div>
                            <h3>DustAsset</h3>
                            <p>Собственный ассетстор для разработчиков. Думаем, тут скоро каждый найдет что ищет.</p>
                        </div>

                        <!-- ===== СЕРВИСЫ В РАЗРАБОТКЕ (неактивны, с меткой) ===== -->

                        <!-- 6. HidL — в разработке -->
                        <div class="platform-card in-development">
                            <div class="platform-icon">
                                <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M12 2L2 7l10 5 10-5-10-5z" />
                                    <path d="M2 17l10 5 10-5" />
                                    <path d="M2 12l10 5 10-5" />
                                </svg>
                            </div>
                            <h3>HidL</h3>
                            <p>(в разработке) Собственный лаунчер, который вы даже не увидите. Можно будет связать со Steam, чтобы игры добавлялись в библиотеку Steam.</p>
                        </div>

                        <!-- 7. FinV2 — в разработке -->
                        <div class="platform-card in-development">
                            <div class="platform-icon">
                                <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                                    <circle cx="12" cy="12" r="9" />
                                    <path d="M12 7v10" />
                                    <path d="M9 10h3.5a1.5 1.5 0 0 1 0 3H10" />
                                </svg>
                            </div>
                            <h3>FinV2</h3>
                            <p>Площадка для приёма платежей. Через неё разработчики монетизируют свои проекты, можно продавать свои ассеты, а также оплатить услуги исполнителя на L4T.</p>
                        </div>

                        <!-- 8. GDDB — в разработке -->
                        <div class="platform-card in-development">
                            <div class="platform-icon">
                                <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20" />
                                    <path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z" />
                                </svg>
                            </div>
                            <h3>GDDB</h3>
                            <p>(в разработке) Gamedev Database — единая база данных со всеми ресурсами по геймдеву. Каждый может добавить свою статью или ссылку.</p>
                        </div>

                        <!-- 9. Dustore.Media — в разработке -->
                        <div class="platform-card in-development">
                            <div class="platform-icon">
                                <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                                    <rect x="2" y="4" width="20" height="16" rx="2" />
                                    <path d="M8 12h8" />
                                    <path d="M8 8h4" />
                                    <path d="M8 16h6" />
                                </svg>
                            </div>
                            <h3>Dustore.Media</h3>
                            <p>(в разработке) Свой информационный ресурс, который управляется пользователями. Здесь можно выложить анонс своей игры или рассказать о новостях в мире геймдева.</p>
                        </div>

                        <!-- 10. Dustore.GIB — в разработке -->
                        <div class="platform-card in-development">
                            <div class="platform-icon">
                                <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                                    <circle cx="12" cy="12" r="9" />
                                    <line x1="2" y1="12" x2="22" y2="12" />
                                    <path d="M12 3a15 15 0 0 0 0 18 15 15 0 0 0 0-18z" />
                                </svg>
                            </div>
                            <h3>Dustore.GIB</h3>
                            <p>(в разработке) Games In Browser — помогаем портировать игры в браузере, чтобы игрокам не приходилось их скачивать. Что-то общее между WebGL и Instant Play.</p>
                        </div>

                        <!-- 11. "Битый Пиксель" — в разработке -->
                        <div class="platform-card in-development">
                            <div class="platform-icon">
                                <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z" />
                                    <path d="M9 9l6 6" />
                                    <path d="M15 9l-6 6" />
                                </svg>
                            </div>
                            <h3>"Битый Пиксель"</h3>
                            <p>(В разработке) Наш сервис для отправки отчётов об уязвимостях и багрепортов.</p>
                        </div>

                        <!-- 12. Dustore.Mobile — в разработке -->
                        <div class="platform-card in-development">
                            <div class="platform-icon">
                                <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                                    <rect x="5" y="2" width="14" height="20" rx="2" ry="2" />
                                    <line x1="12" y1="18" x2="12.01" y2="18" />
                                </svg>
                            </div>
                            <h3>Dustore.Mobile</h3>
                            <p>Здесь можно выложить игру или приложение (в т.ч. платное) для мобильных устройств.</p>
                        </div>
                    </div>
                </div>
            </section>

            <!-- О платформе -->
            <section class="platform">
                <div class="container">
                    <h2>Перспективы Dustore:</h2>
                    <h3>Для игроков ⬇</h3>
                    <div class="platform-grid">
                        <div class="platform-card">
                            <div class="platform-icon">💌</div>
                            <h3>Система подписок</h3>
                            <p>Чтобы играть в игры было выгодно&nbsp;- вы можете приобрести подписку. Подписка состоит из платных игр, выбранных нашей редакцией, а также из игр, за которые проголосовали большинство игроков</p>
                        </div>
                        <div class="platform-card">
                            <div class="platform-icon">🎮</div>
                            <h3>Эксклюзивные игры</h3>
                            <p>Доступ к уникальным проектам инди-разработчиков, которые вы не найдёте в других магазинах. Открывайте новые игровые миры первыми!</p>
                        </div>
                        <div class="platform-card">
                            <div class="platform-icon">💰</div>
                            <h3>Лучшие цены</h3>
                            <p>Платформа берёт комиссию 0% за покупку игр. При этом вы получаете специальные предложения и скидки!</p>
                        </div>
                        <div class="platform-card">
                            <div class="platform-icon">⏳</div>
                            <h3>Ранний доступ</h3>
                            <p>Станьте бета-тестером и играйте в новые проекты до официального релиза. Влияйте на развитие игр и получайте награды.</p>
                        </div>
                        <div class="platform-card">
                            <div class="platform-icon">👥</div>
                            <h3>Прямая связь с разработчиками</h3>
                            <p>Общайтесь напрямую с создателями игр, предлагайте идеи и участвуйте в формировании контента. Ваше мнение действительно важно!</p>
                        </div>
                        <div class="platform-card">
                            <div class="platform-icon">🏆</div>
                            <h3>Система достижений</h3>
                            <p>Зарабатывайте уникальные значки и награды, повышайте свой статус в сообществе и получайте специальные привилегии за активность.</p>
                        </div>
                    </div>
                    <br>
                    <br>
                    <br>
                    <br>
                    <h3>Для разработчиков ⬇</h3>
                    <div class="platform-grid">
                        <div class="platform-card">
                            <div class="platform-icon">💸</div>
                            <h3>Выгодные условия монетизации</h3>
                            <p>Комиссия платформы 0%. Вы получаете всю прибыль от каждой продажи.</p>
                        </div>
                        <div class="platform-card">
                            <div class="platform-icon">🔁</div>
                            <h3>Прямой контакт с аудиторией</h3>
                            <p>Общайтесь напрямую с игроками, получайте фидбек и создавайте игры, которые по-настоящему любят.</p>
                        </div>
                        <div class="platform-card">
                            <div class="platform-icon">📢</div>
                            <h3>Продвижение игр</h3>
                            <p>Используйте наши инструменты продвижения, участвуйте в специальных акциях и получайте больше продаж.</p>
                        </div>
                        <div class="platform-card">
                            <div class="platform-icon">🛠️</div>
                            <h3>Панель управления</h3>
                            <p>Аналитика, продвижение, загрузка игр, управление сотрудниками в студии и многое другое в нашей системе мониторинга и управления shaurMA.</p>
                        </div>
                        <div class="platform-card">
                            <div class="platform-icon">🆓</div>
                            <h3>Регистрация - бесплатно</h3>
                            <p>Вы можете зарегистрировать свою игру совершенно бесплатно</p>
                        </div>
                        <div class="platform-card">
                            <div class="platform-icon">🌐</div>
                            <h3>Стираем границы</h3>
                            <p>В будущем планируется выход на мировой рынок. Ваши игры смогут увидеть миллионы людей по всему миру!</p>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Зачем делать? -->
            <section class="hero">
                <div class="container">
                    <h2>Зачем мы разрабатываем такую платформу?</h2>
                    <h3>Вот несколько причин, почему мы взялись за такой проект:</h3>
                    <div class="platform-grid">
                        <div class="platform-card">
                            <h3>Отсутствие монетизации</h3>
                            <p>Steam, Epic Games, Play Market, App Store, GOG - все эти платформы ушли из России, либо отключили монетизацию.
                                Мы хотим решить этот вопрос, так как сами являемся игровой студией.
                            </p>
                        </div>
                        <div class="platform-card">
                            <h3>Нет единого сообщества</h3>
                            <p>Да, есть куча каналов и пабликов в соцсетях, но мы хотим чего-то большего. Мы хотим сделать классное место, где захочется быть каждому.
                            </p>
                        </div>
                        <div class="platform-card">
                            <h3>Высокие комиссии</h3>
                            <p>Как для разработчиков, так и для игроков. Мы стремимся снизить нашу комиссию до нуля, причем предоставить больше возможностей. <u>Наше кредо: "сделай это доступным для всех, тогда это все будут покупать"</u>.
                            </p>
                        </div>
                        <div class="platform-card">
                            <h3>Желание создать "своё"</h3>
                            <p>Уже есть VK Play, но мы нацелены в первую очередь на инди-разработчиков и небольшие студии, так как им нужна наибольшая помощь.
                                Мы не пытаемся конкурировать с VK, так как у них попросту другая философия.
                            </p>
                        </div>
                        <div class="platform-card">
                            <h3>Это просто необходимо</h3>
                            <p>Лишний ресурс, где можно выложить свою игру не помешал бы, правда?
                            </p>
                        </div>
                        <div class="platform-card">
                            <h3>Демократия, прозрачность, гласность.</h3>
                            <p>Мы создаём сообщество, где каждый сможет проявить себя. А ещё, мы не ставим деньги выше честности.
                            </p>
                        </div>
                    </div>
                    <br>
                    <br>
                    <!-- <h3>А вот, какие фичи мы планируем внедрить:</h3>
                <div class="platform-grid">
                    <div class="platform-card" onclick="window.location.replace('https:/\/github.com/AlexanderLivanov/dustore-docs');" style="cursor: pointer;">
                        <h3>Полный список</h3>
                        <p>С полным списком фич вы можете ознакомиться на специальной странице...
                        </p>
                    </div>

                </div> -->
                </div>
            </section>

            <!-- Как это работает -->
            <section class="how-it-works">
                <div class="container">
                    <h2>Как присоединиться? Просто, как 2x2</h2>
                    <h3>Если вы игрок ⬇</h3>
                    <div class="steps">
                        <div class="step">
                            <div class="step-number">1</div>
                            <h3>Регистрация</h3>
                            <p>Создайте бесплатный аккаунт игрока за секунду, авторизовавшись на Платформе...</p>
                        </div>
                        <div class="step">
                            <div class="step-number">2</div>
                            <h3>Изучение</h3>
                            <p>...Затем загляните на страницу игр и исследуйте каталог...</p>
                        </div>
                        <div class="step">
                            <div class="step-number">3</div>
                            <h3>Взаимодействие</h3>
                            <p>...Где вы можете выбрать и купить/скачать игру...</p>
                        </div>
                        <div class="step">
                            <div class="step-number">4</div>
                            <h3>Развитие</h3>
                            <p>...Чтобы потом оставить отзыв, получить опыт и награды!</p>
                        </div>
                    </div>
                    <br>
                    <br>
                    <br>
                    <br>
                    <h3>Если вы разработчик ⬇</h3>
                    <div class="steps">
                        <div class="step">
                            <div class="step-number">1</div>
                            <h3>Регистрация</h3>
                            <p>Создайте бесплатный аккаунт разработчика и зарегистрируйте свою студию в консоли...</p>
                        </div>
                        <div class="step">
                            <div class="step-number">2</div>
                            <h3>Создание</h3>
                            <p>...Где вы можете создать проект игры, загрузить файлы...</p>
                        </div>
                        <div class="step">
                            <div class="step-number">3</div>
                            <h3>Управление</h3>
                            <p>...При этом вы можете распределять задачи между своими сотрудниками...</p>
                        </div>
                        <div class="step">
                            <div class="step-number">4</div>
                            <h3>Публикация</h3>
                            <p>...Чтобы потом опубликовать игру, которую увидят все!</p>
                        </div>
                    </div>
                </div>
            </section>
            <section class="cta">
                <div class="container">
                    <h2>Готовы начать своё игровое приключение?</h2>
                    <p>Присоединяйтесь к DUSTORE сегодня и помогите нам совершить революцию в игровой индустрии!</p>
                    <a href="/login" class="btn">Я ГОТОВ!</a>
                </div>
            </section>
    </main>

    <?php require_once('swad/static/elements/footer.php'); ?>

    <script>
        // Анимация для слайдера
        document.addEventListener('DOMContentLoaded', function() {
            const sliderTrack = document.querySelector('.slider-track');
            const slides = document.querySelectorAll('.slider-slide');
            const dots = document.querySelectorAll('.slider-dot');
            const prevBtn = document.querySelector('.slider-arrow.prev');
            const nextBtn = document.querySelector('.slider-arrow.next');

            let currentIndex = 0;
            let slideCount = slides.length;
            let autoSlideInterval;

            function goToSlide(index) {
                if (index < 0) index = slideCount - 1;
                if (index >= slideCount) index = 0;
                sliderTrack.style.transform = `translateX(-${index * 100}%)`;
                currentIndex = index;
                dots.forEach((dot, i) => {
                    dot.classList.toggle('active', i === index);
                });
            }

            dots.forEach((dot, index) => {
                dot.addEventListener('click', () => {
                    goToSlide(index);
                    resetAutoSlide();
                });
            });

            prevBtn.addEventListener('click', () => {
                goToSlide(currentIndex - 1);
                resetAutoSlide();
            });

            nextBtn.addEventListener('click', () => {
                goToSlide(currentIndex + 1);
                resetAutoSlide();
            });

            function startAutoSlide() {
                autoSlideInterval = setInterval(() => {
                    goToSlide(currentIndex + 1);
                }, 5000);
            }

            function resetAutoSlide() {
                clearInterval(autoSlideInterval);
                startAutoSlide();
            }

            startAutoSlide();

            sliderTrack.addEventListener('mouseenter', () => {
                clearInterval(autoSlideInterval);
            });

            sliderTrack.addEventListener('mouseleave', () => {
                startAutoSlide();
            });
        });

        // Анимация для карточек платформы
        document.addEventListener('DOMContentLoaded', function() {
            const observer = new IntersectionObserver((entries) => {
                entries.forEach(entry => {
                    if (entry.isIntersecting) {
                        entry.target.classList.add('animate');
                    }
                });
            }, {
                threshold: 0.1
            });

            document.querySelectorAll('.platform-card').forEach(card => {
                observer.observe(card);
            });

            document.querySelectorAll('.step').forEach(step => {
                observer.observe(step);
            });
        });
    </script>
    <script>
        if ('serviceWorker' in navigator) {
            navigator.serviceWorker.register('/sw.js')
                .then(reg => {
                    reg.onupdatefound = () => {
                        const installingWorker = reg.installing;
                        installingWorker.onstatechange = () => {
                            if (installingWorker.state === 'installed' && navigator.serviceWorker.controller) {
                                console.log('New service worker version available.');
                            }
                        };
                    };
                })
                .catch(err => console.log('service worker not registered', err));
        }

        (function() {
            const hero = document.querySelector('.hero');
            if (!hero) return;
            const MAX_OFFSET = 300;

            function updateHeroBgOffset() {
                const scrollY = window.scrollY;
                let offset = Math.min(scrollY * 0.5, MAX_OFFSET);
                hero.style.setProperty('--hero-bg-offset', offset + 'px');
            }
            updateHeroBgOffset();
            let ticking = false;
            window.addEventListener('scroll', () => {
                if (!ticking) {
                    window.requestAnimationFrame(() => {
                        updateHeroBgOffset();
                        ticking = false;
                    });
                    ticking = true;
                }
            });
        })();
    </script>


    <script>
        (function() {
            let targetX = 0,
                targetY = 0;
            let currentX = 0,
                currentY = 0;
            let animationFrame = null;
            let isMoonlight = document.body.classList.contains('moonlight-theme');

            const MAX_OFFSET_X = 4;
            const MAX_OFFSET_Y = 3;

            function updateBackgroundPosition() {
                if (!isMoonlight) return;
                currentX += (targetX - currentX) * 0.1;
                currentY += (targetY - currentY) * 0.1;
                const posX = 50 + currentX;
                const posY = 35 + currentY;
                document.body.style.backgroundPosition = `${posX}% ${posY}%`;
                animationFrame = requestAnimationFrame(updateBackgroundPosition);
            }

            function onMouseMove(e) {
                if (!isMoonlight) return;
                const wx = window.innerWidth;
                const wy = window.innerHeight;
                const nx = (e.clientX / wx - 0.5) * 2;
                const ny = (e.clientY / wy - 0.5) * 2;
                targetX = nx * MAX_OFFSET_X;
                targetY = ny * MAX_OFFSET_Y;
            }

            const observer = new MutationObserver(() => {
                isMoonlight = document.body.classList.contains('moonlight-theme');
                if (!isMoonlight) {
                    document.body.style.backgroundPosition = '';
                    targetX = targetY = 0;
                    currentX = currentY = 0;
                }
            });
            observer.observe(document.body, {
                attributes: true
            });

            window.addEventListener('mousemove', onMouseMove);
            updateBackgroundPosition();
        })();
    </script>

    <script>
        /* ─────────────────────────────────────────────────────────────────────────────
   Наклон за курсором — общий модуль.

   Раньше этот блок ловил только `.btn`. Теперь он параметризован и покрывает
   ещё баннер голосования, кнопку внутри него и карточки сервисов, чтобы вся
   страница реагировала на мышь одинаково.

   Регистрация отложена до DOMContentLoaded: #vote-banner объявлен в разметке
   ниже этого скрипта, при немедленном запуске querySelectorAll его бы не нашёл.
   ───────────────────────────────────────────────────────────────────────────── */
        (function() {
            // Только мышь. На тач-устройствах mousemove либо не приходит вовсе, либо
            // синтезируется при тапе — но без парного mouseleave, и элемент залипает
            // в наклоне навсегда.
            if (!window.matchMedia('(hover: hover) and (pointer: fine)').matches) return;

            /* Кнопки (.btn, .vote-btn) и карточки платформы наклоняет Float3D — общие
               настройки в swad/css/float3d.css. Здесь остался только перетаскиваемый
               баннер голосования: его наклон гасится на время драга (см. ниже). */
            if (window.Float3D) {
                Float3D.register('.platform-card:not(.in-development)', { float: 'h3', card: true });
                Float3D.register('.promo-tile', { float: 'h3', card: true });
            }

            var GROUPS = [
                /* селектор                                  угол  подъём  масштаб  перспектива */
                {
                    sel: '#vote-banner',
                    a: 6,
                    lift: 0,
                    s: 1.00,
                    p: 900
                }
            ];

            // Баннер голосования можно таскать мышью, и драг считает позицию через
            // getBoundingClientRect(). Этот метод возвращает габариты УЖЕ
            // трансформированного элемента, поэтому с активным наклоном баннер прыгал бы
            // в момент захвата и неправильно прилипал к краю. Гасим наклон на время драга.
            var dragSuspended = false;

            function tilt(el, cfg, e) {
                // offsetWidth/offsetHeight — размеры ДО трансформации, они не «плывут»
                // от собственного scale. Исходный код нормировал по getBoundingClientRect(),
                // из-за чего наклон считался от уже увеличенного бокса и слегка
                // подрагивал. Центр берём из rect: transform-origin по умолчанию 50% 50%,
                // значит он смещается только на translateY, который мы и вычитаем.
                var hw = el.offsetWidth / 2;
                var hh = el.offsetHeight / 2;
                if (!hw || !hh) return;

                var r = el.getBoundingClientRect();
                var lift = el.style.transform ? cfg.lift : 0;
                var cx = r.left + r.width / 2;
                var cy = r.top + r.height / 2 - lift;

                var nx = Math.max(-1, Math.min(1, (e.clientX - cx) / hw));
                var ny = Math.max(-1, Math.min(1, (e.clientY - cy) / hh));

                el.style.transform =
                    'perspective(' + cfg.p + 'px) ' +
                    'rotateX(' + (-cfg.a * ny).toFixed(2) + 'deg) ' +
                    'rotateY(' + (cfg.a * nx).toFixed(2) + 'deg) ' +
                    'translateY(' + cfg.lift + 'px) ' +
                    'scale(' + cfg.s + ')';
            }

            function bind(el, cfg) {
                if (el.dataset.tiltBound) return; // защита от двойной привязки
                el.dataset.tiltBound = '1';

                var isBanner = el.id === 'vote-banner';

                el.addEventListener('mouseenter', function() {
                    if (isBanner && dragSuspended) return;
                    el.classList.add('is-tilting');
                });

                el.addEventListener('mousemove', function(e) {
                    if (isBanner && dragSuspended) return;
                    tilt(el, cfg, e);
                });

                el.addEventListener('mouseleave', function() {
                    // Сначала снимаем is-tilting — возвращается «долгий» transition из CSS,
                    // и только потом сбрасываем transform. Поэтому карточки уезжают назад
                    // плавно (как и раньше, transform 0.3s ease), а кнопки — мгновенно.
                    el.classList.remove('is-tilting');
                    el.style.transform = '';
                });
            }

            function init() {
                GROUPS.forEach(function(cfg) {
                    document.querySelectorAll(cfg.sel).forEach(function(el) {
                        bind(el, cfg);
                    });
                });

                var banner = document.getElementById('vote-banner');
                if (!banner) return;

                // capture-фаза на document: слушатель на предке в capture гарантированно
                // отрабатывает раньше слушателей самого баннера, независимо от порядка
                // регистрации. Успеваем сбросить transform до того, как драг прочитает rect.
                document.addEventListener('mousedown', function(e) {
                    if (!e.target.closest || !e.target.closest('#vote-banner')) return;
                    dragSuspended = true;
                    banner.classList.remove('is-tilting');
                    banner.style.transform = '';
                }, true);

                document.addEventListener('mouseup', function() {
                    dragSuspended = false;
                });
                document.addEventListener('touchstart', function(e) {
                    if (e.target.closest && e.target.closest('#vote-banner')) dragSuspended = true;
                }, {
                    passive: true,
                    capture: true
                });
                document.addEventListener('touchend', function() {
                    dragSuspended = false;
                });
            }

            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', init);
            } else {
                init();
            }
        })();
    </script>

    <?php
    // Окошко джема: до момента итогов — «Ждём итогов» + отсчёт, после — победители определены.
    // Момент итогов берётся из jam_awards.php (джем №12), тот же, что на странице голосования.
    require_once __DIR__ . '/swad/controllers/jams/jam_awards.php';
    $vbCfg  = jam_awards_for(null, 12);
    $vbLeft = $vbCfg ? max(0, $vbCfg['reveal_ts'] - time()) : 0;
    $vbOut  = $vbCfg !== null && $vbLeft === 0;
    ?>
    <div id="vote-banner" data-collapsed="false" data-left="<?= (int)$vbLeft ?>" data-out="<?= $vbOut ? '1' : '0' ?>">
        <button id="vote-toggle-btn" class="vote-toggle" aria-label="Свернуть">✕</button>
        <div class="vote-label" data-vb="head"><?= $vbOut ? 'Победители джема определены!' : 'Ждём итогов' ?></div>
        <div class="vote-title pixel-title" data-vb="head"><?= $vbOut ? 'Победители определены!' : 'Ждём итогов' ?></div>
        <img src="/swad/static/img/KNTR_X_DSTRmini.jpg" alt="Джем" class="vote-image" loading="lazy">
        <div class="vote-sub" id="vote-sub" data-vb="sub"><?= $vbOut ? 'Ознакомьтесь с результатами' : '<span id="vote-count">…</span>' ?></div>
        <a href="/jams/vote?id=12" class="vote-btn pixel-title" data-vb="btn"><?= $vbOut ? 'Посмотреть' : 'Посмотреть оценки' ?></a>
    </div>

    <script>
        // Отсчёт до итогов; в ноль — окошко переключается на «победители определены» без перезагрузки.
        (function() {
            var b = document.getElementById('vote-banner');
            if (!b || b.dataset.out === '1') return;
            var end = Date.now() + (+b.dataset.left || 0) * 1000;
            var cnt = document.getElementById('vote-count');
            function p(n) { return n < 10 ? '0' + n : '' + n; }
            function tick() {
                var t = Math.max(0, Math.round((end - Date.now()) / 1000));
                if (t === 0) {
                    b.dataset.out = '1';
                    b.querySelectorAll('[data-vb=head]').forEach(function(e) {
                        e.textContent = e.classList.contains('vote-title') ? 'Победители определены!' : 'Победители джема определены!';
                    });
                    b.querySelector('[data-vb=sub]').textContent = 'Ознакомьтесь с результатами';
                    b.querySelector('[data-vb=btn]').textContent = 'Посмотреть';
                    return;
                }
                var d = Math.floor(t / 86400), h = Math.floor(t % 86400 / 3600), m = Math.floor(t % 3600 / 60), s = t % 60;
                cnt.textContent = (d ? d + 'д ' : '') + p(h) + ':' + p(m) + ':' + p(s);
                setTimeout(tick, 1000);
            }
            tick();
        })();
    </script>

    <script>
        (function() {
            const banner = document.getElementById('vote-banner');
            const toggleBtn = document.getElementById('vote-toggle-btn');
            if (!banner) return;

            const STORAGE_KEY = 'dustore_vote_banner_collapsed';

            const isCollapsed = localStorage.getItem(STORAGE_KEY) === 'true';
            if (isCollapsed) {
                banner.classList.add('collapsed');
                banner.dataset.collapsed = 'true';
            }

            toggleBtn.addEventListener('click', function(e) {
                e.stopPropagation();
                collapseBanner();
            });

            banner.addEventListener('click', function() {
                if (banner.dataset.collapsed === 'true') {
                    expandBanner();
                }
            });

            function collapseBanner() {
                banner.classList.add('collapsed');
                banner.dataset.collapsed = 'true';
                localStorage.setItem(STORAGE_KEY, 'true');
            }

            function expandBanner() {
                banner.classList.remove('collapsed');
                banner.dataset.collapsed = 'false';
                localStorage.setItem(STORAGE_KEY, 'false');
            }
        })();
    </script>

    <script>
        (function() {
            const banner = document.getElementById('vote-banner');
            if (!banner) return;

            let isDragging = false;
            let startX = 0,
                startY = 0;
            let startLeft = 0,
                startTop = 0;
            let currentLeft = 0,
                currentTop = 0;
            let hasSavedPosition = false;

            const STORAGE_KEY = 'dustore_vote_banner_position';
            const EDGE_OFFSET = 20;
            const DRAG_THRESHOLD = 5;

            function getHeaderHeight() {
                const header = document.querySelector('.header');
                if (header) return header.offsetHeight + 10;
                return 80;
            }

            function loadPosition() {
                try {
                    const saved = localStorage.getItem(STORAGE_KEY);
                    if (saved) {
                        const pos = JSON.parse(saved);
                        if (pos.left !== undefined && pos.top !== undefined) {
                            currentLeft = pos.left;
                            currentTop = pos.top;
                            hasSavedPosition = true;
                            return true;
                        }
                    }
                } catch (e) {}
                return false;
            }

            function applyPosition(left, top, animate = true) {
                if (!animate) banner.style.transition = 'none';
                else banner.style.transition = 'left 0.4s cubic-bezier(0.34, 1.56, 0.64, 1), top 0.4s cubic-bezier(0.34, 1.56, 0.64, 1)';
                banner.style.left = left + 'px';
                banner.style.top = top + 'px';
                banner.style.right = 'auto';
                banner.style.bottom = 'auto';
                if (!animate) {
                    void banner.offsetWidth;
                    banner.style.transition = '';
                }
                currentLeft = left;
                currentTop = top;
            }

            function initPosition() {
                const headerHeight = getHeaderHeight();
                if (loadPosition()) {
                    if (currentTop < headerHeight + EDGE_OFFSET) {
                        currentTop = headerHeight + EDGE_OFFSET;
                        localStorage.setItem(STORAGE_KEY, JSON.stringify({
                            left: currentLeft,
                            top: currentTop
                        }));
                    }
                    applyPosition(currentLeft, currentTop, false);
                    return;
                }
                const rect = banner.getBoundingClientRect();
                const defaultLeft = window.innerWidth - rect.width - EDGE_OFFSET;
                const defaultTop = headerHeight + EDGE_OFFSET;
                currentLeft = defaultLeft;
                currentTop = defaultTop;
                applyPosition(defaultLeft, defaultTop, false);
                localStorage.setItem(STORAGE_KEY, JSON.stringify({
                    left: currentLeft,
                    top: currentTop
                }));
            }

            function snapToEdge() {
                const rect = banner.getBoundingClientRect();
                const winW = window.innerWidth;
                const winH = window.innerHeight;
                const bw = rect.width;
                const bh = rect.height;
                const headerHeight = getHeaderHeight();

                const cx = rect.left + bw / 2;
                const cy = rect.top + bh / 2;

                let targetLeft, targetTop;
                if (cx < winW / 2) targetLeft = EDGE_OFFSET;
                else targetLeft = winW - bw - EDGE_OFFSET;

                const topDist = cy - headerHeight;
                const bottomDist = winH - cy;
                if (topDist < bottomDist) targetTop = headerHeight + EDGE_OFFSET;
                else targetTop = winH - bh - EDGE_OFFSET;

                targetLeft = Math.max(EDGE_OFFSET, Math.min(targetLeft, winW - bw - EDGE_OFFSET));
                targetTop = Math.max(headerHeight + EDGE_OFFSET, Math.min(targetTop, winH - bh - EDGE_OFFSET));

                applyPosition(targetLeft, targetTop, true);
                localStorage.setItem(STORAGE_KEY, JSON.stringify({
                    left: targetLeft,
                    top: targetTop
                }));
            }

            function onPointerDown(e) {
                const target = e.target.closest('.vote-toggle, .vote-btn, a, button');
                if (target) return;
                e.preventDefault();

                const clientX = e.clientX || e.touches?.[0]?.clientX || 0;
                const clientY = e.clientY || e.touches?.[0]?.clientY || 0;
                const rect = banner.getBoundingClientRect();
                startX = clientX;
                startY = clientY;
                startLeft = rect.left;
                startTop = rect.top;

                let isDraggingNow = false;

                function onPointerMove(ev) {
                    const cx = ev.clientX || ev.touches?.[0]?.clientX || 0;
                    const cy = ev.clientY || ev.touches?.[0]?.clientY || 0;
                    const dx = cx - startX;
                    const dy = cy - startY;
                    if (!isDraggingNow && (Math.abs(dx) > DRAG_THRESHOLD || Math.abs(dy) > DRAG_THRESHOLD)) {
                        isDraggingNow = true;
                        banner.style.cursor = 'grabbing';
                    }
                    if (isDraggingNow) {
                        ev.preventDefault();
                        let newLeft = startLeft + dx;
                        let newTop = startTop + dy;
                        const headerHeight = getHeaderHeight();
                        const maxL = window.innerWidth - banner.offsetWidth - EDGE_OFFSET;
                        const maxT = window.innerHeight - banner.offsetHeight - EDGE_OFFSET;
                        newLeft = Math.max(EDGE_OFFSET, Math.min(newLeft, maxL));
                        newTop = Math.max(headerHeight + EDGE_OFFSET, Math.min(newTop, maxT));
                        applyPosition(newLeft, newTop, false);
                    }
                }

                function onPointerUp() {
                    document.removeEventListener('mousemove', onPointerMove);
                    document.removeEventListener('mouseup', onPointerUp);
                    document.removeEventListener('touchmove', onPointerMove);
                    document.removeEventListener('touchend', onPointerUp);
                    if (isDraggingNow) {
                        banner.style.cursor = '';
                        snapToEdge();
                    } else {
                        const isCollapsed = banner.dataset.collapsed === 'true';
                        if (isCollapsed) {
                            banner.classList.remove('collapsed');
                            banner.dataset.collapsed = 'false';
                            localStorage.setItem('dustore_vote_banner_collapsed', 'false');
                        }
                    }
                    isDraggingNow = false;
                }

                document.addEventListener('mousemove', onPointerMove);
                document.addEventListener('mouseup', onPointerUp);
                document.addEventListener('touchmove', onPointerMove, {
                    passive: false
                });
                document.addEventListener('touchend', onPointerUp);
            }

            function updateCursor() {
                const isCollapsed = banner.dataset.collapsed === 'true';
                banner.style.cursor = isCollapsed ? 'pointer' : 'grab';
            }

            const observer = new MutationObserver(() => {
                updateCursor();
            });
            observer.observe(banner, {
                attributes: true,
                attributeFilter: ['data-collapsed']
            });

            const collapsedState = localStorage.getItem('dustore_vote_banner_collapsed') === 'true';
            if (collapsedState) {
                banner.classList.add('collapsed');
                banner.dataset.collapsed = 'true';
            } else {
                banner.dataset.collapsed = 'false';
            }

            initPosition();
            updateCursor();

            banner.addEventListener('mousedown', onPointerDown);
            banner.addEventListener('touchstart', onPointerDown, {
                passive: false
            });

            let resizeTimer;
            window.addEventListener('resize', function() {
                clearTimeout(resizeTimer);
                resizeTimer = setTimeout(() => {
                    const rect = banner.getBoundingClientRect();
                    const winW = window.innerWidth;
                    const winH = window.innerHeight;
                    if (rect.left < 0 || rect.top < 0 || rect.right > winW || rect.bottom > winH) {
                        setTimeout(snapToEdge, 100);
                    }
                }, 300);
            });
        })();
    </script>

    <!-- Приветственное окошко Дасти (показывается один раз за сессию) -->
    <div id="dusty-greeting" class="dusty-greeting" style="display: none;">
        <button class="greeting-close" aria-label="Закрыть">✕</button>
        <div class="greeting-content">
            <img class="greeting-avatar" src="/swad/static/img/dastyframe1.png" alt="Дасти">
            <div class="greeting-text">
                <p>Привет! Я Дасти — твой проводник по Dustore.</p>
                <p class="greeting-hint">Нажми на лапку 🐾 в правом верхнем углу, если понадоблюсь.</p>
            </div>
        </div>
    </div>

    <div id="telegram-banner" class="telegram-banner" data-collapsed="false">
        <div class="tg-icon"><svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="icon icon-tabler icons-tabler-outline icon-tabler-brand-telegram">
                <path stroke="none" d="M0 0h24v24H0z" fill="none" />
                <path d="M15 10l-4 4l6 6l4 -16l-18 7l4 2l2 6l3 -4" />
            </svg></div>
        <div class="tg-content">
            <div class="tg-text">
                Наш <a href="https://t.me/dustore_official" target="_blank">Telegram</a>
            </div>
            <button class="tg-toggle" aria-label="Свернуть">✕</button>
        </div>
    </div>

    <script>
        /// Приветственное окошко Дасти на главной + сдвиг vote-banner
        (function() {
            if (window.location.pathname !== '/') return;

            const popup = document.getElementById('dusty-greeting');
            const voteBanner = document.getElementById('vote-banner');
            if (!popup || !voteBanner) {
                console.warn('Окошко или баннер не найдены');
                return;
            }

            const SESSION_KEY = 'dusty_greeting_shown';
            if (sessionStorage.getItem(SESSION_KEY) === 'true') {
                popup.style.display = 'none';
                return;
            }

            function getCurrentTop(el) {
                const styleTop = el.style.top;
                if (styleTop && styleTop !== 'auto' && styleTop !== '') {
                    return parseFloat(styleTop);
                }
                return el.getBoundingClientRect().top;
            }

            function isInTopRight(el) {
                const rect = el.getBoundingClientRect();
                const winW = window.innerWidth;
                const isRight = rect.left + rect.width / 2 > winW * 0.55;
                const isTop = rect.top + rect.height / 2 < window.innerHeight * 0.4;
                return isRight && isTop;
            }

            let originalTopVote = null;

            function shiftVoteDown() {
                if (!isInTopRight(voteBanner)) return;
                const currentTop = getCurrentTop(voteBanner);
                if (currentTop === null || isNaN(currentTop)) return;
                originalTopVote = currentTop;
                voteBanner.style.transition = 'top 0.4s cubic-bezier(0.34, 1.56, 0.64, 1)';
                voteBanner.style.top = (currentTop + 170) + 'px';
            }

            function shiftVoteUp() {
                if (originalTopVote === null) return;
                voteBanner.style.transition = 'top 0.4s cubic-bezier(0.34, 1.56, 0.64, 1)';
                voteBanner.style.top = originalTopVote + 'px';
                setTimeout(() => {
                    voteBanner.style.transition = '';
                }, 450);
                originalTopVote = null;
            }

            function showPopup() {
                popup.style.display = 'block';
                void popup.offsetWidth;
                popup.classList.add('show');

                shiftVoteDown();

                const autoCloseTimer = setTimeout(() => {
                    closePopup();
                }, 7000);

                const closeBtn = popup.querySelector('.greeting-close');
                if (closeBtn) {
                    closeBtn.addEventListener('click', function(e) {
                        e.stopPropagation();
                        clearTimeout(autoCloseTimer);
                        closePopup();
                    });
                }

                function closePopup() {
                    popup.classList.remove('show');
                    shiftVoteUp();
                    setTimeout(() => {
                        popup.style.display = 'none';
                    }, 450);
                    sessionStorage.setItem(SESSION_KEY, 'true');
                }

                sessionStorage.setItem(SESSION_KEY, 'true');
            }

            setTimeout(showPopup, 500);
        })();
    </script>

    <!-- Telegram-баннер (простой, в правом нижнем углу, сворачивание) -->
    <script>
        (function() {
            const banner = document.getElementById('telegram-banner');
            if (!banner) return;

            const STORAGE_KEY_COLL = 'dustore_tg_banner_collapsed';
            const toggleBtn = banner.querySelector('.tg-toggle');

            // Восстановление состояния свёрнутости
            const savedCollapsed = localStorage.getItem(STORAGE_KEY_COLL) === 'true';
            if (savedCollapsed) {
                banner.classList.add('collapsed');
                banner.dataset.collapsed = 'true';
            } else {
                banner.classList.remove('collapsed');
                banner.dataset.collapsed = 'false';
            }

            // Обработчик сворачивания/разворачивания
            function toggleBanner(e) {
                e.stopPropagation();
                const isCollapsed = banner.dataset.collapsed === 'true';
                if (isCollapsed) {
                    banner.classList.remove('collapsed');
                    banner.dataset.collapsed = 'false';
                    localStorage.setItem(STORAGE_KEY_COLL, 'false');
                } else {
                    banner.classList.add('collapsed');
                    banner.dataset.collapsed = 'true';
                    localStorage.setItem(STORAGE_KEY_COLL, 'true');
                }
            }

            if (toggleBtn) {
                toggleBtn.addEventListener('click', toggleBanner);
            }

            // Клик по самому баннеру (кроме крестика) — если свёрнут, разворачиваем
            banner.addEventListener('click', function(e) {
                if (e.target.closest('.tg-toggle')) return;
                const isCollapsed = banner.dataset.collapsed === 'true';
                if (isCollapsed) {
                    banner.classList.remove('collapsed');
                    banner.dataset.collapsed = 'false';
                    localStorage.setItem(STORAGE_KEY_COLL, 'false');
                }
            });

            // Анимация разворачивания справа налево: задаём transform-origin
            banner.style.transformOrigin = 'right center';
        })();
    </script>

    <!-- ============================================================
     БЫСТРЫЙ ДОСТУП (левый нижний угол) — показывается только при наличии пунктов
     ============================================================ -->
    <?php
    // ---- Проверяем, есть ли у пользователя студия (владелец) ----
    $hasStudio = false;
    if (!empty($_SESSION['USERDATA']['id'])) {
        $userId = (int)$_SESSION['USERDATA']['id'];
        try {
            $stmt = $conn->prepare("SELECT id FROM studios WHERE owner_id = ? LIMIT 1");
            $stmt->execute([$userId]);
            if ($stmt->rowCount() > 0) {
                $hasStudio = true;
            }
        } catch (Exception $e) {
            // Если таблицы нет или ошибка – просто игнорируем
        }
    }

    // В будущем сюда добавятся другие проверки:
    // $hasMedia = ...;
    // $hasSomethingElse = ...;

    $hasAnyItem = $hasStudio; // || $hasMedia || $hasSomethingElse;
    ?>

    <?php if ($hasAnyItem): ?>
        <style>
            /* =============================================================================
   БЫСТРЫЙ ДОСТУП (кнопка-домик внизу слева)
   -----------------------------------------------------------------------------
   Кнопка .quick-menu-toggle не тронута — её стили ниже слово в слово прежние.
   Переделана только панель и то, как она открывается.

   Что было сломано:
   1. .quick-access-container.open { transform: translateY(-100px) }
      поднимал ВЕСЬ контейнер вместе с кнопкой. Домик подпрыгивал на 100px
      при каждом открытии — это и выглядело криво. Подъём был лишним:
      контейнер прибит к bottom, панель и так растёт вверх.
   2. Раскрытие через max-height: 0 → 250px при реальной высоте контента
      ~70px. Видимый рост заканчивался за ~28% времени анимации, остальные
      72% ничего не происходило — на закрытии выходила заметная задержка
      перед тем, как панель вообще начнёт двигаться.

   Стало: панель абсолютно спозиционирована над кнопкой и вообще не влияет
   на размер контейнера — кнопка физически не может сдвинуться. Появление
   через opacity + transform, они анимируются на композиторе и от высоты
   контента не зависят.

   Палитра — те же переменные, что у модалки Дасти, чтобы всплывашки на
   сайте не расходились по цветам. Лунная тема переопределяет только цвета.
   ============================================================================= */

            .quick-access-container {
                --qa-top: #2c1240;
                --qa-bot: #1f0a2b;
                --qa-line: rgba(255, 255, 255, 0.13);
                --qa-text: #f2e9f6;
                --qa-muted: rgba(242, 233, 246, 0.45);
                --qa-accent: #c32178;
                --qa-hover: rgba(195, 33, 120, 0.20);

                position: fixed;
                left: 20px;
                bottom: 20px;
                z-index: 10000;
                width: 48px;
                /* по кнопке: панель висит абсолютом и ширину не задаёт */
            }

            body.moonlight-theme .quick-access-container {
                --qa-top: rgb(var(--moon-raised-rgb, 24, 34, 56));
                --qa-bot: rgb(var(--moon-raised-rgb, 16, 24, 41));
                --qa-line: rgba(var(--moon-ink-rgb, 184, 200, 255), 0.17);
                --qa-text: rgb(var(--moon-ink-rgb, 234, 240, 255));
                --qa-muted: rgba(var(--moon-ink-rgb, 184, 200, 255), 0.48);
                --qa-accent: rgb(var(--moon-accent-rgb, 62, 122, 217));
                --qa-hover: rgba(var(--moon-accent-rgb, 62, 122, 217), 0.24);
            }

            /* ── Панель: позиционирование, тень, появление ──────────────────────────── */
            .quick-menu-panel {
                position: absolute;
                bottom: calc(100% + 10px);
                left: 0;
                width: max-content;
                min-width: 214px;
                max-width: 280px;

                opacity: 0;
                visibility: hidden;
                pointer-events: none;
                transform: translateY(6px);
                transform-origin: 0 100%;

                /* clip-path режет box-shadow, поэтому тень живёт на обёртке через
       drop-shadow — он повторяет ступенчатый контур, а не прямоугольник. */
                filter: drop-shadow(0 6px 18px rgba(0, 0, 0, 0.55));

                transition: opacity 0.16s ease,
                    transform 0.16s ease,
                    visibility 0s linear 0.16s;
            }

            .quick-access-container.open .quick-menu-panel {
                opacity: 1;
                visibility: visible;
                pointer-events: auto;
                transform: none;
                transition: opacity 0.16s ease,
                    transform 0.16s ease,
                    visibility 0s;
            }

            /* ── Карточка: пиксельная лесенка по углам + кант в 1px ─────────────────── */
            /* Фон карточки виден только как кант: ::before лежит с отступом 1px и
   повторяет тот же полигон, поэтому обводка ровно 1px по всему контуру,
   включая ступеньки. box-shadow с clip-path так не умеет. */
            .quick-menu-card {
                position: relative;
                padding: 7px;
                background: var(--qa-line);
                clip-path: polygon(0 8px, 4px 8px, 4px 4px, 8px 4px, 8px 0, calc(100% - 8px) 0, calc(100% - 8px) 4px,
                        calc(100% - 4px) 4px, calc(100% - 4px) 8px, 100% 8px, 100% calc(100% - 8px),
                        calc(100% - 4px) calc(100% - 8px), calc(100% - 4px) calc(100% - 4px),
                        calc(100% - 8px) calc(100% - 4px), calc(100% - 8px) 100%, 8px 100%, 8px calc(100% - 4px),
                        4px calc(100% - 4px), 4px calc(100% - 8px), 0 calc(100% - 8px));
            }

            .quick-menu-card::before {
                content: "";
                position: absolute;
                inset: 1px;
                background: linear-gradient(180deg, var(--qa-top), var(--qa-bot));
                clip-path: polygon(0 8px, 4px 8px, 4px 4px, 8px 4px, 8px 0, calc(100% - 8px) 0, calc(100% - 8px) 4px,
                        calc(100% - 4px) 4px, calc(100% - 4px) 8px, 100% 8px, 100% calc(100% - 8px),
                        calc(100% - 4px) calc(100% - 8px), calc(100% - 4px) calc(100% - 4px),
                        calc(100% - 8px) calc(100% - 4px), calc(100% - 8px) 100%, 8px 100%, 8px calc(100% - 4px),
                        4px calc(100% - 4px), 4px calc(100% - 8px), 0 calc(100% - 8px));
            }

            /* ── Заголовок ──────────────────────────────────────────────────────────── */
            .quick-menu-title {
                position: relative;
                z-index: 1;
                display: block;
                padding: 4px 8px 8px;
                font-family: 'Bahnschrift Light', system-ui, sans-serif;
                font-size: 10px;
                letter-spacing: 1.4px;
                text-transform: uppercase;
                color: var(--qa-muted);
            }

            /* ── Пункты меню ────────────────────────────────────────────────────────── */
            .quick-menu-item {
                position: relative;
                z-index: 1;
                display: flex;
                align-items: center;
                gap: 10px;
                padding: 9px 10px;
                color: var(--qa-text);
                text-decoration: none;
                font-family: 'Bahnschrift Light', system-ui, sans-serif;
                font-size: 14px;
                line-height: 1.25;
                border: 1px solid transparent;
                transition: background 0.14s ease, border-color 0.14s ease;
            }

            .quick-menu-item:hover,
            .quick-menu-item:focus-visible {
                background: var(--qa-hover);
                border-color: var(--qa-accent);
                outline: none;
            }

            /* Иконка — inline-SVG в одну заливку вместо эмодзи: эмодзи рисуется
   цветным глифом системы и не совпадает по весу с домиком на кнопке. */
            .quick-menu-icon {
                flex: 0 0 auto;
                width: 18px;
                height: 18px;
                display: block;
                fill: var(--qa-muted);
                transition: fill 0.14s ease;
            }

            .quick-menu-item:hover .quick-menu-icon,
            .quick-menu-item:focus-visible .quick-menu-icon {
                fill: var(--qa-accent);
            }

            /* ── Кнопка-домик: без изменений ────────────────────────────────────────── */
            .quick-menu-toggle {
                width: 48px;
                height: 48px;
                border-radius: 50%;
                background: rgba(0, 0, 0, 0.4);
                border: none;
                cursor: pointer;
                display: flex;
                align-items: center;
                justify-content: center;
                transition: background 0.2s, transform 0.1s;
                flex-shrink: 0;
            }

            .quick-menu-toggle:hover {
                background: rgb(var(--brand-hi-rgb, 230, 46, 138));
                transform: scale(1.05);
            }

            .quick-menu-toggle:active {
                transform: scale(0.95);
            }

            .quick-menu-toggle svg {
                fill: white;
                width: 28px;
                height: 28px;
            }

            body.moonlight-theme .quick-menu-toggle {
                border: 1px solid rgba(255, 255, 255, 0.1);
                background: rgba(255, 255, 255, 0.06);
            }

            body.moonlight-theme .quick-menu-toggle:hover {
                background: rgba(var(--moon-hi-rgb, 86, 144, 240), 0.412);
            }

            @media (max-width: 600px) {
                .quick-access-container {
                    left: 14px;
                    bottom: 14px;
                }
            }

            @media (prefers-reduced-motion: reduce) {
                .quick-menu-panel {
                    transition: opacity 0.01s linear, visibility 0s linear 0.01s;
                    transform: none;
                }

                .quick-access-container.open .quick-menu-panel {
                    transition: opacity 0.01s linear, visibility 0s;
                }
            }
        </style>

        <div class="quick-access-container" id="quickAccess">
            <div class="quick-menu-panel" id="quickPanel">
                <div class="quick-menu-card">
                    <span class="quick-menu-title">Быстрый доступ</span>

                    <?php if ($hasStudio): ?>
                        <a href="https://dev.dustore.ru/" class="quick-menu-item">
                            <svg class="quick-menu-icon" viewBox="0 0 24 24" aria-hidden="true">
                                <path d="M3 4h18v16H3V4zm2 2v12h14V6H5z" />
                                <path d="M7 9l3 3-3 3V9zm5 5h5v2h-5v-2z" />
                            </svg>
                            Консоль разработчика
                        </a>
                    <?php endif; ?>
                    <!-- Здесь позже добавятся другие пункты (медиа, студия и т.д.) -->
                </div>
            </div>

            <button class="quick-menu-toggle" id="quickToggle" aria-label="Быстрый доступ"
                aria-expanded="false" aria-controls="quickPanel">
                <svg viewBox="0 0 24 24" fill="currentColor">
                    <path d="M12 3L2 12h3v8h6v-6h2v6h6v-8h3L12 3z" />
                </svg>
            </button>
        </div>

        <script>
            (function() {
                const container = document.getElementById('quickAccess');
                const toggle = document.getElementById('quickToggle');
                if (!container || !toggle) return;

                let isOpen = false;

                function setOpen(state) {
                    isOpen = state;
                    container.classList.toggle('open', isOpen);
                    toggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
                }

                toggle.addEventListener('click', function(e) {
                    e.stopPropagation();
                    setOpen(!isOpen);
                });

                // Закрытие при клике вне меню и кнопки
                document.addEventListener('click', function(e) {
                    if (isOpen && !container.contains(e.target)) setOpen(false);
                });

                // Закрытие по Escape — фокус возвращаем на кнопку, иначе он повисает
                // на скрытой ссылке внутри панели
                document.addEventListener('keydown', function(e) {
                    if (e.key === 'Escape' && isOpen) {
                        setOpen(false);
                        toggle.focus();
                    }
                });
            })();
        </script>
    <?php endif; ?>
    <!-- ============================================================ -->

</body>

</html>