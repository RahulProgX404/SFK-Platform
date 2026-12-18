<?php

declare(strict_types=1);

namespace Modules\Core\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Core\Application\Files\Uploads;
use Modules\Core\Application\Realtime\Realtime;
use Modules\Core\Http\CspNonce;
use Symfony\Component\HttpFoundation\Response;

/**
 * Browser protections on every response (global middleware, so they hold wherever the system is hosted):
 * - pages may only load scripts, styles, images, fonts and connections from this system (Content-Security-Policy;
 *   inline scripts only with the response's nonce (CspNonce, R-2: an injected script does not run, nor does an inline
 *   `onclick`); 'unsafe-eval' stays, Alpine evaluates the `x-on` / `wire:` expressions of Filament and our views with it;
 *   inline styles stay allowed, Filament draws with `style` attributes) — images and connections also from
 *   the object storage of the uploads (Uploads::origin(), temporary URLs of the attachments) and connections to the
 *   WebSocket server (Realtime::cspOrigins()) —, may not be framed by
 *   other sites and may only post forms here;
 * - no MIME sniffing, no referrer to other sites, no camera / location / payment APIs (the microphone only for this
 *   site's own pages: ボイスメッセージ of 社内メッセージ), a window of its own
 *   (no access from pages that opened it);
 * - over HTTPS, browsers keep using HTTPS for a year (HSTS).
 * A response that brings its own Content-Security-Policy keeps it (e.g. private files: `sandbox`); non-HTML responses
 * (PDF, ZIP, JSON) get no CSP, so the browser's PDF viewer works.
 */
final class SecurityHeaders
{
    private const CONTENT_SECURITY_POLICY = "default-src 'self'; "
        ."script-src 'self' 'nonce-{nonce}' 'unsafe-eval'; "
        ."style-src 'self' 'unsafe-inline'; "
        ."img-src 'self' data: blob:{uploads}; "
        ."media-src 'self' blob:{uploads}; "
        ."font-src 'self' data: blob:; "
        ."connect-src 'self'{uploads}{realtime}; "
        ."worker-src 'self' blob:; "
        ."frame-src 'self'; "
        ."frame-ancestors 'self'; "
        ."form-action 'self'; "
        ."base-uri 'self'; "
        ."object-src 'none'";

    public function handle(Request $request, Closure $next): Response
    {
        // before the page is drawn: its scripts carry it (Blade, Livewire, Filament)
        $nonce = CspNonce::generate();
        $response = $next($request);
        $headers = $response->headers;

        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('X-Frame-Options', 'SAMEORIGIN');
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $headers->set('Permissions-Policy', 'camera=(), microphone=(self), geolocation=(), payment=(), usb=()');
        $headers->set('Cross-Origin-Opener-Policy', 'same-origin');
        $headers->remove('X-Powered-By');

        if (! $headers->has('Content-Security-Policy') && str_starts_with((string) $headers->get('Content-Type', 'text/html'), 'text/html')) {
            $uploads = Uploads::origin();
            $headers->set('Content-Security-Policy', str_replace(
                ['{nonce}', '{uploads}', '{realtime}'],
                [$nonce, $uploads !== null ? ' '.$uploads : '', Realtime::cspOrigins($request->getHttpHost(), $request->isSecure())],
                self::CONTENT_SECURITY_POLICY,
            ));
        }

        if ($request->isSecure()) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }
}
