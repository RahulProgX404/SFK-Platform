<?php

declare(strict_types=1);

namespace Modules\Core\Console;

use Illuminate\Console\Command;
use Modules\Core\Application\Portal\PortalNoticePublisher;

/** The 通知 of the お知らせ whose 掲載開始 has come since they were saved (PortalNoticePublisher), every five minutes. */
final class PublishPortalNoticesCommand extends Command
{
    protected $signature = 'core:portal-notices';

    protected $description = 'Send the notifications of the notices whose publication time has come';

    public function handle(PortalNoticePublisher $publisher): int
    {
        $this->line('published: '.$publisher->publishDue());

        return self::SUCCESS;
    }
}
