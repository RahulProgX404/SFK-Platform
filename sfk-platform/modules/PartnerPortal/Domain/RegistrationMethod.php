<?php

declare(strict_types=1);

namespace Modules\PartnerPortal\Domain;

/**
 * How a 取引先ポータル account came to be (rule PP-14): made by an administrator, or registered by the 取引先 itself with
 * a recent 請求書. Payment and Code are no longer offered (user 2026-12-12) and stay only to name accounts registered
 * that way on 2026-12-11.
 */
enum RegistrationMethod: string
{
    case Invoice = 'invoice';
    case Payment = 'payment';
    case Code = 'code';

    public function label(): string
    {
        return match ($this) {
            self::Invoice => '請求書で登録',
            self::Payment => 'お支払いで登録',
            self::Code => '初回ログインコードで登録',
        };
    }
}
