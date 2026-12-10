<?php

declare(strict_types=1);

namespace Modules\Core\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Core\Application\Auth\SignInSides;
use Symfony\Component\HttpFoundation\Response;

/**
 * On a login page (parameter: its guard): while the browser is signed in to another side (SignInSides — the staff's
 * /login or the 取引先ポータル's /partner/login), the page sends to that side's home; it opens after the logout there
 * (user, 2026-12-10).
 */
final class SignedOutElsewhere
{
    public const MESSAGE = 'すでにログインしています。ログアウトしてからログインしてください。';

    public function handle(Request $request, Closure $next, string $guard = 'web'): Response
    {
        $home = SignInSides::signedInElsewhere($guard);
        if ($home === null) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            abort(409, self::MESSAGE);
        }

        return redirect()->to($home)->with('status', self::MESSAGE);
    }
}
