<?php

declare(strict_types=1);

namespace Modules\Core\Console;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Notifications\DatabaseNotification;
use Modules\Core\Application\Notifications\UnreadNotificationCount;

/**
 * Keeps the bell short: deletes read 通知 after 180 days and every 通知 after a year (scheduled daily by Core).
 */
final class PruneNotificationsCommand extends Command
{
    public const READ_DAYS = 180;

    public const ALL_DAYS = 365;

    protected $signature = 'core:notifications-prune';

    protected $description = 'Delete old notifications';

    public function handle(): int
    {
        $old = fn () => DatabaseNotification::query()
            ->where(fn ($query) => $query
                ->where('read_at', '<', now()->subDays(self::READ_DAYS))
                ->orWhere('created_at', '<', now()->subDays(self::ALL_DAYS)));

        // the users whose bell changes (a deleted unread 通知 lowers its count; UnreadNotificationCount)
        $users = $old()->where('notifiable_type', (new User)->getMorphClass())->distinct()->pluck('notifiable_id');
        $deleted = $old()->delete();
        foreach ($users as $userId) {
            UnreadNotificationCount::changed((int) $userId);
        }

        $this->line("{$deleted} notifications deleted.");

        return self::SUCCESS;
    }
}
