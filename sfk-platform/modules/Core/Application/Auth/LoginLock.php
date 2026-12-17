<?php

declare(strict_types=1);

namespace Modules\Core\Application\Auth;

use App\Models\User;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Application\Audit\SecurityLog;
use Modules\Core\Application\Cache\ReferenceCache;
use Modules\Core\Application\Notifications\Notice;
use Modules\Core\Application\Notifications\Notifier;

/**
 * ログインのロック (user, 2026-12-09): an account whose password is typed wrong 3 times in a row is locked — it cannot
 * sign in, not even with the right password. A 管理者 / 従業員 account is locked for USER_LOCK_MINUTES (user
 * 2026-12-17, security review S-09: the account list of the login is public, so a lock until an administrator acts let
 * anyone lock every employee out); an administrator may lift it sooner on the user's page (ユーザー管理). An account
 * of the 取引先ポータル stays locked until an administrator unlocks it (01. 取引先マスタ). A successful sign-in starts
 * the count again; so does the first wrong password after a lock ran out.
 *
 * Works on any model with the columns `failed_login_attempts` and `locked_at` (users, partner_accounts). The writes are
 * single UPDATE statements without model events: a wrong password changes no cache (the reference cache is bumped only
 * when a user is locked or unlocked, so ユーザー管理 sees it). スーパー管理者 are not locked (their e-mail login keeps the
 * waiting time of the rate limit), so the system always has someone who can unlock.
 *
 * The 取引先ポータル allows 5 wrong passwords (user 2026-12-15, PortalAuthController::MAX_FAILURES): the counting methods
 * take the limit of their login; without it, MAX_FAILURES.
 */
final class LoginLock
{
    public const MAX_FAILURES = 3;

    public const NOTIFICATION = 'core.login.locked';

    /** How long a 管理者 / 従業員 account stays locked (accounts of the 取引先ポータル: until unlocked). */
    public const USER_LOCK_MINUTES = 15;

    public const LOCKED = 'パスワードを3回続けて間違えたため、このアカウントは15分間ロックされています。時間をおいてからログインし直すか、急ぐ場合は管理者にロックの解除を依頼してください。';

    public const LAST_TRY = 'あと1回間違えるとアカウントがロックされます。';

    /** @var (Closure(User): ?string)|null the page of a user (ユーザー管理, registered by Settings) */
    private static ?Closure $userUrl = null;

    /** @param  Closure(User): ?string  $url */
    public static function userUrlUsing(Closure $url): void
    {
        self::$userUrl = $url;
    }

    public static function isLocked(Model $account): bool
    {
        $lockedAt = $account->getAttribute('locked_at');
        if (! $lockedAt instanceof CarbonInterface) {
            return $lockedAt !== null;
        }
        $until = self::until($account, $lockedAt);

        return $until === null || $until->isFuture();
    }

    /** When the lock of the account runs out by itself: null while it is not locked, or locked until unlocked. */
    public static function lockedUntil(Model $account): ?CarbonInterface
    {
        $lockedAt = $account->getAttribute('locked_at');

        return $lockedAt instanceof CarbonInterface && self::isLocked($account) ? self::until($account, $lockedAt) : null;
    }

    /** The end of a lock that runs out by itself (管理者 / 従業員); null for a lock until unlocked. */
    private static function until(Model $account, CarbonInterface $lockedAt): ?CarbonInterface
    {
        return $account instanceof User ? $lockedAt->copy()->addMinutes(self::USER_LOCK_MINUTES) : null;
    }

    /** Wrong passwords still allowed before the lock (after this failure). */
    public static function remaining(Model $account, int $max = self::MAX_FAILURES): int
    {
        return max(0, $max - (int) $account->getAttribute('failed_login_attempts'));
    }

    /**
     * A wrong password for the account: counts it and locks the account at the $max-th in a row (the third by default).
     *
     * @return bool whether this failure locked the account
     */
    public static function recordFailure(Model $account, int $max = self::MAX_FAILURES): bool
    {
        $query = $account->newQuery()->whereKey($account->getKey());
        // a lock that ran out: the count starts again (one request clears it: the lock it read)
        $lockedAt = $account->getAttribute('locked_at');
        if ($lockedAt !== null && ! self::isLocked($account)) {
            $query->clone()->where('locked_at', $lockedAt)->update(['failed_login_attempts' => 0, 'locked_at' => null]);
            $account->setAttribute('locked_at', null);
            $account->syncOriginalAttribute('locked_at');
            if ($account instanceof User) {
                ReferenceCache::bump();
            }
        }
        $query->clone()->increment('failed_login_attempts');
        $count = (int) $query->clone()->value('failed_login_attempts');
        $account->setAttribute('failed_login_attempts', $count);
        $account->syncOriginalAttribute('failed_login_attempts');
        SecurityLog::record(SecurityLog::LOGIN_FAILED, ['account' => $account->getTable(), 'account_id' => $account->getKey(), 'in_a_row' => $count]);

        if ($count < $max) {
            return false;
        }

        // one request locks it (two at once: the other finds it locked already)
        $now = now();
        $locked = $query->clone()->whereNull('locked_at')->update(['locked_at' => $now]) === 1;
        $account->setAttribute('locked_at', $now);
        $account->syncOriginalAttribute('locked_at');
        if ($locked && $account instanceof User) {
            ReferenceCache::bump();
        }
        if ($locked) {
            SecurityLog::record(SecurityLog::LOCKED, ['account' => $account->getTable(), 'account_id' => $account->getKey()]);
        }

        return $locked;
    }

    /** A successful sign-in: the count starts again (and a lock that ran out is cleared). */
    public static function recordSuccess(Model $account): void
    {
        if ($account->getAttribute('locked_at') !== null) {
            self::unlock($account);

            return;
        }
        if ((int) $account->getAttribute('failed_login_attempts') === 0) {
            return;
        }
        $account->newQuery()->whereKey($account->getKey())->update(['failed_login_attempts' => 0]);
        $account->setAttribute('failed_login_attempts', 0);
        $account->syncOriginalAttribute('failed_login_attempts');
    }

    /** ロック解除 (administrators, on the account's page). */
    public static function unlock(Model $account): void
    {
        if ($account->getAttribute('locked_at') !== null && self::isLocked($account)) {
            SecurityLog::record(SecurityLog::UNLOCKED, ['account' => $account->getTable(), 'account_id' => $account->getKey()]);
        }
        $account->newQuery()->whereKey($account->getKey())->update(['failed_login_attempts' => 0, 'locked_at' => null]);
        $account->setAttribute('failed_login_attempts', 0);
        $account->setAttribute('locked_at', null);
        $account->syncOriginalAttributes(['failed_login_attempts', 'locked_at']);
        if ($account instanceof User) {
            ReferenceCache::bump();
        }
    }

    /** The message after a wrong password: the plain one, with a warning before the last try. */
    public static function failedMessage(string $message, Model $account, int $max = self::MAX_FAILURES): string
    {
        return self::remaining($account, $max) === 1 ? $message.self::LAST_TRY : $message;
    }

    /** Tells the administrators that an account was locked (bell + e-mail per 通知設定), with a link to unlock it. */
    public static function tellAdministrators(string $who, ?string $url, int $max = self::MAX_FAILURES, ?string $body = null): void
    {
        $notifier = app(Notifier::class);
        $notifier->send(
            Notice::make(self::NOTIFICATION)
                ->title($who.' のログインがロックされました')
                ->body($body ?? 'パスワードを'.$max.'回続けて間違えました。本人に確認のうえ、ロックを解除してください。')
                ->url($url)
                ->openLabel('ロックを解除する'),
            $notifier->administrators(),
        );
    }

    /** The lock of a 管理者 / 従業員: told to the administrators with a link to the user's page. */
    public static function tellAboutUser(User $user): void
    {
        self::tellAdministrators(
            $user->name,
            self::$userUrl !== null ? (self::$userUrl)($user) : null,
            body: 'パスワードを'.self::MAX_FAILURES.'回続けて間違えました。'.self::USER_LOCK_MINUTES.'分後に自動で解除されます。本人からの依頼なら、すぐに解除することもできます。',
        );
    }
}
