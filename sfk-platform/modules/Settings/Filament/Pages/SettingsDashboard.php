<?php

declare(strict_types=1);

namespace Modules\Settings\Filament\Pages;

use App\Models\User;
use Filament\Facades\Filament;
use Filament\Pages\Dashboard;
use Filament\Support\Enums\Width;
use Filament\Widgets\WidgetConfiguration;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Contracts\View\View;
use Modules\Core\Access\DashboardAccess;

/**
 * Home of the settings panel: entry points to every settings area plus key figures. Not a menu entry of its own:
 * 共通管理 under ダッシュボード切替 opens it. Drawn like the home of 白石封筒 (Core PortalPage, user 2026-12-10): the
 * header ダッシュボード, then the widgets as cards in the dashboard's 12-column grid (`sfk-dash`, each widget its own
 * `sfk-dash-cell sfk-dash-span-<n>`), full width on the grey ground. At the right of the header a button to the 白石封筒
 * dashboard (user 2026-12-10), for users who may open it.
 */
final class SettingsDashboard extends Dashboard
{
    protected static ?string $title = '設定ダッシュボード';

    protected static ?string $navigationLabel = 'ダッシュボード';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'settings::pages.dashboard';

    protected Width|string|null $maxContentWidth = Width::Full;

    public function getHeading(): string|Htmlable|null
    {
        return null;
    }

    public function getHeader(): View
    {
        return view('settings::pages.dashboard-header', ['erp' => self::erpShortcut()]);
    }

    /** @return array{label: string, url: string}|null the 白石封筒 dashboard, when the user may open it */
    private static function erpShortcut(): ?array
    {
        $user = auth()->user();
        $panel = Filament::getPanel('erp', isStrict: false);
        if (! $user instanceof User || $panel->getId() !== 'erp' || ! DashboardAccess::allows($user, $panel)) {
            return null;
        }

        return ['label' => DashboardAccess::label($panel), 'url' => $panel->getUrl()];
    }

    /** @return array<string> */
    public function getPageClasses(): array
    {
        return [...parent::getPageClasses(), 'sfk-app-page', 'sfk-dashboard-page'];
    }

    /** @return list<class-string> the widgets the user may see, in their order */
    public function dashboardWidgets(): array
    {
        $widgets = array_map(fn (string|WidgetConfiguration $widget): string => $widget instanceof WidgetConfiguration ? $widget->widget : $widget, $this->getWidgets());
        $widgets = array_values(array_filter($widgets, fn (string $widget): bool => $widget::canView()));
        usort($widgets, fn (string $a, string $b): int => $a::getSort() <=> $b::getSort());

        return $widgets;
    }
}
