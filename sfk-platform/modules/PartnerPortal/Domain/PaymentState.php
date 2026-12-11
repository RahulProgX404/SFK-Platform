<?php

declare(strict_types=1);

namespace Modules\PartnerPortal\Domain;

use DateTimeImmutable;

/**
 * お支払い状況 of a 請求書 as the customer sees it (rule PP-04, labels from the customer's side — its 買掛 — user 2026-12-11): 請求金額 = 合計御買上金額 of the invoice (the 入金 record's
 * 請求金額 when there is one, SYSTEM_BRAIN APP_21), 入金済 = Σ 入金額小計 of that 入金 (BR-AR-04). Past the 支払期限
 * (PaymentTerms::dueOn, the customer's 回収予定) an unpaid or partly paid invoice is 期限超過.
 */
enum PaymentState: string
{
    case Unpaid = 'unpaid';
    case Partial = 'partial';
    case Overdue = 'overdue';
    case Paid = 'paid';
    case NothingDue = 'nothing_due';

    public static function of(int $billed, int $settled, ?DateTimeImmutable $dueOn, DateTimeImmutable $today): self
    {
        if ($billed <= 0) {
            return self::NothingDue;
        }
        if ($settled >= $billed) {
            return self::Paid;
        }
        if ($dueOn !== null && $dueOn < $today->setTime(0, 0)) {
            return self::Overdue;
        }

        return $settled > 0 ? self::Partial : self::Unpaid;
    }

    public function label(): string
    {
        return match ($this) {
            self::Unpaid => '未払い',
            self::Partial => '一部支払済',
            self::Overdue => '期限超過',
            self::Paid => '支払済',
            self::NothingDue => '請求なし',
        };
    }

    /** Colour role of the badge (partner portal CSS: is-<tone>). */
    public function tone(): string
    {
        return match ($this) {
            self::Unpaid => 'warning',
            self::Partial => 'info',
            self::Overdue => 'danger',
            self::Paid, self::NothingDue => 'success',
        };
    }

    public function isOutstanding(): bool
    {
        return $this === self::Unpaid || $this === self::Partial || $this === self::Overdue;
    }
}
