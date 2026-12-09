<?php

declare(strict_types=1);

namespace Modules\PartnerPortal\Application;

use Modules\PartnerPortal\Models\PartnerAccessLog;
use Modules\PartnerPortal\Models\PartnerAccount;

/** Writes the access log of the portal (rule PP-08) after the response, so a download never waits for it. */
final class AccessLog
{
    public static function record(PartnerAccount $account, string $action, ?string $subject = null): void
    {
        $data = [
            'partner_id' => $account->partner_id,
            'partner_account_id' => $account->id,
            'action' => $action,
            'subject' => $subject === null ? null : mb_substr($subject, 0, 160),
            'ip' => request()->ip(),
        ];

        defer(fn () => PartnerAccessLog::query()->create($data));
    }
}
