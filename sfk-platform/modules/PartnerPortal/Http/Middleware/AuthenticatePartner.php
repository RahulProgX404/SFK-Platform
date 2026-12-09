<?php

declare(strict_types=1);

namespace Modules\PartnerPortal\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\View;
use Modules\MasterData\Models\Partner;
use Modules\PartnerPortal\Models\PartnerAccount;
use Symfony\Component\HttpFoundation\Response;

/**
 * The portal's pages: a signed-in 取引先ポータル account (guard `partner`) that may still sign in — stopped accounts and
 * accounts of a deleted 取引先 are signed out on their next request (as Core EnsureAccountIsActive for staff); an account
 * whose password an administrator set opens only パスワードの変更 (as Core EnsurePasswordIsChanged). The account
 * and its 取引先 are given to the request (`partnerAccount`, `partner`) and to the views.
 */
final class AuthenticatePartner
{
    /** Session key of the portal page asked for before the sign-in (never Laravel's `url.intended`). */
    public const INTENDED = 'partner.url.intended';

    public function handle(Request $request, Closure $next): Response
    {
        $guard = Auth::guard('partner');
        $account = $guard->user();

        if (! $account instanceof PartnerAccount) {
            if ($request->expectsJson()) {
                abort(401);
            }

            // the page to return to after the sign-in, under a key of the portal's own: Laravel's `url.intended` is
            // the staff login's, and a staff page kept there sent a signed-in 取引先 on to /login (bug 2026-12-10)
            if ($request->isMethod('GET')) {
                $request->session()->put(self::INTENDED, $request->fullUrl());
            }

            return redirect()->route('partner.login');
        }

        $partner = $account->partner;
        if (! $account->canSignIn()) {
            $guard->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            if ($request->expectsJson()) {
                abort(401);
            }

            return redirect()->route('partner.login')->withErrors(['email' => 'このアカウントではログインできません。']);
        }

        // the first password is an administrator's: nothing else opens until it is replaced (as the staff's)
        if ($account->must_change_password && ! $request->routeIs('partner.password.change', 'partner.password.change.update', 'partner.assets.*')) {
            if ($request->expectsJson()) {
                abort(403);
            }

            return redirect()->route('partner.password.change');
        }

        $request->attributes->set('partnerAccount', $account);
        $request->attributes->set('partner', $partner);
        View::share(['portalAccount' => $account, 'portalPartner' => $partner]);

        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
