<?php

declare(strict_types=1);

namespace Modules\Core\Application\Portal;

use App\Models\User;
use Closure;
use Modules\Core\Application\Notifications\Notice;
use Modules\Core\Application\Notifications\Notifier;
use Modules\Core\Models\PortalNotice;

/**
 * The 通知 of a お知らせ (user, 2026-12-10): once its 掲載開始 has come — when an administrator saves it, or by
 * `core:portal-notices` every five minutes for a later date — the people of its 公開先 are told once (`notified_at`):
 * 社内 / 全員 every employee who may sign in (bell + e-mail by 通知設定, kind NOTIFICATION; not its writer), 取引先 /
 * 全員 the people of the 取引先 through the modules that registered with alsoTell() (the 取引先ポータル).
 */
final class PortalNoticePublisher
{
    public const NOTIFICATION = 'core.portal-notice';

    /** @var list<Closure(PortalNotice): void> */
    private static array $others = [];

    public function __construct(private readonly Notifier $notifier) {}

    /** A module that tells its own people (e.g. the 取引先ポータル's accounts) when a notice is published. */
    public static function alsoTell(Closure $tell): void
    {
        self::$others[] = $tell;
    }

    public function publish(PortalNotice $notice): void
    {
        if ($notice->notified_at !== null || ! $notice->isVisibleAt(now())) {
            return;
        }

        // marked first: a second save (or the scheduler) never tells twice
        $notice->forceFill(['notified_at' => now()])->saveQuietly();

        if ($notice->audience->forStaff()) {
            $this->notifier->send(
                Notice::make(self::NOTIFICATION)
                    ->title(self::title($notice))
                    ->url(route('core.portal'))
                    ->openLabel('お知らせを開く')
                    ->once('portal-notice:'.$notice->id),
                User::query()->orderBy('id')->get(),
                $notice->creator,
            );
        }

        foreach (self::$others as $tell) {
            $tell($notice);
        }
    }

    /** Notices whose 掲載開始 came since they were saved. */
    public function publishDue(): int
    {
        $count = 0;
        PortalNotice::query()
            ->whereNull('notified_at')
            ->where('published_at', '<=', now())
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->orderBy('id')
            ->each(function (PortalNotice $notice) use (&$count): void {
                $this->publish($notice);
                $count++;
            });

        return $count;
    }

    public static function title(PortalNotice $notice): string
    {
        return ($notice->is_important ? '【重要】' : '').'お知らせ: '.$notice->title;
    }
}
