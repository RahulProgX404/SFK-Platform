<?php

/* TrimmedNumber: numbers like the legacy apps show them (AppFormat::number, UnitPrice::format, the save checks). */

use Modules\Core\Domain\Numbers\TrimmedNumber;

it('drops trailing zeros and the point, keeping thousands separators', function () {
    expect(TrimmedNumber::format(1234.5, 4))->toBe('1,234.5')
        ->and(TrimmedNumber::format(12.0, 2))->toBe('12')
        ->and(TrimmedNumber::format(1000, 4))->toBe('1,000')
        ->and(TrimmedNumber::format(0.35, 4))->toBe('0.35')
        ->and(TrimmedNumber::format(-2.50, 1))->toBe('-2.5')
        ->and(TrimmedNumber::format(2.345678, 4))->toBe('2.3457')
        ->and(TrimmedNumber::format(1234567.25, 4, ''))->toBe('1234567.25');
});

it('drops the trailing zeros of a stored decimal, never the zeros of a whole number', function () {
    expect(TrimmedNumber::decimal('800.0000'))->toBe('800')
        ->and(TrimmedNumber::decimal('1.5000'))->toBe('1.5')
        ->and(TrimmedNumber::decimal('100'))->toBe('100')
        ->and(TrimmedNumber::decimal('-2.50'))->toBe('-2.5');
});
