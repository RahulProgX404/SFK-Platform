@php
    /** @var \Modules\PartnerPortal\Models\PartnerAccount|null $portalAccount */
    /** @var \Modules\MasterData\Models\Partner|null $portalPartner */
    $company = (string) config('partner-portal.company.name');
    // パスワードの変更 at the first sign-in shows no menu: nothing else opens yet
    $signedIn = isset($portalAccount, $portalPartner) && ! $portalAccount->must_change_password;
    $nav = [];
    if ($signedIn) {
        $billing = $portalAccount->can_view_billing;
        $nav[] = ['partner.home', 'ホーム', ['partner.home']];
        if ($portalPartner->is_customer) {
            // 注文状況 hidden for now, 取引明細 removed (user 2026-12-11, PP-13)
            if (\Modules\PartnerPortal\Application\PortalFeatures::ordersShown()) {
                $nav[] = ['partner.orders', '注文状況', ['partner.orders', 'partner.orders.*']];
            }
            $nav[] = ['partner.delivery-notes', '納品書', ['partner.delivery-notes', 'partner.delivery-notes.*']];
            if ($billing) {
                $nav[] = ['partner.invoices', '請求書', ['partner.invoices', 'partner.invoices.*']];
            }
        }
        if ($portalPartner->is_supplier) {
            $nav[] = ['partner.purchases', '納品実績', ['partner.purchases']];
            if ($billing) {
                $nav[] = ['partner.payments', '入金状況', ['partner.payments']];
            }
        }
        $nav[] = ['partner.messages', 'メッセージ', ['partner.messages']];
        $nav[] = ['partner.notices', 'お知らせ', ['partner.notices', 'partner.notices.*']];

        // ホーム counted them by kind already for its 納品書 / 請求書 buttons
        $unreadByKind ??= \Modules\PartnerPortal\Application\PartnerNotifier::unreadByKind($portalAccount);
        $unreadNotifications = array_sum($unreadByKind);
        // ホーム counted them already for its メッセージ button
        $unreadMessages ??= \Modules\PartnerPortal\Application\PartnerMessaging::unreadByPartner(\Modules\PartnerPortal\Models\PartnerThread::query()->firstWhere('partner_id', $portalPartner->id));
        // 未読 お知らせ on their tab (user 2026-12-10)
        $unreadNotices = app(\Modules\PartnerPortal\Application\NoticeFeed::class)->unreadCount($portalAccount, $portalPartner);
    }
@endphp
<!DOCTYPE html>
<html lang="ja">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="color-scheme" content="light">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title', '取引先ポータル') | {{ $company }} 取引先ポータル</title>
    <link rel="stylesheet" href="{{ \App\Modules\Filament\BasePanelProvider::FONT_STYLESHEET }}">
    <link rel="stylesheet" href="{{ \Modules\PartnerPortal\Http\Controllers\PortalAssetController::url('portal.css') }}">
    {{-- the states of every screen: offline, errors, slow network, session, drafts (Core StateAssets) --}}
    {!! \Modules\Core\Http\StateAssets::headTags() !!}
    <script src="{{ \Modules\PartnerPortal\Http\Controllers\PortalAssetController::url('portal.js') }}" defer></script>
</head>
<body @if ($signedIn) data-pulse="{{ \Modules\PartnerPortal\Application\PortalPulse::url($portalAccount) }}" data-badges="{{ route('partner.badges') }}" data-pulse-seconds="{{ (int) config('partner-portal.pulse_seconds', 8) }}" @endif>
    @if ($signedIn)
        <header class="pp-header">
            <div class="pp-header-bar">
                <a href="{{ route('partner.home') }}" class="pp-brand">
                    <span class="pp-brand-mark" aria-hidden="true">{{ mb_substr($company, 0, 2) }}</span>
                    <span>
                        <strong>{{ $company }}</strong>
                        <small>取引先ポータル</small>
                    </span>
                </a>
                <div class="pp-header-tools">
                    <a href="{{ route('partner.messages') }}" class="pp-icon-button is-message" title="メッセージ" data-news-for="messages" data-news="{{ $unreadMessages > 0 ? '1' : '0' }}">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.6" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M8.625 12a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Zm0 0H8.25m4.125 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Zm0 0H12m4.125 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Zm0 0h-.375M21 12c0 4.556-4.03 8.25-9 8.25a9.764 9.764 0 0 1-2.555-.337A5.972 5.972 0 0 1 5.41 20.97a5.969 5.969 0 0 1-.474-.065 4.48 4.48 0 0 0 .978-2.025c.09-.457-.133-.901-.467-1.226C3.93 16.178 3 14.189 3 12c0-4.556 4.03-8.25 9-8.25s9 3.694 9 8.25Z" /></svg>
                        <span class="pp-sr">メッセージ</span>
                        <span class="pp-dot" data-badge="messages" @if ($unreadMessages === 0) hidden @endif>{{ $unreadMessages > 99 ? '99+' : $unreadMessages }}</span>
                    </a>
                    <a href="{{ route('partner.notifications') }}" class="pp-icon-button is-bell" title="通知" data-news-for="notifications" data-news="{{ $unreadNotifications > 0 ? '1' : '0' }}">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.6" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M14.857 17.082a23.848 23.848 0 0 0 5.454-1.31A8.967 8.967 0 0 1 18 9.75V9A6 6 0 0 0 6 9v.75a8.967 8.967 0 0 1-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 0 1-5.714 0m5.714 0a3 3 0 1 1-5.714 0" /></svg>
                        <span class="pp-sr">通知</span>
                        <span class="pp-dot" data-badge="notifications" @if ($unreadNotifications === 0) hidden @endif>{{ $unreadNotifications > 99 ? '99+' : $unreadNotifications }}</span>
                    </a>
                    {{-- the company, never the person's name (user 2026-12-11, PP-13) --}}
                    <details class="pp-user">
                        <summary>
                            <span class="pp-avatar" aria-hidden="true"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.6" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 21h16.5M4.5 3h15M5.25 3v18m13.5-18v18M9 6.75h1.5m-1.5 3h1.5m-1.5 3h1.5m3-6H15m-1.5 3H15m-1.5 3H15M9 21v-3.375c0-.621.504-1.125 1.125-1.125h3.75c.621 0 1.125.504 1.125 1.125V21" /></svg></span>
                            <span class="pp-user-name">{{ $portalPartner->name }} 様</span>
                        </summary>
                        <div class="pp-menu">
                            <div class="pp-menu-head">
                                <strong>{{ $portalPartner->name }}</strong>
                                <span>{{ $portalAccount->email }}</span>
                            </div>
                            <a href="{{ route('partner.account') }}">アカウント設定</a>
                            <a href="{{ route('partner.notifications') }}">通知</a>
                            <form method="POST" action="{{ route('partner.logout') }}">
                                @csrf
                                <button type="submit">ログアウト</button>
                            </form>
                        </div>
                    </details>
                </div>
            </div>
            <nav class="pp-nav" aria-label="メニュー">
                <ul>
                    @foreach ($nav as [$route, $label, $patterns])
                        <li>
                            <a href="{{ route($route) }}" @class(['is-active' => request()->routeIs(...$patterns)])>
                                {{ $label }}
                                @if ($route === 'partner.messages')
                                    <span class="pp-count" data-badge="messages" @if ($unreadMessages === 0) hidden @endif>{{ $unreadMessages > 99 ? '99+' : $unreadMessages }}</span>
                                @elseif ($route === 'partner.notices')
                                    <span class="pp-count" data-badge="notices" @if ($unreadNotices === 0) hidden @endif>{{ $unreadNotices > 99 ? '99+' : $unreadNotices }}</span>
                                @endif
                            </a>
                        </li>
                    @endforeach
                </ul>
            </nav>
        </header>

        <main class="pp-main">
            @if (session('status'))
                <div class="pp-alert is-success" role="status">{{ session('status') }}</div>
            @endif
            @yield('content')
        </main>

        <footer class="pp-footer">© {{ now()->year }} {{ $company }}</footer>
    @else
        @yield('content')
    @endif
</body>
</html>
