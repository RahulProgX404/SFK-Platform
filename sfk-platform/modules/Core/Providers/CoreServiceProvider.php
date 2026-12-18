<?php

declare(strict_types=1);

namespace Modules\Core\Providers;

use App\Models\User;
use App\Modules\ModuleServiceProvider;
use Filament\Auth\Http\Responses\Contracts\LogoutResponse;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Navigation\NavigationItem;
use Filament\Notifications\Livewire\Notifications;
use Filament\Notifications\View\NotificationsIconAlias;
use Filament\Support\Enums\Alignment;
use Filament\Support\Enums\VerticalAlignment;
use Filament\Support\Facades\FilamentIcon;
use Filament\Support\Facades\FilamentView;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\View\TablesRenderHook;
use Filament\View\PanelsIconAlias;
use Filament\View\PanelsRenderHook;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Console\Events\CommandFinished;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\ConnectionEstablished;
use Illuminate\Database\Events\MigrationsEnded;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Livewire\ComponentHookRegistry;
use Livewire\Livewire;
use Modules\Core\Access\DashboardAccess;
use Modules\Core\Application\Access\AccessRequests;
use Modules\Core\Application\Apps\AppDiscovery;
use Modules\Core\Application\Apps\AppUsageLog;
use Modules\Core\Application\Audit\SecurityLog;
use Modules\Core\Application\Auth\LoginLock;
use Modules\Core\Application\Auth\SignInSides;
use Modules\Core\Application\Cache\DataCache;
use Modules\Core\Application\Cache\OutsideDataCache;
use Modules\Core\Application\Cache\ReferenceCache;
use Modules\Core\Application\Comments\RecordComments;
use Modules\Core\Application\Legacy\LegacyPartners;
use Modules\Core\Application\Legacy\LegacyUsers;
use Modules\Core\Application\Notifications\NotificationKind;
use Modules\Core\Application\Notifications\NotificationKinds;
use Modules\Core\Application\Notifications\NotificationPulse;
use Modules\Core\Application\Notifications\Notifier;
use Modules\Core\Application\Notifications\PulseChannels;
use Modules\Core\Application\Notifications\RecordDirectory;
use Modules\Core\Application\Notifications\SystemNotification;
use Modules\Core\Application\Notifications\UnreadNotificationCount;
use Modules\Core\Application\Numbering\DocumentNumberGenerator;
use Modules\Core\Application\Portal\PortalNoticePublisher;
use Modules\Core\Application\Realtime\DataPulse;
use Modules\Core\Application\Realtime\Realtime;
use Modules\Core\Application\Realtime\RecordPulse;
use Modules\Core\Application\Search\SearchQuery;
use Modules\Core\Auth\CachedUserProvider;
use Modules\Core\Console\ImportLegacyDataCommand;
use Modules\Core\Console\PruneNotificationsCommand;
use Modules\Core\Console\PublishPortalNoticesCommand;
use Modules\Core\Console\RunNotificationChecksCommand;
use Modules\Core\Console\SyncAppsCommand;
use Modules\Core\Console\SyncSuperAdminCommand;
use Modules\Core\Filament\AppPages\AppListRecords;
use Modules\Core\Filament\Records\RecordActions;
use Modules\Core\Filament\Records\RecordTabs;
use Modules\Core\Filament\Records\RelatedLists;
use Modules\Core\Filament\Support\AppRecordDirectory;
use Modules\Core\Filament\Tables\RecordLink;
use Modules\Core\Filament\Users\UserDetailWidgets;
use Modules\Core\Http\CspNonce;
use Modules\Core\Http\Middleware\ServerTiming;
use Modules\Core\Http\Portal\DashboardDirectory;
use Modules\Core\Http\Portal\DashboardEntry;
use Modules\Core\Http\Responses\LoginPageLogoutResponse;
use Modules\Core\Livewire\QuietModalClose;
use Modules\Core\Livewire\StripsIndentation;
use Modules\Core\Models\AppFieldPermission;
use Modules\Core\Models\AppListView;
use Modules\Core\Models\AppPermission;
use Modules\Core\Models\AppRecordRule;
use Modules\Core\Models\AppRecordRuleEntry;
use Modules\Core\Models\BusinessApp;
use Modules\Core\Models\CompanyCalendarDay;
use Modules\Core\Models\DocumentOutput;
use Modules\Core\Models\DocumentTemplate;
use Modules\Core\Models\EmployeeCategory;
use Modules\Core\Models\PortalNotice;
use Modules\Core\Models\Position;
use Modules\Core\Models\Space;
use Modules\Core\Models\SpacePermission;

final class CoreServiceProvider extends ModuleServiceProvider
{
    protected string $slug = 'core';

    protected array $commands = [
        SyncSuperAdminCommand::class,
        SyncAppsCommand::class,
        RunNotificationChecksCommand::class,
        PruneNotificationsCommand::class,
        PublishPortalNoticesCommand::class,
        ImportLegacyDataCommand::class,
    ];

    protected function registerModule(): void
    {
        // every Livewire component without the indentation of its HTML (speed; Http\HtmlIndentation). Here, not in
        // boot: Livewire wires the component hooks known when it boots
        ComponentHookRegistry::register(StripsIndentation::class);
        ComponentHookRegistry::register(QuietModalClose::class);

        $this->app->singleton(DocumentNumberGenerator::class);
        $this->app->scoped(AppUsageLog::class); // keeps the user's rows for one request
        $this->app->singleton(RelatedLists::class);
        $this->app->singleton(RecordTabs::class);
        $this->app->singleton(RecordActions::class);
        // cards of other modules on the page of a user (e.g. 個人の概要)
        $this->app->singleton(UserDetailWidgets::class);

        // 移行: the legacy logins are looked up once for all the apps of an import (legacy:import)
        $this->app->singleton(LegacyUsers::class);
        $this->app->singleton(LegacyPartners::class);

        // 通知: the kinds the modules register, the sender, and the records seen through the app screens
        $this->app->singleton(NotificationKinds::class);
        $this->app->singleton(RecordDirectory::class, AppRecordDirectory::class);
        $this->app->singleton(Notifier::class);

        // Apps are discovered from the AppResource screens of every module (enabled or not).
        $this->app->bind(AppDiscovery::class, fn (): AppDiscovery => new AppDiscovery([base_path('modules')]));

        // Dashboards have no login page of their own: logging out returns to the single /login page.
        $this->app->bind(LogoutResponse::class, LoginPageLogoutResponse::class);
    }

    /**
     * セキュリティログ (SecurityLog, security audit 2026-12-17, SEC-002): sign-ins and sign-outs of every guard, password
     * and rights changes of users, and changes of the access rights of apps, spaces, fields and records — whatever
     * screen or command made them.
     */
    private function recordSecurityEvents(): void
    {
        Event::listen(Login::class, fn (Login $event) => SecurityLog::record(SecurityLog::LOGIN, [
            'guard' => $event->guard, 'account_id' => $event->user->getAuthIdentifier(), 'remember' => $event->remember,
        ]));
        // a failed Auth::attempt(): the スーパー管理者's e-mail login (the other logins count in LoginLock)
        Event::listen(Failed::class, fn (Failed $event) => SecurityLog::record(SecurityLog::LOGIN_FAILED, [
            'guard' => $event->guard, 'account' => 'users', 'account_id' => $event->user?->getAuthIdentifier(), 'reason' => 'super_admin_login',
        ]));
        Event::listen(Logout::class, fn (Logout $event) => SecurityLog::record(SecurityLog::LOGOUT, [
            'guard' => $event->guard, 'account_id' => $event->user->getAuthIdentifier(),
        ]));

        User::created(fn (User $user) => SecurityLog::record(SecurityLog::USER_CREATED, ['user_id' => $user->id, 'user_type' => $user->user_type->value]));
        User::deleted(fn (User $user) => SecurityLog::record(SecurityLog::USER_DELETED, ['user_id' => $user->id]));
        User::updated(function (User $user): void {
            if ($user->wasChanged('password')) {
                SecurityLog::record(SecurityLog::PASSWORD_CHANGED, ['user_id' => $user->id]);
            }
            $rights = array_values(array_filter(User::SECURITY_ATTRIBUTES, fn (string $attribute): bool => $user->wasChanged($attribute)));
            if ($rights !== []) {
                SecurityLog::record(SecurityLog::RIGHTS_CHANGED, ['user_id' => $user->id, 'fields' => $rights, 'user_type' => $user->user_type->value]);
            }
        });

        foreach ([AppPermission::class, SpacePermission::class, AppFieldPermission::class, AppRecordRule::class, AppRecordRuleEntry::class] as $model) {
            foreach (['created', 'updated', 'deleted'] as $change) {
                $model::$change(fn (Model $permission) => SecurityLog::record(SecurityLog::PERMISSION_CHANGED, [
                    'table' => $permission->getTable(), 'id' => $permission->getKey(), 'change' => $change,
                ]));
            }
        }
    }

    protected function bootModule(): void
    {
        // measurement only (SFK_SERVER_TIMING): count the queries from here on for the Server-Timing header
        if (ServerTiming::enabled()) {
            ServerTiming::listen();
        }
        // every <script> written in a template carries the request's nonce, the only inline scripts the CSP runs (R-2)
        Blade::precompiler(CspNonce::addToScripts(...));
        // table cells link to their record without a wire:navigate.hover each (RecordLink, docs/performance.md)
        RecordLink::register();
        // no made-up progress: Livewire's bar under the window creeps on its own; a screen being opened shows its
        // skeleton and, when slow, its real steps instead (Core states.js, user 2026-12-16)
        config(['livewire.navigate.show_progress_bar' => false]);
        // the signed-in user through the reference cache, not one query on every request (config/auth.php)
        Auth::provider('sfk-eloquent', fn (Application $app, array $config): CachedUserProvider => new CachedUserProvider($app['hash'], $config['model']));
        // one side signed in at a time: the staff's, else the modules' own (SignInSides)
        SignInSides::register('web', fn (): string => route('core.portal'));

        // a change of the registry, the access rights, 一覧, 帳票 or the 会社カレンダー is read afresh on the next request (ReferenceCache)
        foreach ([BusinessApp::class, Space::class, AppPermission::class, SpacePermission::class, AppFieldPermission::class,
            AppRecordRule::class, AppRecordRuleEntry::class, AppListView::class, DocumentOutput::class, DocumentTemplate::class,
            EmployeeCategory::class, Position::class, User::class, CompanyCalendarDay::class, PortalNotice::class] as $model) {
            $model::saved(fn () => ReferenceCache::bump());
            $model::deleted(fn () => ReferenceCache::bump());
        }
        // new or changed columns (ReferenceCache 'columns:<table>')
        Event::listen(MigrationsEnded::class, fn () => ReferenceCache::bump());
        $this->recordSecurityEvents();
        // any record saved or deleted: the dashboard's figures are added up afresh (DataCache), throttled, flushed at the end
        Event::listen(['eloquent.saved: *', 'eloquent.deleted: *'], function (string $event, array $payload): void {
            $record = $payload[0] ?? null;
            // an open record page / edit page of it tells its user that someone else changed it (RecordPulse)
            if ($record instanceof Model) {
                RecordPulse::touched($record, str_starts_with($event, 'eloquent.deleted'));
            }
            if (! $record instanceof OutsideDataCache) {
                DataCache::changed();
                // …and the open live pages showing its table redraw themselves (DataPulse)
                if ($record instanceof Model) {
                    DataPulse::touched($record->getTable());
                }
            }
        });
        // the figures first, then the stamps: a page redrawn on a stamp adds up afresh
        $flush = function (): void {
            DataCache::flush();
            DataPulse::flush();
        };
        Event::listen([JobProcessed::class, JobFailed::class, CommandFinished::class], $flush);
        $this->app->terminating($flush);
        // the stamps of the live pages ride on the pulse of every page (cache reads only)
        PulseChannels::register('d', fn (int $userId): array => DataPulse::versions(DataPulse::watched(), $userId));

        // the compared form of the list search (sfk_search_norm) on SQLite connections; PostgreSQL has it from a migration
        Event::listen(ConnectionEstablished::class, fn (ConnectionEstablished $event) => SearchQuery::registerFunction($event->connection));
        foreach (DB::getConnections() as $connection) {
            SearchQuery::registerFunction($connection);
        }

        Event::listen(Login::class, function (Login $event): void {
            if ($event->user instanceof User) {
                $event->user->forceFill(['last_login_at' => now()])->saveQuietly();
            }
        });

        // the search column chosen on the app lists lasts until logout: every login starts from the default
        Event::listen([Login::class, Logout::class], function (): void {
            if (app()->bound('session')) {
                session()->forget(AppListRecords::SEARCH_COLUMNS_SESSION);
            }
        });

        // 通知 in real time (NotificationPulse): a stored 通知 changes its user's pulse once its transaction committed
        // (a rolled-back one is never announced); every panel page names its user's pulse in <head> for
        // core::filament.notification-pulse-script
        Event::listen(NotificationSent::class, function (NotificationSent $event): void {
            if ($event->channel === 'database' && $event->notifiable instanceof User && $event->notification instanceof SystemNotification) {
                $userId = (int) $event->notifiable->getKey();
                $data = $event->notification->data;
                DB::afterCommit(fn () => NotificationPulse::bump($userId, $data));
            }
        });
        FilamentView::registerRenderHook(PanelsRenderHook::HEAD_END, fn (): string => self::notificationPulseTag().self::realtimeTag());

        // the bell's unread count is kept in the cache (UnreadNotificationCount): every 通知 written, read or deleted one by
        // one gives its user a new version (bulk updates: Core NotificationBell and the prune command)
        foreach (['created', 'updated', 'deleted'] as $event) {
            DatabaseNotification::{$event}(fn (DatabaseNotification $notification) => UnreadNotificationCount::changedFor($notification));
        }

        // WebSockets (Realtime, docs/realtime.md): a user's own channel carries their 通知 and inbox
        Realtime::channel('sfk.user.{id}', fn (User $user, int|string $id): bool => (int) $id === $user->id);

        // The dashboard name (sidebar header and topbar) leads to the dashboard's ポータル; the first menu group
        // ダッシュボード切替 lists the dashboards the user may open. Registered once, globally, so they
        // work for every panel regardless of which one booted.
        FilamentView::registerRenderHook(PanelsRenderHook::SIDEBAR_LOGO_AFTER, fn (): string => self::dashboardSwitcher('sidebar'));
        FilamentView::registerRenderHook(PanelsRenderHook::TOPBAR_LOGO_AFTER, fn (): string => self::dashboardSwitcher('topbar'));
        FilamentView::registerRenderHook(PanelsRenderHook::SIDEBAR_NAV_START, fn (): string => self::dashboardMenu());

        // the entry forms of the apps (HasAppChrome::isEntryForm()): the index of the form's sections, which stays at the
        // top while the form scrolls (built in the browser from the headings), and the title band of the form's sheet
        // (core::filament.form-index)
        FilamentView::registerRenderHook(PanelsRenderHook::PAGE_HEADER_WIDGETS_BEFORE, function (): string {
            $page = Livewire::current();

            return is_object($page) && method_exists($page, 'isEntryForm') && $page->isEntryForm()
                ? view('core::filament.form-index', ['head' => $page->entryFormHead()])->render() : '';
        });

        // toolbar of the app lists (AppListRecords::toolbarPart(), empty elsewhere): the search column, 絞り込む and the
        // legacy-button switch right of the search box, then 並び替え and ⚙ (the lists have no 列 chooser, so not on its
        // hooks: Filament leaves them out without one); the legacy buttons under it
        FilamentView::registerRenderHook(TablesRenderHook::TOOLBAR_SEARCH_AFTER, fn (): string => AppListRecords::toolbarPart('start')
            .AppListRecords::toolbarPart('sort')
            .AppListRecords::toolbarPart('settings'));
        FilamentView::registerRenderHook(TablesRenderHook::TOOLBAR_AFTER, fn (): string => AppListRecords::toolbarPart('menu'));

        // Toasts: top middle of the screen, a solid icon per status — drawn white on the coloured icon tile of the
        // theme (core::filament.theme), the glyph showing the tile's colour through it; danger has the ✕ circle.
        Notifications::alignment(Alignment::Center);
        Notifications::verticalAlignment(VerticalAlignment::Start);
        FilamentIcon::register([
            NotificationsIconAlias::NOTIFICATION_SUCCESS => Heroicon::CheckCircle,
            NotificationsIconAlias::NOTIFICATION_INFO => Heroicon::InformationCircle,
            NotificationsIconAlias::NOTIFICATION_WARNING => Heroicon::ExclamationTriangle,
            NotificationsIconAlias::NOTIFICATION_DANGER => Heroicon::XCircle,
            // ≡ at the right end of the sidebar's header closes it (sidebar.png, bug.md 2026-11-07)
            PanelsIconAlias::SIDEBAR_COLLAPSE_BUTTON => Heroicon::OutlinedBars3,
        ]);

        // 通知 of a コメント, in every app (RecordComments)
        $this->app->make(NotificationKinds::class)->register(new NotificationKind(
            key: RecordComments::NOTIFICATION,
            label: 'コメント',
            icon: Heroicon::OutlinedChatBubbleLeftEllipsis,
        ));
        // ログインのロック (user 2026-12-09): an account locked after 3 wrong passwords, to unlock on its page
        $this->app->make(NotificationKinds::class)->register(new NotificationKind(
            key: LoginLock::NOTIFICATION,
            label: 'ログインのロック',
            forAdministrators: true,
            icon: Heroicon::OutlinedLockClosed,
            color: 'danger',
        ));
        // 権限の依頼 (user 2026-12-16): 権限を依頼する of a 403 — the user, the screen and their reason
        $this->app->make(NotificationKinds::class)->register(new NotificationKind(
            key: AccessRequests::NOTIFICATION,
            label: '権限の依頼',
            forAdministrators: true,
            icon: Heroicon::OutlinedKey,
            color: 'warning',
        ));
        // お知らせ (user 2026-12-10): told to its 公開先 at 掲載開始 — on save, or by core:portal-notices for a later date
        $this->app->make(NotificationKinds::class)->register(new NotificationKind(
            key: PortalNoticePublisher::NOTIFICATION,
            label: 'お知らせ',
            icon: Heroicon::OutlinedMegaphone,
            color: 'info',
        ));
        PortalNotice::saved(fn (PortalNotice $notice) => $this->app->make(PortalNoticePublisher::class)->publish($notice));

        // the daily 通知 every morning before work starts; old 通知 pruned at night
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command(RunNotificationChecksCommand::class)->dailyAt('07:30')->withoutOverlapping();
            $schedule->command(PruneNotificationsCommand::class)->dailyAt('03:00');
            $schedule->command(PublishPortalNoticesCommand::class)->everyFiveMinutes()->withoutOverlapping();
        });

        // Drop-downs search shortly after typing stops (Filament waits a full second).
        Select::configureUsing(fn (Select $select): Select => $select->searchDebounce(300));
    }

    /** <meta> naming the signed-in user's 通知 pulse and its version when the page was made (one cache read). */
    private static function notificationPulseTag(): string
    {
        $user = auth()->user();
        if (! $user instanceof User || ! (Filament::getCurrentPanel()?->hasDatabaseNotifications() ?? false)) {
            return '';
        }

        return '<meta name="sfk-notification-pulse" content="'.e(NotificationPulse::url($user->id)).'" data-version="'.e(NotificationPulse::version($user->id)).'">';
    }

    /** <meta> telling theme.js where to open the WebSocket (Realtime::clientConfig()), for a signed-in user; nothing when off. */
    private static function realtimeTag(): string
    {
        $user = auth()->user();
        $config = Realtime::clientConfig();
        if (! $user instanceof User || $config === null) {
            return '';
        }

        return '<meta name="sfk-realtime" content="'.e((string) json_encode([...$config, 'user' => $user->id, 'auth' => route('core.broadcasting.auth')])).'">';
    }

    private static function dashboardSwitcher(string $place): string
    {
        $panel = Filament::getCurrentOrDefaultPanel();

        return view('core::filament.dashboard-switcher', [
            'place' => $place,
            'currentLabel' => DashboardAccess::label($panel),
            'homeUrl' => $panel->getUrl(),
        ])->render();
    }

    private static function dashboardMenu(): string
    {
        $user = auth()->user();
        $panel = Filament::getCurrentOrDefaultPanel();
        $dashboards = $user instanceof User ? app(DashboardDirectory::class)->for($user) : [];
        if ($dashboards === []) {
            return '';
        }

        // administrator-only dashboards (共通管理) first, then the others in their order
        usort($dashboards, fn (DashboardEntry $a, DashboardEntry $b): int => DashboardAccess::isAdminOnly($b->id) <=> DashboardAccess::isAdminOnly($a->id));

        return view('core::filament.dashboard-menu', [
            'items' => array_map(fn (DashboardEntry $dashboard): NavigationItem => NavigationItem::make($dashboard->label)
                ->url($dashboard->url)
                // the icons of the portal's dashboard cards
                ->icon(match ($dashboard->icon) {
                    'erp' => Heroicon::OutlinedBriefcase,
                    'settings' => Heroicon::OutlinedCog6Tooth,
                    default => Heroicon::OutlinedSquares2x2,
                })
                ->isActiveWhen(fn (): bool => $dashboard->id === $panel->getId()), $dashboards),
        ])->render();
    }
}
