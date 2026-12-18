<?php

declare(strict_types=1);

namespace Modules\Core\Domain\Numbers;

/**
 * A number as the legacy apps show it: thousands separators and no trailing zeros (1234.5000 ⇒ 「1,234.5」, 12.00 ⇒
 * 「12」), at most $decimals places. Without separators it is the plain decimal the imports store.
 */
final class TrimmedNumber
{
    public static function format(int|float $value, int $decimals, string $thousands = ','): string
    {
        return rtrim(rtrim(number_format($value, $decimals, '.', $thousands), '0'), '.');
    }

    /** A stored decimal without its trailing zeros: 「800.0000」 ⇒ 「800」, 「1.5000」 ⇒ 「1.5」 (no separators added). */
    public static function decimal(string $value): string
    {
        return str_contains($value, '.') ? rtrim(rtrim($value, '0'), '.') : $value;
    }
}
