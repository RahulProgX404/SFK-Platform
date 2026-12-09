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

    // Lists of the portal: rows per page; how far back the 取引明細 / 買掛 months go.
    'page_size' => 30,
    'statement_months' => 24,

    // How often an open portal page asks its pulse (seconds): new messages and 通知 without reloading.
    'pulse_seconds' => 8,

];
