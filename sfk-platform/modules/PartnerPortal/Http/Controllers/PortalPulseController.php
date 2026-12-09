<?php

declare(strict_types=1);

namespace Modules\PartnerPortal\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Modules\PartnerPortal\Application\PortalPulse;

/**
 * GET /partner/pulse/{partner}/{account}/{key}: the 取引先's pulse version (PortalPulse) — no session, no database, one
 * cache read; signed per account, so only that account's pages can ask it.
 */
final class PortalPulseController
{
    public function __invoke(string $partner, string $account, string $key): JsonResponse
    {
        if (! hash_equals(PortalPulse::signature((int) $partner, (int) $account), $key)) {
            abort(404);
        }

        return response()->json(['v' => PortalPulse::version((int) $partner)])->header('Cache-Control', 'no-store, private');
    }
}
