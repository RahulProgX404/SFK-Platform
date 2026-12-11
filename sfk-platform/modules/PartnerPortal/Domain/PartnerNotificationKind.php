<?php

declare(strict_types=1);

namespace Modules\PartnerPortal\Domain;

/**
 * 通知 of the partner portal (rule PP-07): what a partner's people are told — in the portal's bell and, when the
 * account keeps メール通知 on, by e-mail. Billing kinds go only to accounts with 請求・支払情報を表示.
 */
enum PartnerNotificationKind: string
{
    case Message = 'message';
    case DeliveryNote = 'delivery_note';
    case Invoice = 'invoice';
    case OrderStatus = 'order_status';
    case Receipt = 'receipt';
    case Payment = 'payment';
    case Notice = 'notice';

    public function label(): string
    {
        return match ($this) {
            self::Message => 'メッセージ',
            self::DeliveryNote => '納品書',
            self::Invoice => '請求書',
            self::OrderStatus => '注文状況',
            self::Receipt => 'お支払いの確認',
            self::Payment => 'ご入金',
            self::Notice => 'お知らせ',
        };
    }

    /** Only for accounts that see 請求・支払 (PartnerAccount::can_view_billing). */
    public function isBilling(): bool
    {
        return $this === self::Invoice || $this === self::Receipt || $this === self::Payment;
    }
}
