<?php

declare(strict_types=1);

namespace Modules\HumanResources\Domain\ActivitySchedules;

/**
 * Where a person is on the 行先掲示板's whiteboard (user 2026-12-04): one status per person and day, as the magnets of
 * the office whiteboard — 外出中 / 戻り予定超過 (an outing running now), 休暇 (16. 申請管理 of the day: only a coarse
 * label, never the category or the reason), 外出予定 (an outing later that day), 在社, or nothing on another day than
 * today (no one can be 在社 on a day that is not now).
 */
enum Presence: string
{
    case Out = 'out';
    case Overdue = 'overdue';
    case Leave = 'leave';
    case Planned = 'planned';
    case In = 'in';
    case Unknown = 'unknown';

    /** 休暇・勤怠 of the day, coarse (no 有給 / 欠勤): 午前休, 午後休, 遅刻, 早退 or 休暇. */
    public static function leaveLabel(string $requestType, ?string $category): string
    {
        $category = (string) $category;

        return match (true) {
            str_contains($category, '午前') => '午前休',
            str_contains($category, '午後') => '午後休',
            $requestType === '遅刻申請' || str_starts_with($category, '遅刻') => '遅刻',
            $requestType === '早退申請' || str_starts_with($category, '早退') => '早退',
            default => '休暇',
        };
    }

    /** The status of an outing of the day as the whiteboard shows it (帰社済: back in the company). */
    public static function ofOuting(OutingStatus $status): self
    {
        return match ($status) {
            OutingStatus::Out => self::Out,
            OutingStatus::Overdue => self::Overdue,
            OutingStatus::Planned => self::Planned,
            OutingStatus::Returned => self::In,
        };
    }

    /** Which status wins when a person has several entries on the day (an outing running now first). */
    public function rank(): int
    {
        return match ($this) {
            self::Overdue => 0,
            self::Out => 1,
            self::Leave => 2,
            self::Planned => 3,
            self::In => 4,
            self::Unknown => 5,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Out => '外出中',
            self::Overdue => '戻り予定超過',
            self::Leave => '休暇',
            self::Planned => '外出予定',
            self::In => '在社',
            self::Unknown => '',
        };
    }

    /** colour of its chip and card (the theme's sfk-tone-*) */
    public function tone(): string
    {
        return match ($this) {
            self::Out => 'blue',
            self::Overdue => 'red',
            self::Leave => 'amber',
            self::Planned => 'slate',
            self::In => 'green',
            self::Unknown => 'slate',
        };
    }

    /** The filter chip the person counts under (外出予定 people are still in the company). */
    public function group(): string
    {
        return match ($this) {
            self::Out, self::Overdue => 'out',
            self::Leave => 'leave',
            self::In, self::Planned => 'in',
            self::Unknown => 'none',
        };
    }
}
