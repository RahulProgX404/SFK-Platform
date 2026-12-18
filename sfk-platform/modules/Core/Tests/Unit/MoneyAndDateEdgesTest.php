<?php

/*
 * The edges of the money and date rules (BR-TX-01..07, BR-AR-01, BR-SA-10): zero, negative (credit notes, 返品),
 * huge and wrong amounts, the closing day itself, month and year ends, leap years and the time zone.
 */

use Carbon\CarbonImmutable;
use Modules\Core\Domain\Billing\BillingCycle;
use Modules\Core\Domain\Billing\ClosingDay;
use Modules\Core\Domain\Calendar\YearMonth;
use Modules\Core\Domain\Money\RoundingMode;
use Modules\Core\Domain\Money\Yen;
use Modules\Core\Domain\Tax\TaxRate;

it('rounds zero and half a yen either side of zero like the legacy ROUND', function () {
    foreach (RoundingMode::cases() as $mode) {
        expect(Yen::round(0, $mode))->toBe(0)->and(Yen::round('0.000', $mode))->toBe(0)->and(Yen::round('-0', $mode))->toBe(0);
    }
    expect(Yen::round('0.5', RoundingMode::HalfUp))->toBe(1)
        ->and(Yen::round('-0.5', RoundingMode::HalfUp))->toBe(-1)
        ->and(Yen::round('-0.4', RoundingMode::HalfUp))->toBe(0)
        ->and(Yen::round('-0.0001', RoundingMode::RoundUp))->toBe(-1)
        ->and(Yen::round('0.0001', RoundingMode::Truncate))->toBe(0);
});

it('keeps exact yen up to the largest whole amount and refuses anything larger instead of capping it', function () {
    expect(Yen::round((string) PHP_INT_MAX, RoundingMode::Truncate))->toBe(PHP_INT_MAX)
        // 10,000,000,000 枚 × ¥1,000,000,000,000 — a mistyped quantity must fail, never become another amount
        ->and(fn () => Yen::round(Yen::multiply('10000000000', '1000000000000'), RoundingMode::Truncate))->toThrow(OverflowException::class)
        ->and(fn () => Yen::round('9223372036854775807.5', RoundingMode::RoundUp))->toThrow(OverflowException::class);
});

it('refuses a division by zero and amounts that are not plain decimals', function () {
    expect(fn () => Yen::divide(1000, 0))->toThrow(InvalidArgumentException::class)
        ->and(fn () => Yen::divide(1000, '0.000'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => Yen::round('', RoundingMode::Truncate))->toThrow(InvalidArgumentException::class)
        ->and(fn () => Yen::round('1e3', RoundingMode::Truncate))->toThrow(InvalidArgumentException::class)
        ->and(fn () => Yen::round('¥1000', RoundingMode::Truncate))->toThrow(InvalidArgumentException::class)
        ->and(fn () => Yen::multiply('１０００', 1))->toThrow(InvalidArgumentException::class);
});

it('computes no tax on zero and the mirrored tax on a credit (negative) amount', function () {
    expect(TaxRate::Standard->taxOn(0, RoundingMode::RoundUp))->toBe(0)
        ->and(TaxRate::Standard->taxIncludedIn(0, RoundingMode::RoundUp))->toBe(0)
        ->and(TaxRate::Standard->taxOn(-12345, RoundingMode::Truncate))->toBe(-1234)
        ->and(TaxRate::Standard->taxOn(-12345, RoundingMode::HalfUp))->toBe(-1235)
        ->and(TaxRate::Reduced->taxIncludedIn(-10800, RoundingMode::Truncate))->toBe(-800)
        // ¥1 incl. 10%: 0.0909… — truncated to nothing, rounded up to ¥1
        ->and(TaxRate::Standard->taxIncludedIn(1, RoundingMode::Truncate))->toBe(0)
        ->and(TaxRate::Standard->taxIncludedIn(1, RoundingMode::RoundUp))->toBe(1)
        ->and(fn () => TaxRate::fromLabel('5%'))->toThrow(ValueError::class);
});

it('puts the closing day itself in its month and the next day in the next, across the year end (BR-AR-01)', function () {
    $month = fn (string $date, ?ClosingDay $day): string => BillingCycle::monthFor(CarbonImmutable::parse($date), $day)->key();

    expect($month('2026-09-20', ClosingDay::Day20))->toBe('2026-09')
        ->and($month('2026-09-21', ClosingDay::Day20))->toBe('2026-10')
        ->and($month('2026-12-21', ClosingDay::Day20))->toBe('2027-01')
        ->and($month('2026-12-31', ClosingDay::Day25))->toBe('2027-01')
        ->and($month('2026-12-31', ClosingDay::EndOfMonth))->toBe('2026-12')
        ->and($month('2026-12-31', ClosingDay::AdHoc))->toBe('2026-12')
        ->and($month('2026-12-31', null))->toBe('2026-12')
        ->and($month('2026-01-05', ClosingDay::Day5))->toBe('2026-01')
        ->and($month('2026-01-06', ClosingDay::Day5))->toBe('2026-02');
});

it('closes 末日 on the last day of February, leap years included', function () {
    expect(BillingCycle::closingDateOf(YearMonth::of(2026, 2), ClosingDay::EndOfMonth)->toDateString())->toBe('2026-02-28')
        ->and(BillingCycle::closingDateOf(YearMonth::of(2028, 2), ClosingDay::EndOfMonth)->toDateString())->toBe('2028-02-29')
        ->and(BillingCycle::closingDateOf(YearMonth::of(2026, 2), ClosingDay::Day25)->toDateString())->toBe('2026-02-25')
        // 末日 invoices of 3/31 and of 1/15 date the end of the month before — never "February 31st", never this year
        ->and(BillingCycle::defaultInvoiceDate(ClosingDay::EndOfMonth, CarbonImmutable::parse('2026-03-31'))->toDateString())->toBe('2026-02-28')
        ->and(BillingCycle::defaultInvoiceDate(ClosingDay::EndOfMonth, CarbonImmutable::parse('2026-01-15'))->toDateString())->toBe('2025-12-31');
});

it('runs on Japanese time: just after midnight in Tokyo is already the next day, and the next 月度', function () {
    expect(config('app.timezone'))->toBe('Asia/Tokyo');

    // 2026-09-20 15:30 UTC is 2026-09-21 00:30 in Tokyo: past the 20日 closing
    $this->travelTo(CarbonImmutable::parse('2026-09-20 15:30:00', 'UTC'));

    expect(now()->toDateString())->toBe('2026-09-21')
        ->and(BillingCycle::monthFor(now(), ClosingDay::Day20)->key())->toBe('2026-10')
        ->and(BillingCycle::defaultInvoiceDate(ClosingDay::Day20, now())->toDateString())->toBe('2026-09-20');
});
