<?php

declare(strict_types=1);

namespace Modules\PartnerPortal\Console;

use Illuminate\Console\Command;
use Modules\PartnerPortal\Application\NoticePublisher;
use Modules\PartnerPortal\Application\PortalEvents;

/**
 * Every few minutes (scheduler): お知らせ whose 掲載開始 came, 入金確認 and お支払い of portal 取引先 (PortalEvents::scan).
 */
final class PartnerPortalNotifyCommand extends Command
{
    protected $signature = 'partner-portal:notify';

    protected $description = '取引先ポータル: 掲載開始になったお知らせ・入金確認・お支払いを通知します';

    public function handle(NoticePublisher $notices, PortalEvents $events): int
    {
        $told = $notices->publishDue() + $events->scan();
        $this->components->info('通知: '.$told.'件');

        return self::SUCCESS;
    }
}
