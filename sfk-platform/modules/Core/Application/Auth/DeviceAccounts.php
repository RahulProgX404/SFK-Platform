<?php

declare(strict_types=1);

namespace Modules\Core\Application\Auth;

use App\Models\User;
use Illuminate\Http\Request;
use Modules\Core\Domain\Auth\LoginId;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * The accounts kept signed in on this device (user, 2026-12-03: 「ログインしたままにする」 must let アカウントの切り替え go
 * back to that account without its password, like the multi-account switch of a mail service).
 *
 * Each account signed in with ログインしたままにする is written into one cookie of the browser — encrypted by the app
 * (EncryptCookies), HTTP only, the life of Laravel's remember-me cookie — as its user id, its remember token (the
 * credential of Laravel's own 「ログインしたままにする」 cookie) and a digest of its password hash. Switching to such an
 * account checks all of it against the database (allows()): the token must still be the account's (ログアウト anywhere
 * changes it), the password unchanged (a change or an administrator's reset ends it), the account still on the
 * employee login (管理者 / 従業員, never スーパー管理者) and its 在籍状況 still one that signs in. So the account is proved
 * by its own server-checked credential — never by a user id the page sends.
 *
 * Removed: an account signed in again without ログインしたままにする, one whose check failed, and every account at
 * ログアウト (this device is left).
 */
final class DeviceAccounts
{
    public const COOKIE = 'sfk_device_accounts';

    /** Accounts kept at most (the cookie stays well under 4 KB). */
    public const MAX = 10;

    /** As long as Laravel's remember-me cookie (SessionGuard::$rememberDuration). */
    private const MINUTES = 576000;

    /**
     * The entries of the cookie, checked for shape only.
     *
     * @return list<array{id: int, token: string, digest: string}>
     */
    public static function entries(Request $request): array
    {
        $raw = $request->cookie(self::COOKIE);
        $data = is_string($raw) ? json_decode($raw, true) : null;
        if (! is_array($data)) {
            return [];
        }

        $entries = [];
        foreach (array_slice($data, 0, self::MAX) as $entry) {
            if (is_array($entry) && is_int($entry['id'] ?? null) && is_string($entry['token'] ?? null) && is_string($entry['digest'] ?? null)
                && $entry['token'] !== '' && $entry['digest'] !== '') {
                $entries[] = ['id' => $entry['id'], 'token' => $entry['token'], 'digest' => $entry['digest']];
            }
        }

        return $entries;
    }

    /** Keeps the signed-in account (call after the guard signed it in with ログインしたままにする). */
    public static function keep(Request $request, User $user): Cookie
    {
        $entries = array_values(array_filter(self::entries($request), fn (array $entry): bool => $entry['id'] !== $user->id));
        $token = (string) $user->getRememberToken();
        if ($token !== '') {
            array_unshift($entries, ['id' => (int) $user->id, 'token' => $token, 'digest' => self::digest($user)]);
        }

        return self::cookie(array_slice($entries, 0, self::MAX));
    }

    /** No longer keeps the account. */
    public static function forget(Request $request, int $userId): Cookie
    {
        return self::cookie(array_values(array_filter(self::entries($request), fn (array $entry): bool => $entry['id'] !== $userId)));
    }

    /** No account is kept any more (ログアウト). */
    public static function clear(): Cookie
    {
        return cookie()->forget(self::COOKIE);
    }

    /** Whether this device may switch to the account without its password (everything checked against the database). */
    public static function allows(Request $request, User $user): bool
    {
        foreach (self::entries($request) as $entry) {
            if ($entry['id'] === $user->id) {
                return self::valid($entry, $user);
            }
        }

        return false;
    }

    /**
     * ログインIDs of the accounts this device may switch to without a password (one query; the signed-in user left out).
     *
     * @return list<string>
     */
    public static function logins(Request $request, ?User $except = null): array
    {
        $entries = array_values(array_filter(self::entries($request), fn (array $entry): bool => $entry['id'] !== $except?->id));
        if ($entries === []) {
            return [];
        }

        $users = User::query()->whereKey(array_column($entries, 'id'))->get()->keyBy('id');
        $logins = [];
        foreach ($entries as $entry) {
            $user = $users->get($entry['id']);
            if ($user instanceof User && self::valid($entry, $user)) {
                $logins[] = LoginId::fromEmail($user->email);
            }
        }

        return $logins;
    }

    /** @param  array{id: int, token: string, digest: string}  $entry */
    private static function valid(array $entry, User $user): bool
    {
        $token = (string) $user->getRememberToken();

        return $token !== ''
            && hash_equals($token, $entry['token'])
            && hash_equals(self::digest($user), $entry['digest'])
            && ! $user->isSuperAdmin()
            && $user->employment_status->canSignIn();
    }

    /** A digest of the password hash: changes with the password, tells nothing about it. */
    private static function digest(User $user): string
    {
        return hash_hmac('sha256', (string) $user->getAuthPassword(), (string) config('app.key'));
    }

    /** @param  list<array{id: int, token: string, digest: string}>  $entries */
    private static function cookie(array $entries): Cookie
    {
        if ($entries === []) {
            return self::clear();
        }

        return cookie(self::COOKIE, (string) json_encode($entries), self::MINUTES, '/', null, (bool) config('session.secure'), true, false, 'lax');
    }
}
