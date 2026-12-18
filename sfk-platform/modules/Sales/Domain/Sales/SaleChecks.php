<?php

declare(strict_types=1);

namespace Modules\Sales\Domain\Sales;

use Modules\Core\Domain\Numbers\TrimmedNumber;

/**
 * The save checks of a sale on a job (legacy Customine 06 page 2 「二重売上防止/売上制限」), with the job's figures
 * without this sale (other sales only). Administrators are exempt like the legacy privileged user.
 *
 * - BR-SA-02: the job is fully sold (売上残数量 = 0) — only a マイナス処理 may still be booked;
 * - BR-SA-03: 売上数量 more than 売上残数量;
 * - BR-SA-04: 売上金額 of all the job's sales more than its planned 売上金額 (売上判定用 = false).
 */
final class SaleChecks
{
    /**
     * The checks a sale breaks, each judged on its own (the form warns about them while it is filled in).
     *
     * @param  string  $remaining  売上残数量 of the job without this sale
     * @param  int  $soldAmount  現在売上済金額 of the job without this sale
     * @param  int  $plannedAmount  売上金額 of the job
     * @return list<SaleCheck>
     */
    public static function broken(string $kind, ?string $quantity, int $amount, string $remaining, int $soldAmount, int $plannedAmount): array
    {
        if ($kind === SaleChoices::KIND_CREDIT) {
            return [];
        }

        return array_values(array_filter([
            bccomp($remaining, '0', 4) <= 0 ? SaleCheck::FullySold : null,
            $quantity !== null && $quantity !== '' && bccomp($quantity, $remaining, 4) > 0 ? SaleCheck::QuantityOverRemaining : null,
            $plannedAmount > 0 && $soldAmount + $amount > $plannedAmount ? SaleCheck::AmountOverPlanned : null,
        ]));
    }

    /**
     * The messages that stop the save (empty = may be saved): a fully sold job says only that.
     *
     * @param  string  $remaining  売上残数量 of the job without this sale
     * @param  int  $soldAmount  現在売上済金額 of the job without this sale
     * @param  int  $plannedAmount  売上金額 of the job
     * @return list<string>
     */
    public static function problems(string $kind, ?string $quantity, int $amount, string $remaining, int $soldAmount, int $plannedAmount): array
    {
        $broken = self::broken($kind, $quantity, $amount, $remaining, $soldAmount, $plannedAmount);
        if (in_array(SaleCheck::FullySold, $broken, true)) {
            return ['この注番はすでに全数売上済みです（売上残数量 0）。マイナス処理以外は登録できません。'];
        }

        $problems = [];
        if (in_array(SaleCheck::QuantityOverRemaining, $broken, true)) {
            $problems[] = '売上数量が売上残数量（'.self::number($remaining).'）を超えています。';
        }
        if (in_array(SaleCheck::AmountOverPlanned, $broken, true)) {
            $problems[] = '売上金額の合計（¥'.number_format($soldAmount + $amount).'）が注番の売上金額（¥'.number_format($plannedAmount).'）を超えています。';
        }

        return $problems;
    }

    private static function number(string $value): string
    {
        return TrimmedNumber::format((float) $value, 4);
    }
}
