<?php

declare(strict_types=1);

namespace Modules\HumanResources\Filament;

use App\Modules\Filament\ModulePlugin;
use Filament\Panel;
use Filament\View\PanelsRenderHook;
use Modules\HumanResources\Application\ActivitySchedules\ActivityBoard;
use Modules\HumanResources\Filament\Pages\ActivityBoardPage;

/**
 * Adds this module's Filament Resources/, Pages/ and Widgets/ to the "erp" panel, and the labelled button of 行先掲示板
 * (ActivityBoardPage; user 2026-12-03, placed 2026-12-04) with the number of people out now in the top bar of the
 * dashboard's home, first in its row — before アプリ (CSS order, hr::activity-board.styles). Elsewhere it is the sidebar item after 会社カレンダー (the page's navigation).
 */
final class HumanResourcesPlugin extends ModulePlugin
{
    /** the panel 行先掲示板 lives in */
    private const PANEL = 'erp';

    public function getId(): string
    {
        return 'hr';
    }

    protected function registerExtra(Panel $panel): void
    {
        $panel->renderHook(PanelsRenderHook::GLOBAL_SEARCH_AFTER, fn (): string => ActivityBoardPage::canAccess()
            ? view('hr::activity-board.topbar-button', [
                'url' => ActivityBoardPage::getUrl(panel: self::PANEL),
                'out' => app(ActivityBoard::class)->outNow(),
            ])->render()
            : '');
    }
}
