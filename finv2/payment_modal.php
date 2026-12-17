<?php
/**
 * finv2/payment_modal.php
 * Expects: $game_id, $game (name, path_to_cover), $studio_payment_data (donate_link),
 *          $pb — mon_price_breakdown() со страницы игры (если не задан, считаем здесь)
 *
 * Один платёж на всю сумму: цена разработчика + комиссия платформы + добавка с ползунка.
 * Сумму сервер считает сам (create_payment_game.php получает только game_id и platform_tip).
 */
require_once __DIR__ . '/../swad/controllers/mon/price.php';
$pb      = $pb ?? mon_price_breakdown($game);
$max_tip = mon_tip_max($pb['base']);   // ₽
?>

<div id="paymentModal" class="pm-overlay" role="dialog" aria-modal="true">
    <div class="pm-sheet">

        <button class="pm-x" onclick="closePaymentModal()" aria-label="Закрыть">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
                <line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/>
            </svg>
        </button>

        <!-- ─── TOP BAR ─── -->
        <div class="pm-top">
            <div class="pm-game-row">
                <?php if (!empty($game['path_to_cover'])): ?>
                    <img class="pm-cover" src="<?= htmlspecialchars($game['path_to_cover']) ?>" alt="">
                <?php else: ?>
                    <div class="pm-cover pm-cover-ph">🎮</div>
                <?php endif; ?>
                <div>
                    <div class="pm-game-name"><?= htmlspecialchars($game['name']) ?></div>
                    <div class="pm-game-sub">Цифровая копия · навсегда в библиотеке</div>
                </div>
            </div>
            <div class="pm-total-wrap">
                <div class="pm-total-lbl">Итого</div>
                <div class="pm-total-val" id="pm-total">— ₽</div>
            </div>
        </div>

        <!-- ─── SLIDER ZONE ─── -->
        <div class="pm-slider-zone">

            <div class="pm-amounts">
                <div class="pm-amt pm-amt--dev">
                    <div class="pm-amt-val" id="pm-dev-val">— ₽</div>
                    <div class="pm-amt-lbl">Разработчику · цена игры</div>
                </div>
                <div class="pm-amt pm-amt--plat">
                    <div class="pm-amt-val" id="pm-plat-val">— ₽</div>
                    <div class="pm-amt-lbl">Платформе · комиссия <?= (int)MON_PLATFORM_FEE_PCT ?>%<span id="pm-tip-lbl"></span></div>
                </div>
            </div>

            <div class="pm-track-wrap">
                <div class="pm-track">
                    <div class="pm-track-dev"  id="pm-track-dev"></div>
                    <div class="pm-track-plat" id="pm-track-plat"></div>
                </div>
                <input type="range" id="pm-slider" class="pm-slider"
                       min="0" max="<?= $max_tip ?>" step="10" value="0"
                       oninput="pmUpdate(this.value)">
            </div>

            <div class="pm-track-labels">
                <span>◀ Только комиссия</span>
                <span>Добавить платформе ▶</span>
            </div>

            <!-- ─── ONE PAY BUTTON ─── -->
            <div class="pm-main-actions">
                <div id="pm-idle">
                    <button class="pm-btn-pay" id="pm-pay-btn" onclick="pmStartPayment()">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
                            <rect x="1" y="4" width="22" height="16" rx="2"/><line x1="1" y1="10" x2="23" y2="10"/>
                        </svg>
                        <span>Оплатить <span id="pm-pay-amt"></span></span>
                    </button>
                </div>

                <div id="pm-waiting" style="display:none">
                    <div class="pm-spin-row">
                        <div class="pm-spinner"></div>
                        <span>Ожидаем подтверждения…</span>
                    </div>
                    <button class="pm-btn-ghost" onclick="pmReopen()">Открыть страницу оплаты снова</button>
                </div>

                <div id="pm-done" style="display:none">
                    <div class="pm-ok">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
                            <polyline points="20 6 9 17 4 12"/>
                        </svg>
                        Игра оплачена! Спасибо.
                    </div>
                    <a href="/library" class="pm-btn-pay pm-btn-link">Перейти в библиотеку →</a>
                </div>
            </div>
        </div>

        <!-- ─── SPLIT BODY: только донаты ─── -->
        <div class="pm-body">

            <div class="pm-half pm-half--dev">
                <div class="pm-half-chip pm-half-chip--dev">Разработчику</div>
                <div class="pm-half-heading">Поддержать автора</div>
                <p class="pm-half-desc">
                    Цена игры целиком уходит разработчику. Если хочется поддержать его
                    ещё — у автора есть своя ссылка на донат, деньги идут ему напрямую.
                </p>
                <?php if (!empty($studio_payment_data['donate_link'])): ?>
                    <a class="pm-extra-link" href="<?= htmlspecialchars($studio_payment_data['donate_link']) ?>" target="_blank" rel="noopener nofollow">
                        💝 Задонатить разработчику сверх
                    </a>
                <?php else: ?>
                    <span class="pm-extra-link pm-extra-link--off">У автора пока нет ссылки на донат</span>
                <?php endif; ?>
            </div>

            <div class="pm-half pm-half--plat">
                <div class="pm-half-chip pm-half-chip--plat">Платформе</div>
                <div class="pm-half-heading">Поддержка Dustore</div>
                <p class="pm-half-desc">
                    Комиссия <?= (int)MON_PLATFORM_FEE_PCT ?>% уже включена в итог. Добавка ползунком
                    необязательна — она помогает содержать серверы и снижать стоимость игр.
                </p>
                <div class="pm-perks">
                    <div class="pm-perk">🖥️ Серверы и инфраструктура</div>
                    <div class="pm-perk">📉 Развитие каталога и инструментов для авторов</div>
                </div>
                <a class="pm-extra-link" href="https://pay.cloudtips.ru/p/dustore" target="_blank" rel="noopener nofollow">
                    🙌 Задонатить платформе отдельно
                </a>
            </div>

        </div><!-- /.pm-body -->
    </div>
</div>

<!-- ═══════════ STYLES ═══════════ -->
<style>
.pm-overlay {
    display: none;
    position: fixed; inset: 0;
    z-index: 9999;
    background: rgba(4, 0, 14, .85);
    backdrop-filter: blur(12px);
    -webkit-backdrop-filter: blur(12px);
    align-items: center; justify-content: center;
    padding: 16px;
}
.pm-overlay.is-open { display: flex; }

.pm-sheet {
    position: relative;
    width: 100%; max-width: 820px;
    max-height: 92vh; overflow-y: auto;
    border-radius: 22px;
    background: linear-gradient(160deg, #140228 0%, #0e0118 100%);
    border: 1px solid rgba(255,255,255,.07);
    box-shadow: 0 0 0 1px rgba(255,255,255,.02) inset, 0 40px 100px rgba(0,0,0,.65);
    animation: pmIn .35s cubic-bezier(.22,1,.36,1);
}
@keyframes pmIn {
    from { opacity:0; transform:translateY(20px) scale(.97); }
    to   { opacity:1; transform:translateY(0)    scale(1); }
}

.pm-x {
    position: absolute; top:14px; right:14px;
    width:30px; height:30px; border-radius:50%;
    background: rgba(255,255,255,.05);
    border: 1px solid rgba(255,255,255,.08);
    color: rgba(255,255,255,.4); cursor:pointer;
    display:flex; align-items:center; justify-content:center;
    transition:.18s; z-index:5;
}
.pm-x:hover { background:rgba(var(--brand-rgb, 195, 33, 120), .25); color:#fff; }

/* ── TOP ── */
.pm-top {
    display: flex; align-items: center; justify-content: space-between;
    gap: 16px; padding: 22px 56px 18px 28px;
    border-bottom: 1px solid rgba(255,255,255,.05);
    flex-wrap: wrap;
}
.pm-game-row { display:flex; align-items:center; gap:13px; }
.pm-cover {
    width:48px; height:48px; border-radius:9px;
    object-fit:cover; flex-shrink:0;
    border:1px solid rgba(255,255,255,.1);
}
.pm-cover-ph {
    background: rgba(var(--brand-rgb, 195, 33, 120), .08);
    display:flex; align-items:center; justify-content:center; font-size:1.3rem;
}
.pm-game-name { font-weight:700; font-size:.95rem; color:#fff; }
.pm-game-sub  { font-size:.72rem; color:rgba(255,255,255,.3); margin-top:2px; }
.pm-total-wrap { text-align:right; }
.pm-total-lbl  { font-size:.68rem; color:rgba(255,255,255,.35); text-transform:uppercase; letter-spacing:.08em; }
.pm-total-val  { font-size:1.9rem; font-weight:800; color:#fff; letter-spacing:-.03em; line-height:1; transition: color .25s; }

/* ── SLIDER ZONE ── */
.pm-slider-zone { padding: 20px 28px 22px; border-bottom: 1px solid rgba(255,255,255,.05); }

.pm-amounts { display:flex; justify-content:space-between; margin-bottom:14px; }
.pm-amt { display:flex; flex-direction:column; }
.pm-amt--plat { align-items:flex-end; text-align:right; }
.pm-amt-val { font-size:1.4rem; font-weight:800; letter-spacing:-.02em; line-height:1; transition:all .2s; }
.pm-amt--dev  .pm-amt-val { color:#fff; }
.pm-amt--plat .pm-amt-val { color:#a78bfa; }
.pm-amt-lbl { font-size:.7rem; color:rgba(255,255,255,.3); margin-top:4px; }

.pm-track-wrap { position:relative; margin-bottom:6px; }
.pm-track { height:8px; border-radius:8px; overflow:hidden; display:flex; background:rgba(255,255,255,.06); margin-bottom:10px; }
.pm-track-dev  { background:linear-gradient(to right, rgb(var(--brand-rgb, 195, 33, 120)), rgb(var(--brand-rgb, 155, 23, 96))); transition:width .12s; }
.pm-track-plat { background:linear-gradient(to right, #7c3aed, #a78bfa); transition:width .12s; }

.pm-slider {
    -webkit-appearance:none; appearance:none;
    width:100%; height:4px; border-radius:4px;
    background:rgba(255,255,255,.08);
    outline:none; cursor:pointer; display:block;
}
.pm-slider:disabled { cursor:not-allowed; opacity:.5; }
.pm-slider::-webkit-slider-thumb {
    -webkit-appearance:none;
    width:24px; height:24px; border-radius:50%;
    background:#fff;
    border:3px solid rgb(var(--brand-rgb, 195, 33, 120));
    box-shadow:0 2px 12px rgba(var(--brand-rgb, 195, 33, 120), .45), 0 0 0 4px rgba(var(--brand-rgb, 195, 33, 120), .1);
    cursor:grab; transition:transform .15s, box-shadow .15s;
}
.pm-slider::-webkit-slider-thumb:active {
    cursor:grabbing; transform:scale(1.25);
    box-shadow:0 4px 24px rgba(var(--brand-rgb, 195, 33, 120), .65), 0 0 0 8px rgba(var(--brand-rgb, 195, 33, 120), .12);
}
.pm-slider::-moz-range-thumb {
    width:24px; height:24px; border-radius:50%;
    background:#fff; border:3px solid rgb(var(--brand-rgb, 195, 33, 120)); cursor:grab;
}

.pm-track-labels {
    display:flex; justify-content:space-between;
    font-size:.65rem; color:rgba(255,255,255,.2);
    letter-spacing:.04em; padding-bottom:6px;
}

/* Кнопка оплаты — сразу под ползунком */
.pm-main-actions { margin-top:14px; }

.pm-btn-pay {
    display:flex; align-items:center; justify-content:center; gap:8px;
    width:100%; padding:14px 20px;
    border:none; border-radius:12px;
    background:linear-gradient(135deg,rgb(var(--brand-rgb, 195, 33, 120)),rgb(var(--brand-deep-rgb, 116, 21, 93)));
    color:#fff; font-weight:700; font-size:.95rem;
    cursor:pointer; font-family:inherit;
    box-shadow:0 4px 18px rgba(var(--brand-rgb, 195, 33, 120), .35);
    transition:box-shadow .18s, transform .12s;
}
.pm-btn-pay:hover { box-shadow:0 6px 26px rgba(var(--brand-rgb, 195, 33, 120), .52); }
.pm-btn-pay:active { transform:scale(.98); }
.pm-btn-pay:disabled { opacity:.6; cursor:wait; }
.pm-btn-link { text-decoration:none; margin-top:10px; }

.pm-btn-ghost {
    display:block; width:100%; margin-top:8px; padding:8px;
    background:transparent; border:1px solid rgba(255,255,255,.09);
    border-radius:8px; color:rgba(255,255,255,.35);
    font-size:.78rem; cursor:pointer; font-family:inherit; transition:.18s;
}
.pm-btn-ghost:hover { color:#fff; border-color:rgba(255,255,255,.22); }

.pm-spin-row { display:flex; align-items:center; gap:10px; font-size:.83rem; color:rgba(255,255,255,.45); padding:10px 0; }
.pm-spinner {
    width:18px; height:18px; flex-shrink:0;
    border:2px solid rgba(var(--brand-rgb, 195, 33, 120), .2);
    border-top-color:rgb(var(--brand-rgb, 195, 33, 120)); border-radius:50%;
    animation:pmSpin .75s linear infinite;
}
@keyframes pmSpin { to { transform:rotate(360deg); } }

.pm-ok {
    display:flex; align-items:center; gap:10px;
    padding:12px 14px; border-radius:12px;
    background:rgba(34,197,94,.08); border:1px solid rgba(34,197,94,.2);
    color:#86efac; font-weight:600; font-size:.9rem;
}

/* ── BODY ── */
.pm-body { display:grid; grid-template-columns:1fr 1fr; }
.pm-half { padding:24px 28px 28px; display:flex; flex-direction:column; }
.pm-half--plat { background:rgba(0,0,0,.12); border-left:1px solid rgba(255,255,255,.05); border-radius:0 0 22px 0; }
.pm-half--dev { border-radius:0 0 0 22px; }

.pm-half-chip {
    display:inline-flex; align-items:center;
    padding:3px 10px; border-radius:20px;
    font-size:.68rem; font-weight:700; letter-spacing:.07em;
    text-transform:uppercase; margin-bottom:10px; width:fit-content;
}
.pm-half-chip--dev {
    background:rgba(var(--brand-rgb, 195, 33, 120), .12);
    border:1px solid rgba(var(--brand-rgb, 195, 33, 120), .25);
    color:rgb(var(--brand-hi-rgb, 232, 143, 192));
}
.pm-half-chip--plat { background:rgba(124,58,237,.12); border:1px solid rgba(124,58,237,.3); color:#c4b5fd; }

.pm-half-heading { font-size:1.05rem; font-weight:700; color:#fff; margin-bottom:8px; }
.pm-half-desc { font-size:.82rem; color:rgba(255,255,255,.4); line-height:1.65; margin-bottom:16px; }

.pm-perks { display:flex; flex-direction:column; gap:8px; margin-bottom:18px; }
.pm-perk { font-size:.8rem; color:rgba(167,139,250,.75); display:flex; align-items:center; gap:7px; }

.pm-extra-link {
    font-size:.82rem; color:rgba(255,255,255,.5);
    text-decoration:none; margin-top:auto;
    transition:color .18s; display:inline-block;
}
a.pm-extra-link:hover { color:#fff; }
.pm-extra-link--off { color:rgba(255,255,255,.22); font-size:.77rem; }

/* ── MOBILE ── */
@media (max-width:640px) {
    .pm-body { grid-template-columns:1fr; }
    .pm-half--plat { border-left:none; border-top:1px solid rgba(255,255,255,.05); border-radius:0 0 22px 22px; }
    .pm-half--dev  { border-radius:0; }
    .pm-top { padding:16px 52px 14px 18px; }
    .pm-slider-zone { padding:16px 18px 18px; }
    .pm-half { padding:20px 18px 22px; }
    .pm-total-val { font-size:1.5rem; }
    .pm-amt-val   { font-size:1.15rem; }
}
</style>

<!-- ═══════════ SCRIPT ═══════════ -->
<script>
(function () {
    const BASE    = <?= (int)$pb['base'] ?>;   // копейки: цена разработчика
    const FEE     = <?= (int)$pb['fee'] ?>;    // копейки: комиссия платформы
    const MAX_TIP = <?= (int)$max_tip ?>;      // ₽: максимум добавки
    const GAME_ID = <?= (int)$game_id ?>;

    let tip = 0, timer = null, payId = null, payUrl = null, payTip = null;
    const $ = id => document.getElementById(id);

    /* 1500 → «15 ₽», 1550 → «15,50 ₽» */
    const fmt = k => (k / 100).toLocaleString('ru-RU',
        k % 100 ? { minimumFractionDigits: 2, maximumFractionDigits: 2 } : {}) + ' ₽';

    const show = step => {            // idle | waiting | done
        ['idle', 'waiting', 'done'].forEach(s => $('pm-' + s).style.display = s === step ? '' : 'none');
    };

    window.openPaymentModal = function () {
        $('paymentModal').classList.add('is-open');
        document.body.style.overflow = 'hidden';
        pmUpdate(tip);
    };
    window.closePaymentModal = function () {
        $('paymentModal').classList.remove('is-open');
        document.body.style.overflow = '';
        clearInterval(timer);
        if (payId) {                  // окно закрыли, платёж не завершён — вернём чистое состояние
            payId = payUrl = payTip = null;
            $('pm-slider').disabled = false;
            show('idle');
        }
    };
    $('paymentModal').addEventListener('click', e => { if (e.target === e.currentTarget) closePaymentModal(); });

    window.pmUpdate = function (val) {
        tip = Math.max(0, Math.min(parseInt(val) || 0, MAX_TIP));
        const plat  = FEE + tip * 100;
        const total = BASE + plat;

        $('pm-total').textContent    = fmt(total);
        $('pm-dev-val').textContent  = fmt(BASE);
        $('pm-plat-val').textContent = fmt(plat);
        $('pm-tip-lbl').textContent  = tip > 0 ? ' + ' + fmt(tip * 100) + ' от вас' : '';
        $('pm-pay-amt').textContent  = fmt(total);

        const devPct = total > 0 ? (BASE / total) * 100 : 100;
        $('pm-track-dev').style.width  = devPct + '%';
        $('pm-track-plat').style.width = (100 - devPct) + '%';

        const pct = (tip / MAX_TIP) * 100;
        $('pm-slider').style.background =
            `linear-gradient(to right,rgba(195,33,120,.5) 0%,rgba(124,58,237,.5) ${pct}%,rgba(255,255,255,.08) ${pct}%)`;
        $('pm-total').style.color = tip > 0 ? '#c4b5fd' : '#fff';
    };

    /* Одна оплата на всю сумму. Сумму сервер считает сам — отсюда уходит только game_id и добавка. */
    window.pmStartPayment = async function () {
        const btn = $('pm-pay-btn');
        btn.disabled = true;
        try {
            const res  = await fetch('/finv2/create_payment_game.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ game_id: GAME_ID, platform_tip: tip })
            });
            const data = await res.json();
            if (!data.payment_url || !data.payment_id) throw new Error(data.error || 'Нет ответа');

            payId = data.payment_id; payUrl = data.payment_url; payTip = tip;
            $('pm-slider').disabled = true;          // сумма платежа зафиксирована
            window.open(payUrl, '_blank');
            show('waiting');
            poll();
        } catch (err) {
            alert('Ошибка: ' + err.message);
        } finally {
            btn.disabled = false;
        }
    };

    /* «Открыть снова» — тот же платёж, а не новый */
    window.pmReopen = function () { if (payUrl) window.open(payUrl, '_blank'); };

    function poll() {
        clearInterval(timer);
        timer = setInterval(async () => {
            try {
                const r = await fetch('/finv2/check_payment_game.php?payment_id=' + encodeURIComponent(payId));
                const d = await r.json();
                if (d.status === 'succeeded') {
                    clearInterval(timer);
                    show('done');
                } else if (d.status === 'canceled') {
                    clearInterval(timer);
                    payId = payUrl = payTip = null;
                    $('pm-slider').disabled = false;
                    show('idle');
                }
            } catch (_) {}
        }, 3000);
    }

    document.addEventListener('DOMContentLoaded', () => pmUpdate(tip));
})();
</script>