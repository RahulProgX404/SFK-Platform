<?php

declare(strict_types=1);

namespace Modules\Settings\Providers;

use App\Models\User;
use App\Modules\ModuleServiceProvider;
use Modules\Core\Application\Auth\LoginLock;
use Modules\Core\Application\Portal\PortalNotices;
use Modules\Core\Filament\AppPages\AppSidebarState;
use Modules\Core\Filament\Support\ThemeAssets;
use Modules\Settings\Filament\Pages\SettingsDashboard;
use Modules\Settings\Filament\Resources\PortalNotices\PortalNoticeResource;
use Modules\Settings\Filament\Resources\Users\Pages\CreateUser;
use Modules\Settings\Filament\Resources\Users\Pages\EditUser;
use Modules\Settings\Filament\Resources\Users\UserResource;
use Modules\Settings\Filament\SettingsPanelProvider;

final class SettingsServiceProvider extends ModuleServiceProvider
{
    protected string $slug = 'settings';

    protected function registerModule(): void
    {
        // The extension's own Filament panel (/settings or its own domain).
        $this->app->register(SettingsPanelProvider::class);
    }

    protected function bootModule(): void
    {
        // the look of the 共通管理 home (SettingsDashboard's cards), in the cached theme stylesheet
        ThemeAssets::extend('settings::styles');

        // the 共通管理 home opens with the sidebar collapsed, like the 白石封筒 home (PortalPage; user 2026-12-10: the same
        // sidebar); its other screens get back the state the user had, as on 白石封筒
        AppSidebarState::collapseOn(SettingsDashboard::class);

        // ユーザーの登録 / 編集 open with the sidebar open, like プロフィール (user 2026-11-24)
        AppSidebarState::expandOn(CreateUser::class);
        AppSidebarState::expandOn(EditUser::class);

        // /portal: 管理 and お知らせを追加 of the お知らせ section (administrators) open 共通管理 → お知らせ
        PortalNotices::manageUsing(fn (string $page): string => PortalNoticeResource::getUrl('index', panel: 'settings')
            .($page === 'create' ? '?action=create' : ''));

        // ログインのロック: the 通知 to the administrators opens the user's page, where ロック解除 is
        LoginLock::userUrlUsing(fn (User $user): string => UserResource::getUrl('view', ['record' => $user], panel: 'settings'));
    }
}
