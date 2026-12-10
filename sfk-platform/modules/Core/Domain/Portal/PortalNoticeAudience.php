<?php

declare(strict_types=1);

namespace Modules\Core\Domain\Portal;

/**
 * Who a お知らせ of 共通管理 → お知らせ is for (user, 2026-12-10): 社内 (the staff's /portal), 取引先 (the 取引先ポータル's
 * お知らせ, /partner/notices) or 全員 (both).
 */
enum PortalNoticeAudience: string
{
    case Company = 'company';
    case Partners = 'partners';
    case Everyone = 'everyone';

    public function label(): string
    {
        return match ($this) {
            self::Company => '社内',
            self::Partners => '取引先',
            self::Everyone => '全員',
        };
    }

    /** Shown on the staff's /portal. */
    public function forStaff(): bool
    {
        return $this !== self::Partners;
    }

    /** Shown on the 取引先ポータル. */
    public function forPartners(): bool
    {
        return $this !== self::Company;
    }

    /** @return list<string> the values shown to the staff */
    public static function staffValues(): array
    {
        return [self::Company->value, self::Everyone->value];
    }

    /** @return list<string> the values shown to the 取引先 */
    public static function partnerValues(): array
    {
        return [self::Partners->value, self::Everyone->value];
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        $options = [];
        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }
}
