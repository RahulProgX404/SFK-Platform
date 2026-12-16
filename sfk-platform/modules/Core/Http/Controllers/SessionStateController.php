<?php

declare(strict_types=1);

namespace Modules\Core\Http\Controllers;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Modules\Core\Application\Access\AccessRequests;

/**
 * What the screens ask about the session and access (Core states.js, user 2026-12-16):
 * - keepAlive: ログインを延長する of the warning before the session ends — any request of the session renews it, this one
 *   does nothing else (no database). Both sides (dashboards and the 取引先ポータル) use it.
 * - accessRequest: 権限を依頼する of a 403 (error page or error box), AccessRequests.
 */
final class SessionStateController
{
    public function keepAlive(Request $request): Response
    {
        return response()->noContent()->header('Cache-Control', 'no-store');
    }

    public function accessRequest(Request $request, AccessRequests $requests): RedirectResponse|JsonResponse
    {
        $data = $request->validate([
            'url' => ['required', 'string', 'max:2000'],
            'reason' => ['nullable', 'string', 'max:500'],
        ], [], ['url' => '画面', 'reason' => '理由']);

        $user = $request->user();
        if ($user instanceof User) {
            $requests->send($user, (string) $data['url'], $data['reason'] ?? null);
        }

        if ($request->expectsJson()) {
            return response()->json(['message' => AccessRequests::SENT]);
        }

        return redirect()->back()->with('sfk_access_requested', true);
    }
}
