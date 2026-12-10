<?php

declare(strict_types=1);

namespace Modules\PartnerPortal\Providers;

use App\Modules\ModuleServiceProvider;
use Filament\Support\Icons\Heroicon;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Modules\Core\Application\Auth\SignInSides;
use Modules\Core\Application\Notifications\NotificationKind;
use Modules\Core\Application\Notifications\NotificationKinds;
use Modules\Core\Filament\Records\RecordActions;
use Modules\Core\Filament\Records\RecordTabs;
use Modules\Core\Filament\Support\ThemeAssets;
use Modules\Orders\Models\Order;
use Modules\PartnerPortal\Application\PartnerDirectory;
use Modules\PartnerPortal\Application\PartnerMessaging;
use Modules\PartnerPortal\Application\PortalEvents;
use Modules\PartnerPortal\Console\PartnerPortalNotifyCommand;
use Modules\PartnerPortal\Console\PartnerPortalPruneCommand;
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

        ThemeAssets::extend('partner-portal::staff.styles');

        // a browser signed in here cannot open the staff's /login, nor the other way round (user 2026-12-10)
        SignInSides::register('partner', fn (): string => route('partner.home'));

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
