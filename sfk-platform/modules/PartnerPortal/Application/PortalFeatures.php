<?php

declare(strict_types=1);

namespace Modules\PartnerPortal\Application;

/**
 * Parts of the 取引先ポータル switched on or off (rule PP-13, user 2026-12-11).
 */
final class PortalFeatures
{
    /**
     * 注文状況 (the customers' orders and their steps) is hidden for now (partner-portal.orders_enabled): no menu, its
     * pages answer 404, no 注文状況 通知 is sent and the ones already sent are not listed.
     */
    public static function ordersShown(): bool
    {
        return (bool) config('partner-portal.orders_enabled', false);
    }

    /**
     * The payments of the 請求書 are hidden for now (partner-portal.invoice_payments_enabled, user 2026-12-11): the
     * list's お支払済額, 残額, 支払期限, お支払い状況 columns and 未払い / 支払済 tabs, the same on a 請求書's page (with its
     * お支払い履歴) and the last three columns of the CSV. The 請求書's own figures stay.
     */
    public static function invoicePaymentsShown(): bool
    {
        return (bool) config('partner-portal.invoice_payments_enabled', false);
    }
}
