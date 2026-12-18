<?php

declare(strict_types=1);

namespace Modules\Core\Domain\Money;

/**
 * A unit price in yen that may have decimals (e.g. a per-sheet processing rate of ¥0.35), kept as a decimal string.
 * Amounts computed from it are rounded to whole yen (amount()).
 */
final class UnitPrice
{
    /** Decimal places kept (the legacy apps' decimal scale). */
    public const SCALE = 4;

    /** 金額 = 数量 × 単価, rounded to whole yen by the 端数区分 (BR-TX-01, BR-PU-02). */
    public static function amount(int|string $quantity, int|string $price, RoundingMode $rounding): int
    {
        return Yen::round(Yen::multiply($quantity, $price), $rounding);
    }

    /** 「¥1,200」, 「¥0.35」; blank for no price. */
    public static function format(int|float|string|null $price): string
    {
        if ($price === null || $price === '') {
            return '';
        }

        $value = number_format((float) $price, self::SCALE, '.', ',');

        return '¥'.rtrim(rtrim($value, '0'), '.');
    }
}
