<?php

declare(strict_types=1);

namespace Modules\Core\Filament\AppPages\Concerns;

use App\Models\User;
use Filament\Facades\Filament;
use Filament\Support\Enums\Width;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use LogicException;
use Modules\Core\Access\AppAccess;
use Modules\Core\Application\Apps\AppUsageLog;
use Modules\Core\Filament\AppPages\AppListRecords;
use Modules\Core\Filament\AppResource;
use Modules\Core\Filament\DashboardSettings\Resources\AppSettings\AppSettingsResource;
use Modules\Core\Models\BusinessApp;
use Modules\Core\Models\Space;

/**
 * The frame of every app screen (list, create, edit, record), in place of Filament's page header: blue title bar
 * with the app icon, breadcrumb (home › スペース › アプリ), the app description and the page's toolbar
 * (core::filament.app-header). The app fills the whole content area: full width, no outer spacing, full height.
 */
trait HasAppChrome
{
    /** list | create | edit | view: selects the toolbar. */
    abstract public function appPageKind(): string;

    /**
     * Notes that the user opened the app (and the record of a record / edit page) — once, when the screen is first drawn:
     * よく使うアプリ and the recent records of the dashboard (AppUsageLog).
     */
    public function dehydrateHasAppChrome(): void
    {
        $user = auth()->user();
        if (Livewire::isLivewireRequest() || ! $user instanceof User || ! in_array($this->appPageKind(), ['list', 'view', 'create', 'edit'], true)) {
            return;
        }

        $record = property_exists($this, 'record') && $this->record instanceof Model ? $this->record : null;
        $code = $this->appResource()::appCode();
        $touch = fn () => app(AppUsageLog::class)->touch($user, $code, in_array($this->appPageKind(), ['view', 'edit'], true) ? $record : null);

        // after the page has been sent (speed: no round trip to the database before the user sees it); at once in the
        // tests, which do not run the callbacks of a finished response
        app()->runningUnitTests() ? $touch() : defer($touch);
    }

    public function getHeader(): View
    {
        return view('core::filament.app-header', ['page' => $this, 'kind' => $this->appPageKind(), 'chrome' => $this->appChrome()]);
    }

    public function getMaxContentWidth(): Width
    {
        return Width::Full;
    }

    /** @return array<string> */
    public function getPageClasses(): array
    {
        return [...parent::getPageClasses(), 'sfk-app-page', 'sfk-app-page-'.$this->appPageKind(), ...($this->isEntryForm() ? ['sfk-form'] : [])];
    }

    /**
     * The entry form design (core::filament.form-styles, user 2026-12-10): the create / edit page of an app that adds
     * its records on a page — not of the apps with a quick entry (08 日報, 14 事故報告, 16 申請, 17 安全衛生, 18
     * アルコール), whose forms stay as they are.
     */
    public function isEntryForm(): bool
    {
        return in_array($this->appPageKind(), ['create', 'edit'], true) && $this->appResource()::quickCreateComponent() === null;
    }

    /**
     * The record page of the same apps, drawn as the entry form's sheet for reading (core::filament.detail-styles,
     * user 2026-12-10: 「詳細」 more readable): the values as plain text on lines, not in grey boxes.
     */
    public function isDetailPage(): bool
    {
        return $this->appPageKind() === 'view' && $this->appResource()::quickCreateComponent() === null;
    }

    /**
     * The title band of an entry form (core::filament.form-index): the app's name without its number (受注入力) and
     * whether a record is added or edited.
     *
     * @return array{title: string, mode: string}
     */
    public function entryFormHead(): array
    {
        $resource = $this->appResource();
        $name = $resource::app()->name ?? $resource::displayName();

        return [
            'title' => (string) preg_replace('/^\d+\.\s*/u', '', $name),
            'mode' => $this->appPageKind() === 'create' ? '新規' : '編集',
        ];
    }

    /** @return array{name: string, icon: string, space: string|null, description: string|null, index_url: string, create_url: string|null, create_app: string|null, home_url: string, settings_url: string|null, settings_menu: list<array{label: string, url: string}>, settings_tabs: array<string, array{0: string, 1: string}>, single_screen: bool} */
    public function appChrome(): array
    {
        $resource = $this->appResource();
        $app = $resource::app() ?? new BusinessApp(['name' => $resource::displayName()]);
        $user = auth()->user();

        return [
            'name' => $app->name,
            'icon' => $app->iconText(),
            // the space it is shown under on this dashboard (it may be in several)
            'space' => $app->exists ? $app->spaceOn(Filament::getCurrentOrDefaultPanel()->getId(), $user instanceof User ? $user : null)?->name : null,
            'description' => filled($app->description) ? $app->description : $resource::appDescription(),
            'index_url' => $resource::getUrl('index'),
            'create_url' => $resource::newRecordUrl(),
            // an app adding records in a panel over the screen: 新規 opens it (AppResource::quickCreateComponent)
            'create_app' => $resource::quickCreateComponent() !== null ? $resource::appCode() : null,
            'home_url' => Filament::getCurrentPanel()?->getUrl() ?? url('/'),
            'settings_url' => $this->appSettingsUrl($app),
            'settings_menu' => $this->appSettingsMenu($app),
            'settings_tabs' => $this->appSettingsTabs(),
            // one screen: no 一覧 tabs / 絞り込む, ⚙ in the header (AppResource::isSingleScreen)
            'single_screen' => $resource::isSingleScreen(),
        ];
    }

    /**
     * ▾ next to the gear (legacy shortcuts of アプリの設定, administrators): この一覧の設定を開く (a stored view of the
     * list), 一覧, 設定, アクセス権, その他の設定 and 帳票出力.
     *
     * @return list<array{label: string, url: string}>
     */
    private function appSettingsMenu(BusinessApp $app): array
    {
        $resource = $this->appResource();
        if (! $this->isAppAdministrator() || ! $app->exists) {
            return [];
        }

        // an app of one screen: アプリの権限 only
        if ($resource::isSingleScreen()) {
            $permissions = $this->appPermissionsUrl($app);

            return $permissions !== null ? [['label' => 'アプリの権限', 'url' => $permissions]] : [];
        }

        $menu = [];
        if ($resource::hasPage('views')) {
            $view = $this instanceof AppListRecords ? $this->currentView() : null;
            if ($view?->id !== null) {
                $menu[] = ['label' => 'この一覧の設定を開く', 'url' => $resource::getUrl('views', ['edit' => $view->id])];
            }
            $menu[] = ['label' => '一覧', 'url' => $resource::getUrl('views')];
        }
        if ($resource::hasPage('settings')) {
            $menu[] = ['label' => '設定', 'url' => $resource::getUrl('settings')];
        }
        if (($permissions = $this->appPermissionsUrl($app)) !== null) {
            $menu[] = ['label' => 'アクセス権', 'url' => $permissions];
        }
        if ($resource::hasPage('settings')) {
            $menu[] = ['label' => 'その他の設定', 'url' => $resource::getUrl('settings').'#misc'];
            $menu[] = ['label' => '帳票出力', 'url' => $resource::getUrl('settings', ['tab' => 'documents'])];
        }

        return $menu;
    }

    /** @return array<string, array{0: string, 1: string}> アプリの設定 tabs: key => [label, url] */
    private function appSettingsTabs(): array
    {
        $resource = $this->appResource();
        $tabs = [];
        if ($resource::hasPage('views')) {
            $tabs['views'] = ['一覧', $resource::getUrl('views')];
        }
        if ($resource::hasPage('settings')) {
            $tabs['settings'] = ['設定', $resource::getUrl('settings')];
            // 帳票出力 (AppSettings, ManagesDocuments)
            $tabs['documents'] = ['帳票出力', $resource::getUrl('settings', ['tab' => 'documents'])];
        }

        return $tabs;
    }

    /** その他の設定 of the app (enabled while the app is not registered). */
    protected function appSetting(string $setting): bool
    {
        $app = $this->appResource()::app();

        return $app === null || (bool) $app->getAttribute($setting);
    }

    /** @return class-string<AppResource> */
    protected function appResource(): string
    {
        $resource = static::getResource();

        if (! is_subclass_of($resource, AppResource::class)) {
            throw new LogicException(static::class.' must belong to an AppResource.');
        }

        return $resource;
    }

    /** Gear button (administrators): アプリの設定 → 一覧 when the app has it, else the app's permissions. */
    private function appSettingsUrl(BusinessApp $app): ?string
    {
        $resource = $this->appResource();

        if (! $resource::isSingleScreen() && $resource::hasPage('views') && $this->isAppAdministrator() && $app->exists) {
            return $resource::getUrl('views');
        }

        return $this->appPermissionsUrl($app);
    }

    /** アクセス権 of the app (administrators): its permissions in this dashboard, else アプリ設定. */
    public function appPermissionsUrl(BusinessApp $app): ?string
    {
        if (! $this->isDashboardAdministrator() || ! $app->exists) {
            return null;
        }

        if ($this->inDashboardSettings($app)) {
            return AppSettingsResource::getUrl('edit', ['record' => $app]);
        }

        return Route::has('filament.settings.pages.apps') ? route('filament.settings.pages.apps') : null;
    }

    /**
     * The レコード ('records') or フィールド ('fields') アクセス権 of the app (administrators), in this dashboard's settings;
     * null where the app is not in them.
     */
    public function appAccessUrl(BusinessApp $app, string $page): ?string
    {
        if (! $this->isDashboardAdministrator() || ! $app->exists) {
            return null;
        }

        return $this->inDashboardSettings($app) ? AppSettingsResource::getUrl($page, ['record' => $app]) : null;
    }

    /**
     * The app is in this dashboard's ダッシュボード設定 → アプリの権限 (AppSettingsResource::getEloquentQuery(): placed in a
     * space of the dashboard) — read from the app's spaces, which the app permissions have loaded already, instead of a
     * query on every screen.
     */
    private function inDashboardSettings(BusinessApp $app): bool
    {
        $panel = Filament::getCurrentPanel();

        return $panel !== null
            && in_array(AppSettingsResource::class, $panel->getResources(), true)
            && $app->spaces->contains(fn (Space $space): bool => $space->panel_id === $panel->getId());
    }

    /** The app's administrator: administrators and users with アプリ管理 of this app (AppAccess::manages()). */
    protected function isAppAdministrator(): bool
    {
        $user = auth()->user();

        return $user instanceof User && AppAccess::manages($user, $this->appResource()::appCode());
    }

    /** ダッシュボード設定 (アプリの権限, レコード / フィールドのアクセス権): administrators only — never アプリ管理. */
    private function isDashboardAdministrator(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->user_type->isAdministrator();
    }
}
