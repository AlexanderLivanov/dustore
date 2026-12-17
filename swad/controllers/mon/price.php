<?php
/**
 * swad/controllers/mon/price.php — цена для игрока. Единственное место, где считаются
 * комиссия и итог: карточка игры, модалка и создание платежа зовут одну и ту же функцию.
 * Суммы везде в копейках (int). Комиссия — процент от цены, которую поставил разработчик.
 */
if (!defined('MON_PLATFORM_FEE_PCT')) define('MON_PLATFORM_FEE_PCT', 5);

/** Верхняя граница добровольной добавки платформе, ₽ (ползунок в модалке и проверка на сервере). */
function mon_tip_max(int $baseKop): int
{
    return max(500, (int)ceil($baseKop / 100));
}

/** @return array{base:int,fee:int,tip:int,total:int} копейки; $tipRub — добавка с ползунка, ₽ */
function mon_price_breakdown(array $game, int $tipRub = 0): array
{
    $base = (int)round((float)($game['price'] ?? 0) * 100);
    $fee  = (int)round($base * MON_PLATFORM_FEE_PCT / 100);
    $tip  = $base > 0 ? max(0, min($tipRub, mon_tip_max($base))) * 100 : 0;
    return ['base' => $base, 'fee' => $fee, 'tip' => $tip, 'total' => $base + $fee + $tip];
}

/** 1500 → «15», 1550 → «15,50» (без знака рубля) */
function mon_fmt_rub(int $kop): string
{
    return number_format($kop / 100, $kop % 100 ? 2 : 0, ',', ' ');
}