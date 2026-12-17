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
 * whose password an administrator set opens only パスワードの変更 (as Core EnsurePasswordIsChanged). A session whose
 * password was changed elsewhere — another device, an administrator's パスワード再設定 — is signed out too (as Laravel's
 * AuthenticateSession for the staff; security review 2026-12-17, S-04); the device that changed it is stamped again
 * (rememberPassword()). The account and its 取引先 are given to the request (`partnerAccount`, `partner`) and to the views.
 */
final class AuthenticatePartner
{
    /** Session key of the portal page asked for before the sign-in (never Laravel's `url.intended`). */
    public const INTENDED = 'partner.url.intended';

    /** Session key of the password the session was signed in with (a keyed hash of its hash, never the hash itself). */
    public const PASSWORD_HASH = 'partner.password_hash';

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
        $allowed = $account->canSignIn();
        if (! $allowed || ! self::passwordStillMatches($request, $account)) {
            $guard->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            if ($request->expectsJson()) {
                abort(401);
            }

            return redirect()->route('partner.login')->withErrors(['email' => $allowed
                ? 'パスワードが変更されたため、ログアウトしました。新しいパスワードでログインしてください。'
                : 'このアカウントではログインできません。']);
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

    /** Stamps this session with the account's current password: at the sign-in and after its own password change. */
    public static function rememberPassword(Request $request, PartnerAccount $account): void
    {
        $request->session()->put(self::PASSWORD_HASH, $account->getKey().'|'.self::passwordHash($account));
    }

    /**
     * Whether the password the session was signed in with is still the account's. A session without a stamp — or with
     * the stamp of another account, which only a new sign-in puts into a session — is stamped now.
     */
    private static function passwordStillMatches(Request $request, PartnerAccount $account): bool
    {
        $stamped = $request->session()->get(self::PASSWORD_HASH);
        [$id, $hash] = is_string($stamped) && str_contains($stamped, '|') ? explode('|', $stamped, 2) : [null, null];
        if ($id !== (string) $account->getKey()) {
            self::rememberPassword($request, $account);

            return true;
        }

        return hash_equals(self::passwordHash($account), (string) $hash);
    }

    private static function passwordHash(PartnerAccount $account): string
    {
        return hash_hmac('sha256', 'partner-session|'.$account->getAuthPassword(), (string) config('app.key'));
    }
}
