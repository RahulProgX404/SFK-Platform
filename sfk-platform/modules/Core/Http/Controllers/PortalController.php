<?php

declare(strict_types=1);

namespace Modules\Core\Http\Controllers;

use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Core\Application\Notifications\UnreadCounters;
use Modules\Core\Application\Portal\PortalNotices;
use Modules\Core\Http\Portal\DashboardDirectory;
use Modules\Core\Http\Portal\DashboardEntry;

/**
 * Entry point after sign-in (user, 2026-12-08): the greeting — with the way into the user's dashboards — and ONE お知らせ
 * section, the notices administrators write in 共通管理 → お知らせ (PortalNotices; administrators get お知らせを追加 / 管理
 * here). A user with exactly one dashboard and no お知らせ to read goes straight to the dashboard. Space / Enter opens the
 * main dashboard (白石封筒).
 */
final class PortalController
{
    public function __invoke(Request $request, DashboardDirectory $dashboards): View|RedirectResponse
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return redirect()->guest(route('login'));
        }

        $entries = $dashboards->for($user);
        $notices = PortalNotices::visible();
        $isAdministrator = $user->user_type->isAdministrator();

        // one dashboard and nothing to read here: straight to it (administrators stay, to write お知らせ)
        if (count($entries) === 1 && $notices === [] && ! $isAdministrator && ! $request->session()->has('status')) {
            return redirect()->to($entries[0]->url);
        }

        return view('core::portal', [
            'user' => $user,
            'dashboards' => $entries,
            'notices' => $notices,
            'manageUrl' => $isAdministrator ? PortalNotices::manageUrl() : null,
            'createUrl' => $isAdministrator ? PortalNotices::createUrl() : null,
            'keyboardUrl' => $this->keyboardUrl($entries),
        ]);
    }

    /**
     * GET /portal/unread: unread 通知 and the modules' unread (メッセージ) of the signed-in user (UnreadCounters).
     */
    public function unread(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return response()
            ->json(['items' => array_map(fn (array $item): array => ['key' => $item['key'], 'count' => $item['count']], UnreadCounters::for($user))])
            ->header('Cache-Control', 'no-store, private');
    }

    /**
     * Space / Enter on the portal opens the main dashboard (白石封筒, the default panel) — when the user may open it.
     *
     * @param  list<DashboardEntry>  $entries
     */
    private function keyboardUrl(array $entries): ?string
    {
        $main = Filament::getDefaultPanel()->getId();
        foreach ($entries as $entry) {
            if ($entry->id === $main) {
                return $entry->url;
            }
        }

        return null;
    }
}
