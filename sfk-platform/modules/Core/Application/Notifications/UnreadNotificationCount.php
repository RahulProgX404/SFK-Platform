<?php

declare(strict_types=1);

namespace Modules\Core\Application\Notifications;

use App\Models\User;
use Closure;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Core\Application\Cache\ReferenceCache;

/**
 * The number on the bell (unread 通知) from the cache (Redis) — caching pass 2026-12-18, docs/performance.md: every
 * page of every dashboard counted it in the database (one round trip per page, and again when the bell loaded), while
 * it changes only when the user gets, reads or deletes a 通知.
 *
 * Exact, never stale: each user has a version in the cache, changed after the commit of every write to their 通知 (the
 * model events of DatabaseNotification, the bell's own bulk updates — Core NotificationBell — and the nightly prune).
 * A count is kept under the version it was read for, so a count read while a write was being committed is never used
 * after it. Off where the cache store is the database itself (Render: a query instead of a query) or the reference
 * cache is off; then every count is read from the database as before.
 */
final class UnreadNotificationCount
{
    /** How long a count is kept without any change (a safety net: every change makes a new version anyway). */
    private const TTL_HOURS = 24;

    /** How long a user's version is kept; a lost version only means the count is read again once. */
    private const VERSION_DAYS = 30;

    public static function enabled(): bool
    {
        return ReferenceCache::enabled() && config('cache.stores.'.config('cache.default').'.driver') !== 'database';
    }

    /**
     * The user's unread count: from the cache, or read with $count and kept.
     *
     * @param  Closure(): int  $count  the query of the count (the bell's own)
     */
    public static function remember(int $userId, Closure $count): int
    {
        if (! self::enabled()) {
            return $count();
        }

        // the version first: a count read now belongs to it, even if a write commits while it is being read
        $key = 'core:bell-unread:'.$userId.':'.self::version($userId);
        $cached = Cache::get($key);
        if (is_int($cached)) {
            return $cached;
        }

        $value = $count();
        Cache::put($key, $value, now()->addHours(self::TTL_HOURS));

        return $value;
    }

    /** The user's 通知 changed: a new version once the write is committed (at once outside a transaction). */
    public static function changed(int $userId): void
    {
        if (! self::enabled()) {
            return;
        }

        DB::afterCommit(fn () => Cache::put(self::versionKey($userId), (string) Str::ulid(), now()->addDays(self::VERSION_DAYS)));
    }

    /** For DatabaseNotification's model events: the 通知 of a user. */
    public static function changedFor(DatabaseNotification $notification): void
    {
        if ($notification->getAttribute('notifiable_type') === (new User)->getMorphClass() && is_numeric($notification->getAttribute('notifiable_id'))) {
            self::changed((int) $notification->getAttribute('notifiable_id'));
        }
    }

    private static function version(int $userId): string
    {
        $version = Cache::get(self::versionKey($userId));

        return is_string($version) ? $version : '0';
    }

    private static function versionKey(int $userId): string
    {
        return 'core:bell-unread-version:'.$userId;
    }
}
