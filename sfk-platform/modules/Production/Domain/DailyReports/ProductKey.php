<?php

declare(strict_types=1);

namespace Modules\Production\Domain\DailyReports;

/**
 * A job's 品名 reduced to what tells the product apart, for 機械名 suggestions (user 2026-12-04): half- and full-width
 * forms made the same (ｱｻﾋ = アサヒ, Ａ = A), then spaces, digits and signs dropped — the order numbers, sizes and
 * quantities written into the 品名 (「奥野製薬工業 長3窓封筒 ﾃｰﾌﾟ付 496123」 → 「奥野製薬工業長窓封筒テープ付」).
 * Measured on the legacy 日報 (2026-12-04): a job whose key was seen before had its first machine among the 3 most used
 * for that key in 78% of the cases, as the single most used in 34% — suggestions, never a choice.
 */
final class ProductKey
{
    public static function of(?string $productName): ?string
    {
        if ($productName === null) {
            return null;
        }

        $key = (string) preg_replace('/[\s\d\-()（）・、,.#×xX＊*\/]+/u', '', mb_convert_kana($productName, 'asKV'));

        return $key === '' ? null : $key;
    }
}
