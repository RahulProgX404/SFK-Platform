<?php

declare(strict_types=1);

namespace Modules\PartnerPortal\Domain;

/** Who a お知らせ of the partner portal is for (rule PP-06). */
enum NoticeAudience: string
{
    case All = 'all';
    case Customers = 'customers';
    case Suppliers = 'suppliers';
    case Partner = 'partner';

    public function label(): string
    {
        return match ($this) {
            self::All => 'すべての取引先',
            self::Customers => '得意先のみ',
            self::Suppliers => '仕入先のみ',
            self::Partner => '特定の取引先',
        };
    }

    /** Whether a partner with these roles (and id) is in the audience. */
    public function includes(bool $isCustomer, bool $isSupplier, int $partnerId, ?int $noticePartnerId): bool
    {
        return match ($this) {
            self::All => true,
            self::Customers => $isCustomer,
            self::Suppliers => $isSupplier,
            self::Partner => $noticePartnerId === $partnerId,
        };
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
