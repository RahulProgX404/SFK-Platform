<?php

declare(strict_types=1);

namespace Modules\Core\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Modules\Core\Application\Failures\Failures;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gives every request its reference (参照番号, Failures): written with each of its log lines (Laravel Context) and sent
 * back in the X-Sfk-Ref header, so the number an error page or error box shows finds the logged error. No database.
 */
final class RequestReference
{
    public function handle(Request $request, Closure $next): Response
    {
        Context::add(Failures::CONTEXT, Failures::newReference());

        $response = $next($request);
        $response->headers->set(Failures::HEADER, Failures::reference());

        return $response;
    }
}
