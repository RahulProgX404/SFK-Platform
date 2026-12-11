<?php

declare(strict_types=1);

namespace Modules\PartnerPortal\Domain;

/**
 * How a 取引先ポータル account came to be (rule PP-14): made by an administrator, or registered by the 取引先 itself with
 * what proves it is that 取引先 — a recent 請求書 (得意先), a recent payment of the company (仕入先) or a 初回ログインコード
 * an administrator issued (new 取引先).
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

    /** The first registration of a 取引先 only: later people get a 初回ログインコード or an administrator's account. */
    public function onlyFirstAccount(): bool
    {
        return $this !== self::Code;
    }
}
