<?php

declare(strict_types=1);

namespace Modules\PartnerPortal\Domain;

/**
 * What a 取引先 types at はじめてご利用の方 (rule PP-14), read forgivingly: 全角 / 半角, spaces, hyphens, 「¥」 and commas
 * do not matter. The 初回ログインコード has no letters that look alike (0 / O, 1 / I / L).
 */
final class RegistrationInput
{
    public const CODE_ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public const CODE_LENGTH = 12;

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

    /** "¥137,654" / "１３７６５４円" → 137654; null when it is no amount */
    public static function yen(string $value): ?int
    {
        $digits = str_replace(['¥', '￥', '\\', ',', '円', ' '], '', trim(mb_convert_kana($value, 'as')));

        return preg_match('/^\d{1,12}$/', $digits) === 1 ? (int) $digits : null;
    }

    /**
     * An amount that proves something: not 0 and not round (¥100,000 — easy to guess). The 取引先 then uses another
     * document of the last months.
     */
    public static function provingAmount(int $yen): bool
    {
        return $yen > 0 && $yen % 1000 !== 0;
    }

    /** "k7qm-3xtp 9wra" → "K7QM3XTP9WRA" */
    public static function code(string $value): string
    {
        return (string) preg_replace('/[^A-Z0-9]/', '', mb_strtoupper(mb_convert_kana($value, 'as')));
    }

    /** "K7QM3XTP9WRA" → "K7QM-3XTP-9WRA" */
    public static function formatCode(string $code): string
    {
        return implode('-', str_split($code, 4));
    }

    /** A new 初回ログインコード: 12 of 31 characters (about 59 bits). */
    public static function newCode(): string
    {
        $code = '';
        $last = strlen(self::CODE_ALPHABET) - 1;
        for ($i = 0; $i < self::CODE_LENGTH; $i++) {
            $code .= self::CODE_ALPHABET[random_int(0, $last)];
        }

        return $code;
    }

    /** "１２３ ４５６" → "123456" (確認番号) */
    public static function digits(string $value): string
    {
        return (string) preg_replace('/\D/', '', mb_convert_kana($value, 'n'));
    }
}
