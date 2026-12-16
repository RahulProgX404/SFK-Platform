<?php

declare(strict_types=1);

namespace Modules\PartnerPortal\Domain;

/**
 * What a 取引先 types at はじめてご利用の方 (rule PP-14), read forgivingly: 全角 / 半角, spaces, hyphens, 「¥」 and commas do not matter.
 */
final class RegistrationInput
{
    /** "c001 " / "Ｃ００１" → "C001" (取引先コード; compared without case) */
    public static function partnerCode(string $value): string
    {
        return mb_strtoupper(trim(mb_convert_kana($value, 'as')));
    }

    /** "No. 2026-0012" / "２０２６－００１２" → "2026-0012" (請求書番号) */
    public static function documentNumber(string $value): string
    {
        $value = trim(mb_convert_kana($value, 'as'));
        $value = str_replace(['－', 'ー', '―', '‐'], '-', $value);

        return trim((string) preg_replace('/^No\.?\s*/i', '', $value));
    }

    /** "¥137,654" / "１３７６５４円" → 137654 (今回御買上額); null when it is no amount */
    public static function yen(string $value): ?int
    {
        $digits = str_replace(['¥', '￥', '\\', ',', '円', ' '], '', trim(mb_convert_kana($value, 'as')));

        return preg_match('/^\d{1,12}$/', $digits) === 1 ? (int) $digits : null;
    }

    /** "１２３ ４５６" → "123456" (確認番号) */
    public static function digits(string $value): string
    {
        return (string) preg_replace('/\D/', '', mb_convert_kana($value, 'n'));
    }
}
