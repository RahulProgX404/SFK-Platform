<?php

declare(strict_types=1);

namespace Modules\Settings\Filament\Widgets;

use Filament\Support\Icons\Heroicon;
use Filament\Widgets\Widget;
use Modules\Core\Domain\People\EmploymentStatus;
use Modules\Core\Models\EmployeeCategory;
use Modules\Settings\Application\UserStatistics;

/** Key figures of the platform on the settings dashboard, as dashboard cards (settings::widgets.platform-stats). */
final class PlatformStatsWidget extends Widget
{
    protected static ?int $sort = 1;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'settings::widgets.platform-stats';

    /** @return array{stats: list<array{label: string, value: string, unit: string, icon: Heroicon, tone: string}>} */
    protected function getViewData(): array
    {
        $statistics = app(UserStatistics::class);
        $pending = $statistics->pendingPasswordChange();

        return [
            'stats' => [
                ['label' => '登録ユーザー', 'value' => number_format($statistics->total()), 'unit' => '名', 'icon' => Heroicon::OutlinedUsers, 'tone' => 'primary'],
                ['label' => '在籍中', 'value' => number_format($statistics->withStatus(EmploymentStatus::Active)), 'unit' => '名', 'icon' => Heroicon::OutlinedIdentification, 'tone' => 'success'],
                ['label' => '従業員カテゴリ', 'value' => number_format(EmployeeCategory::query()->where('is_active', true)->count()), 'unit' => 'カテゴリ', 'icon' => Heroicon::OutlinedTag, 'tone' => 'primary'],
                ['label' => 'パスワード変更待ち', 'value' => number_format($pending), 'unit' => '名', 'icon' => Heroicon::OutlinedKey, 'tone' => $pending > 0 ? 'warning' : 'primary'],
            ],
        ];
    }
}
