<?php

declare(strict_types=1);

namespace Modules\Analytics\Filament\Pages;

use App\Models\User;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;
use Illuminate\Notifications\DatabaseNotification;
use Modules\Analytics\Application\ActivityFeed;
use Modules\Core\Models\RecordComment;
use Modules\Core\Models\RecordVersion;

/**
 * アクティビティ (user 2026-12-04; was the dashboard's card 最近のアクティビティ): the 50 latest entries that concern the
 * user — their 通知 and what they did themselves (ActivityFeed) — as a timeline. Opened from the user menu (AnalyticsPlugin).
 * Live: redrawn when the user's 通知, 変更履歴 or コメント change (DataPulse).
 */
final class ActivityPage extends Page
{
    /** the entries shown (user 2026-12-04: the 50 latest) */
    public const LIMIT = 50;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static ?string $title = 'アクティビティ';

    protected static ?string $slug = 'activity';

    /** in the user menu, not in the sidebar */
    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'analytics::filament.activity-page';

    public static function canAccess(): bool
    {
        return auth()->user() instanceof User;
    }

    /** @return list<string> */
    public static function liveTables(): array
    {
        return [
            (new DatabaseNotification)->getTable(),
            (new RecordVersion)->getTable(),
            (new RecordComment)->getTable(),
        ];
    }

    public function getHeader(): View
    {
        return view('core::filament.company-calendar-header', [
            'title' => (string) self::$title,
            'homeUrl' => Filament::getCurrentOrDefaultPanel()->getUrl(),
        ]);
    }

    public function getMaxContentWidth(): Width
    {
        return Width::Full;
    }

    /** @return array<string> */
    public function getPageClasses(): array
    {
        return [...parent::getPageClasses(), 'sfk-app-page', 'sfk-activity-page'];
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $user = auth()->user();

        return [
            'items' => $user instanceof User ? app(ActivityFeed::class)->for($user, self::LIMIT) : [],
            'liveTables' => self::liveTables(),
        ];
    }
}
