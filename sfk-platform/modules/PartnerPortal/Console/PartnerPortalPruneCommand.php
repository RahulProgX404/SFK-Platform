<?php

declare(strict_types=1);

namespace Modules\PartnerPortal\Console;

use Illuminate\Console\Command;
use Modules\PartnerPortal\Models\PartnerAccessLog;
use Modules\PartnerPortal\Models\PartnerNotification;

/** Nightly: read 通知 after 180 days, every 通知 and the access log after a year (as Core's 通知, docs/notifications.md). */
final class PartnerPortalPruneCommand extends Command
{
    protected $signature = 'partner-portal:prune';

    protected $description = '取引先ポータル: 古い通知とアクセスログを削除します';

    public function handle(): int
    {
        $notifications = PartnerNotification::query()->whereNotNull('read_at')->where('read_at', '<', now()->subDays(180))->delete()
            + PartnerNotification::query()->where('created_at', '<', now()->subYear())->delete();
        $logs = PartnerAccessLog::query()->where('created_at', '<', now()->subYear())->delete();
        $this->components->info('通知 '.$notifications.'件、アクセスログ '.$logs.'件を削除しました');

        return self::SUCCESS;
    }
}
