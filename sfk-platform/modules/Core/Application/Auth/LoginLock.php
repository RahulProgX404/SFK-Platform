<?php

declare(strict_types=1);

namespace Modules\Core\Application\Auth;

use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Modules\Core\Application\Cache\ReferenceCache;
use Modules\Core\Application\Notifications\Notice;
use Modules\Core\Application\Notifications\Notifier;

/**
 * ログインのロック (user, 2026-12-09): an account whose password is typed wrong 3 times in a row is locked — it cannot
 * sign in, not even with the right password, until an administrator unlocks it on its page (ユーザー管理 for 管理者 /
 * 従業員, 01. 取引先マスタ for the accounts of the 取引先ポータル). A successful sign-in starts the count again.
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

    public const LOCKED = 'パスワードを3回続けて間違えたため、このアカウントはロックされています。管理者にロックの解除を依頼してください。';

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
        return $account->getAttribute('locked_at') !== null;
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
        $query->clone()->increment('failed_login_attempts');
        $count = (int) $query->clone()->value('failed_login_attempts');
        $account->setAttribute('failed_login_attempts', $count);
        $account->syncOriginalAttribute('failed_login_attempts');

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

        return $locked;
    }

    /** A successful sign-in: the count starts again. */
    public static function recordSuccess(Model $account): void
    {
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
    public static function tellAdministrators(string $who, ?string $url, int $max = self::MAX_FAILURES): void
    {
        $notifier = app(Notifier::class);
        $notifier->send(
            Notice::make(self::NOTIFICATION)
                ->title($who.' のログインがロックされました')
                ->body('パスワードを'.$max.'回続けて間違えました。本人に確認のうえ、ロックを解除してください。')
                ->url($url)
                ->openLabel('ロックを解除する'),
            $notifier->administrators(),
        );
    }

    /** The lock of a 管理者 / 従業員: told to the administrators with a link to the user's page. */
    public static function tellAboutUser(User $user): void
    {
        self::tellAdministrators($user->name, self::$userUrl !== null ? (self::$userUrl)($user) : null);
    }
}
