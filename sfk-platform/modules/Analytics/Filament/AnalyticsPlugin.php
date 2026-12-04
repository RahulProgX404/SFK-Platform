<?php

declare(strict_types=1);

namespace Modules\Analytics\Filament;

use App\Modules\Filament\ModulePlugin;
use Filament\Actions\Action;
use Filament\Panel;
use Filament\Support\Icons\Heroicon;
use Modules\Analytics\Filament\Pages\ActivityPage;

/**
 * Adds this module's Filament Resources/, Pages/ and Widgets/ to the "erp" panel, and アクティビティ (the user's 50
 * latest entries, ActivityPage; user 2026-12-04) to the user menu, right after プロフィール.
 */
final class AnalyticsPlugin extends ModulePlugin
{
    public function getId(): string
    {
        return 'analytics';
    }

    protected function registerExtra(Panel $panel): void
    {
        $panel->userMenuItems([
            Action::make('activity')
                ->label('アクティビティ')
                ->icon(Heroicon::OutlinedClock)
                ->url(fn (): string => ActivityPage::getUrl())
                ->sort(-1),
        ]);
    }
}
