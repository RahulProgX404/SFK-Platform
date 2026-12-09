<?php

declare(strict_types=1);

namespace Modules\PartnerPortal\Domain;

use DateTimeImmutable;
use Modules\Core\Domain\Billing\CollectionMonth;

/**
 * 支払期限 of an invoice for the customer (rule PP-04): 請求日 + the customer's 回収予定区分 months (当月 / 翌月 / 翌々月,
 * SYSTEM_BRAIN APP_01), on its 回収予定日 (「25日」 …, 「末日」 or anything else = the last day of that month) — the same
 * rule as the dashboard's 回収予定 (Analytics SalesDashboard::dueOn). 随時請求 customers without a 回収予定区分 pay the
 * month after.
 */
final class PaymentTerms
{
    public static function dueOn(?DateTimeImmutable $invoicedOn, ?string $collectionMonth, ?string $collectionDay): ?DateTimeImmutable
    {
        if ($invoicedOn === null) {
            return null;
        }

        $months = CollectionMonth::tryFrom((string) $collectionMonth)?->monthsLater() ?? 1;
        $month = $invoicedOn->modify('first day of this month')->modify('+'.$months.' months');
        $last = (int) $month->format('t');
        $day = preg_match('/(\d{1,2})/', (string) $collectionDay, $match) === 1 ? min((int) $match[1], $last) : $last;

        return $month->setDate((int) $month->format('Y'), (int) $month->format('n'), max(1, $day))->setTime(0, 0);
    }
}
