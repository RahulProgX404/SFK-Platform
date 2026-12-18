<?php

declare(strict_types=1);

namespace Modules\Core\Domain\Money;

use InvalidArgumentException;
use OverflowException;

/**
 * Exact yen arithmetic. Amounts are integers (whole yen); intermediate values are decimal strings
 * computed with bcmath, never floats, so ¥0.5 boundaries round deterministically.
 */
final class Yen
{
    private const SCALE = 10;

    /** Round a decimal amount to whole yen using the given rule. */
    public static function round(int|string $amount, RoundingMode $mode): int
    {
        $value = self::normalize($amount);
        $negative = str_starts_with($value, '-');
        [$integer, $fraction] = array_pad(explode('.', ltrim($value, '-'), 2), 2, '');
        $fraction = rtrim($fraction, '0');
        $integer = $integer === '' ? '0' : $integer;

        $roundAway = match ($mode) {
            RoundingMode::Truncate => false,
            RoundingMode::RoundUp => $fraction !== '',
            RoundingMode::HalfUp => $fraction !== '' && $fraction[0] >= '5',
        };

        $whole = $roundAway ? bcadd($integer, '1', 0) : $integer;
        // never a wrong amount: (int) would silently cap anything above PHP_INT_MAX (≈ ¥9.2 × 10^18)
        if (bccomp($whole, (string) PHP_INT_MAX, 0) > 0) {
            throw new OverflowException("Amount [{$value}] is too large for whole yen.");
        }
        $result = (int) $whole;

        return $negative ? -$result : $result;
    }

    /** Exact product of two decimals (e.g. quantity × unit price, amount × tax rate). */
    public static function multiply(int|string $a, int|string $b): string
    {
        return bcmul(self::normalize($a), self::normalize($b), self::SCALE);
    }

    /** Exact quotient of two decimals. */
    public static function divide(int|string $a, int|string $b): string
    {
        $divisor = self::normalize($b);

        if (bccomp($divisor, '0', self::SCALE) === 0) {
            throw new InvalidArgumentException('Division by zero.');
        }

        return bcdiv(self::normalize($a), $divisor, self::SCALE);
    }

    private static function normalize(int|string $amount): string
    {
        $value = is_int($amount) ? (string) $amount : trim($amount);

        if (preg_match('/^-?\d+(\.\d+)?$/', $value) !== 1) {
            throw new InvalidArgumentException("Invalid decimal amount [{$value}].");
        }

        return $value;
    }
}
