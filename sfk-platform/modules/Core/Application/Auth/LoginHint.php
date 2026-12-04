<?php

declare(strict_types=1);

namespace Modules\Core\Application\Auth;

use Modules\Core\Domain\Auth\LoginId;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * Tells the browser that a sign-in on the employee login succeeded, so that it counts it in its own account history
 * (localStorage, core::auth.account-history-script) — only after a success, never after a failed attempt. A short-lived
 * cookie readable by the page and holding only the ログインID; the next page reads it once and deletes it. It is not
 * encrypted (EncryptCookies except, bootstrap/app.php) and never trusted: it carries no right, the history only orders
 * the list of the login page.
 */
final class LoginHint
{
    public const COOKIE = 'sfk_login';

    /** Minutes the hint waits for the next page. */
    private const MINUTES = 5;

    public static function cookie(string $loginId): Cookie
    {
        return cookie(
            self::COOKIE,
            LoginId::normalize($loginId),
            self::MINUTES,
            '/',
            null,
            (bool) config('session.secure'),
            false,
            false,
            'lax',
        );
    }
}
