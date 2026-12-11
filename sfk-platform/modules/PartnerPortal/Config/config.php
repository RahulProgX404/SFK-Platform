<?php

/*
| 取引先ポータル module configuration — config('partner-portal.*'). See docs/partner-portal.md.
*/

return [

    // The company as the customers and suppliers know it: the portal's header, e-mails and the PDF of 納品書 / 請求書.
    'company' => [
        'name' => env('PARTNER_PORTAL_COMPANY_NAME', '白石封筒'),
        'postal_code' => env('PARTNER_PORTAL_COMPANY_POSTAL_CODE'),
        'address' => env('PARTNER_PORTAL_COMPANY_ADDRESS'),
        'phone' => env('PARTNER_PORTAL_COMPANY_PHONE'),
        'fax' => env('PARTNER_PORTAL_COMPANY_FAX'),
    ],

    // Files of the message chat: at most this many KB, of these kinds (no programs).
    'attachments' => [
        'max_kb' => (int) env('PARTNER_PORTAL_ATTACHMENT_MAX_KB', 20480),
        'extensions' => ['pdf', 'png', 'jpg', 'jpeg', 'gif', 'webp', 'heic', 'xlsx', 'xls', 'csv', 'docx', 'doc', 'pptx', 'txt', 'zip', 'ai', 'eps', 'psd'],
    ],

    // 注文状況 (the customers' orders and their steps): hidden for now (user 2026-12-11) — no menu, the pages answer 404,
    // and no 注文状況 通知 is sent. Set PARTNER_PORTAL_ORDERS=true to show it again.
    'orders_enabled' => (bool) env('PARTNER_PORTAL_ORDERS', false),

    // The payments of the 請求書 — the list's お支払済額, 残額, 支払期限, お支払い状況 columns and 未払い / 支払済 tabs, the
    // same on a 請求書's page with its お支払い履歴, and those CSV columns: hidden for now (user 2026-12-11). Set PARTNER_PORTAL_INVOICE_PAYMENTS=true to show them again.
    'invoice_payments_enabled' => (bool) env('PARTNER_PORTAL_INVOICE_PAYMENTS', false),

    // Lists of the portal: rows per page; how far back the 売掛 months of a supplier go.
    'page_size' => 30,
    'statement_months' => 24,

    // How often an open portal page asks its pulse (seconds): new messages and 通知 without reloading.
    'pulse_seconds' => 8,

];
