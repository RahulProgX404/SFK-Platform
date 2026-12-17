<?php

declare(strict_types=1);

namespace Modules\Core\Application\Export;

/**
 * A CSV cell that a spreadsheet opens as text, never as a formula (CSV injection, CWE-1236; security review
 * 2026-12-17, S-03): a value starting with = + - @ or a tab / carriage return gets a leading ' unless it is a plain
 * number (-1500 stays a number). A phone number such as 「+81-3-1234-5678」 is kept as text too — a spreadsheet would
 * otherwise subtract it. Used by every CSV the system writes (list exports, 取引先, 取引先ポータル).
 */
final class CsvCell
{
    private const FORMULA_STARTS = ['=', '+', '-', '@', "\t", "\r"];

    public static function safe(string $value): string
    {
        return $value !== '' && in_array($value[0], self::FORMULA_STARTS, true) && ! is_numeric($value) ? "'".$value : $value;
    }
}
