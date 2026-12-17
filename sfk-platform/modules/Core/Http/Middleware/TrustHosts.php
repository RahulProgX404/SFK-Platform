<?php

declare(strict_types=1);

namespace Modules\Core\Http\Middleware;

use Illuminate\Http\Middleware\TrustHosts as BaseTrustHosts;
use Illuminate\Http\Request;

/**
 * The host names this system answers on (security review 2026-12-17, S-02). Links the system builds while answering a
 * request — the administrators' 「ロックを解除する」 of a locked account, the 取引先's registration and lock notices, the
 * pages a sign-in returns to — take the request's host; behind the load balancer (`TRUSTED_PROXIES=*`) that is whatever
 * the sender wrote in Host / X-Forwarded-Host, so a forged one put another site into those links. Now a request for any
 * other host is refused before anything runs.
 *
 * Trusted: the host of APP_URL and its subdomains, the extra names of `TRUSTED_HOSTS` (comma separated, e.g. a second
 * domain), and the loopback addresses; `/up` answers on any (a hosting platform's health checker may use an internal
 * address — the route builds no link). Not enforced in local development (any address
 * opens the dev server); enforced in tests, unlike Laravel's own, so they prove it.
 */
final class TrustHosts extends BaseTrustHosts
{
    /** @return list<string> */
    public function hosts(): array
    {
        $hosts = [$this->allSubdomainsOfApplicationUrl(), '^(localhost|127\.0\.0\.1|\[::1\])$'];
        foreach (explode(',', (string) config('core.trusted_hosts', '')) as $host) {
            if (($host = strtolower(trim($host))) !== '') {
                $hosts[] = '^'.preg_quote($host).'$';
            }
        }

        return array_values(array_filter($hosts));
    }

    public function handle(Request $request, $next)
    {
        if ($this->shouldSpecifyTrustedHosts()) {
            // the health check (`/up`, builds no link) answers on any address: a platform's checker may use an internal one
            Request::setTrustedHosts($request->getPathInfo() === '/up' ? [] : $this->hosts());
        }

        return $next($request);
    }

    protected function shouldSpecifyTrustedHosts(): bool
    {
        return ! $this->app->environment('local');
    }
}
