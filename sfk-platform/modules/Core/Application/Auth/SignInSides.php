<?php

declare(strict_types=1);

namespace Modules\Core\Application\Auth;

use Closure;
use Illuminate\Support\Facades\Auth;

/**
 * The sides a browser signs in to, each with its own guard and login page (user, 2026-12-10): the staff (`web`, /login)
 * and the modules' own sign-ins (e.g. the 取引先ポータル, `partner`, /partner/login). A browser is signed in to one side at
 * a time: a login page of one side, while the other is signed in, sends to that side's home instead
 * (`Http\Middleware\SignedOutElsewhere`) — the other side's account has to log out first.
 */
final class SignInSides
{
    /** @var array<string, Closure(): string> guard => address of its home */
    private static array $homes = [];

    /** @param  Closure(): string  $home */
    public static function register(string $guard, Closure $home): void
    {
        self::$homes[$guard] = $home;
    }

    /** The home of another side this browser is signed in to, or null. */
    public static function signedInElsewhere(string $guard): ?string
    {
        foreach (self::$homes as $other => $home) {
            if ($other !== $guard && Auth::guard($other)->check()) {
                return $home();
            }
        }

        return null;
    }
}
