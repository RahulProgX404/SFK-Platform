<?php

declare(strict_types=1);

namespace Modules\Core\Http\Middleware;

use Closure;
use Illuminate\Session\Middleware\AuthenticateSession;
use Symfony\Component\HttpFoundation\Response;

/**
 * Laravel's AuthenticateSession for the staff (guard `web`) on every page of the web group — the messenger's API,
 * 帳票, /portal —, not only on the dashboards (security review 2026-12-17, S-04): a session whose user's password
 * was changed elsewhere (another device, an administrator's パスワード再設定) is signed out. The 取引先ポータル's guard
 * checks its own sessions (PartnerPortal AuthenticatePartner), so a request whose default guard is another one passes.
 */
final class AuthenticateStaffSession extends AuthenticateSession
{
    public const GUARD = 'web';

    public function handle($request, Closure $next): Response
    {
        if ($this->auth->getDefaultDriver() !== self::GUARD) {
            return $next($request);
        }

        return parent::handle($request, $next);
    }
}
