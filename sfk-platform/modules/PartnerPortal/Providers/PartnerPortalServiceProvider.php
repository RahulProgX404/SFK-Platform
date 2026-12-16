<?php

declare(strict_types=1);

namespace Modules\PartnerPortal\Providers;

use App\Models\User;
use App\Modules\ModuleServiceProvider;
use Filament\Support\Icons\Heroicon;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Modules\Core\Application\Auth\SignInSides;
use Modules\Core\Application\Notifications\MessageSource;
use Modules\Core\Application\Notifications\MessageSources;
use Modules\Core\Application\Notifications\NotificationKind;
use Modules\Core\Application\Notifications\NotificationKinds;
use Modules\Core\Application\Notifications\PulseChannels;
use Modules\Core\Application\Portal\PortalNoticePublisher;
use Modules\Core\Filament\Records\RecordActions;
use Modules\Core\Filament\Records\RecordTabs;
use Modules\Core\Filament\Support\ThemeAssets;
use Modules\Core\Models\PortalNotice;
use Modules\Orders\Models\Order;
use Modules\PartnerPortal\Application\NoticePublisher;
use Modules\PartnerPortal\Application\PartnerDirectory;
use Modules\PartnerPortal\Application\PartnerMessaging;
use Modules\PartnerPortal\Application\PartnerRegistration;
use Modules\PartnerPortal\Application\PortalEvents;
use Modules\PartnerPortal\Application\PortalPulse;
use Modules\PartnerPortal\Console\PartnerPortalNotifyCommand;
use Modules\PartnerPortal\Console\PartnerPortalPruneCommand;
use Modules\PartnerPortal\Filament\Pages\PartnerPortalPage;
use Modules\PartnerPortal\Filament\PartnerAccountsTab;
use Modules\PartnerPortal\Models\PartnerAccount;
use Modules\Sales\Models\DeliveryNote;
use Modules\Sales\Models\Invoice;

/**
 * 取引先ポータル (docs/partner-portal.md): the guard `partner` with its own accounts (never the staff's `users`), the
 * tab of the accounts on the 取引先's page, the 通知 kind of the staff side, the hooks on 納品書 / 請求書 / 受注 that tell the 取引先, and the
 * scheduler's checks.
 */
final class PartnerPortalServiceProvider extends ModuleServiceProvider
{
    protected string $slug = 'partner-portal';

    protected array $commands = [
        PartnerPortalNotifyCommand::class,
        PartnerPortalPruneCommand::class,
    ];

    protected function registerModule(): void
    {
        $this->app->singleton(PortalEvents::class);

        $config = $this->app->make('config');
        $config->set('auth.guards.partner', ['driver' => 'session', 'provider' => 'partner_accounts']);
        $config->set('auth.providers.partner_accounts', ['driver' => 'eloquent', 'model' => PartnerAccount::class]);
    }

    protected function bootModule(): void
    {
        $this->app->make(NotificationKinds::class)->register(new NotificationKind(
            key: PartnerMessaging::NOTIFICATION,
            label: '取引先ポータル: メッセージ',
            forAdministrators: true,
            icon: Heroicon::OutlinedChatBubbleLeftRight,
            color: 'info',
        ));

        // the 担当者 a 取引先 wrote to (user 2026-12-15): every employee may be one, so not for administrators only
        $this->app->make(NotificationKinds::class)->register(new NotificationKind(
            key: PartnerMessaging::STAFF_NOTIFICATION,
            label: '取引先ポータル: 担当取引先からのメッセージ',
            icon: Heroicon::OutlinedChatBubbleLeftRight,
            color: 'info',
        ));

        // はじめてご利用の方: administrators hear of every registration (PP-14)
        $this->app->make(NotificationKinds::class)->register(new NotificationKind(
            key: PartnerRegistration::NOTIFICATION,
            label: '取引先ポータル: 新規登録',
            forAdministrators: true,
            icon: Heroicon::OutlinedUserPlus,
            color: 'success',
        ));

        ThemeAssets::extend('partner-portal::staff.styles');

        // the 取引先's chats under the メッセージ icon of /erp, next to 社内メッセージ (user 2026-12-10): 返信待ち counted
        // (one cache read), asked again when the staff pulse moves — administrators every chat, a 担当者 the chats of
        // their own 取引先 (user 2026-12-15)
        PulseChannels::register('pp', fn (int $userId): string => PortalPulse::staffVersion());
        MessageSources::register(new MessageSource(
            key: 'partners',
            label: '取引先メッセージ',
            icon: Heroicon::OutlinedBuildingStorefront,
            visibleTo: fn (User $user): bool => PartnerMessaging::staffMayUseInbox($user),
            url: fn (): string => PartnerPortalPage::getUrl(['tab' => 'messages'], panel: 'erp'),
            count: fn (User $user): int => PartnerMessaging::awaitingFor($user),
            pulse: 'pp',
        ));

        // a browser signed in here cannot open the staff's /login, nor the other way round (user 2026-12-10)
        SignInSides::register('partner', fn (): string => route('partner.home'));

        // a お知らせ of 共通管理 for 取引先 / 全員 is told to the 取引先's people at its 掲載開始 (user 2026-12-10)
        PortalNoticePublisher::alsoTell(fn (PortalNotice $notice) => $this->app->make(NoticePublisher::class)->publishCompany($notice));

        // 01. 取引先マスタ → 取引先ポータル: the accounts of the 取引先, managed by administrators (user 2026-12-09)
        PartnerAccountsTab::register($this->app->make(RecordTabs::class), $this->app->make(RecordActions::class));

        // the company's work tells the 取引先 (PortalEvents): published 納品書 / 請求書, 注文状況
        $events = fn (): PortalEvents => $this->app->make(PortalEvents::class);
        DeliveryNote::saved(fn (DeliveryNote $note) => $events()->deliveryNoteSaved($note));
        Invoice::saved(fn (Invoice $invoice) => $events()->invoiceSaved($invoice));
        Order::saved(fn (Order $order) => $events()->orderSaved($order));

        PartnerAccount::saved(fn () => PartnerDirectory::forget());
        PartnerAccount::deleted(fn () => PartnerDirectory::forget());

        RateLimiter::for('partner-login', fn (Request $request): array => [
            Limit::perMinute(10)->by('partner-login|'.mb_strtolower((string) $request->input('email')).'|'.$request->ip()),
            Limit::perMinute(30)->by('partner-login|'.$request->ip()),
        ]);
        RateLimiter::for('partner-write', fn (Request $request): Limit => Limit::perMinute(30)
            ->by('partner-write|'.($request->user('partner')?->getAuthIdentifier() ?? $request->ip())));

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command(PartnerPortalNotifyCommand::class)->everyFiveMinutes()->withoutOverlapping();
            $schedule->command(PartnerPortalPruneCommand::class)->dailyAt('03:40');
        });
    }
}
