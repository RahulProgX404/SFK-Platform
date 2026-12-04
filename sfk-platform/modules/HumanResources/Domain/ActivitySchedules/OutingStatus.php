<?php

declare(strict_types=1);

namespace Modules\HumanResources\Domain\ActivitySchedules;

/**
 * Where a person of the 行先掲示板 is (user 2026-12-03), from the outing and the time now: 帰社済 once marked back,
 * 外出予定 before the departure, 外出中 after it, 戻り予定超過 when the return (戻り日付 + 戻り予定) has passed without 帰社.
 */
enum OutingStatus: string
{
    case Planned = 'planned';
    case Out = 'out';
    case Overdue = 'overdue';
    case Returned = 'returned';

    /**
     * @param  string  $leaves  Y-m-d of the outing
     * @param  string|null  $departs  HH:MM
     * @param  string  $comesBack  Y-m-d of 戻り日付
     * @param  string|null  $returns  HH:MM of 戻り予定
     * @param  string  $today  Y-m-d
     * @param  string  $now  HH:MM
     */
    public static function of(string $leaves, ?string $departs, string $comesBack, ?string $returns, bool $returned, string $today, string $now): self
    {
        if ($returned) {
            return self::Returned;
        }
        if ($leaves > $today || ($leaves === $today && $departs !== null && $departs > $now)) {
            return self::Planned;
        }
        if ($comesBack < $today || ($comesBack === $today && $returns !== null && $returns < $now)) {
            return self::Overdue;
        }

        return self::Out;
    }

    public function label(): string
    {
        return match ($this) {
            self::Planned => '外出予定',
            self::Out => '外出中',
            self::Overdue => '戻り予定超過',
            self::Returned => '帰社済',
        };
    }

    /** colour of its chip (the theme's sfk-tone-*) */
    public function tone(): string
    {
        return match ($this) {
            self::Planned => 'slate',
            self::Out => 'blue',
            self::Overdue => 'red',
            self::Returned => 'green',
        };
    }

    /** whether 帰社 can still be marked */
    public function isAway(): bool
    {
        return $this === self::Out || $this === self::Overdue;
    }
}
