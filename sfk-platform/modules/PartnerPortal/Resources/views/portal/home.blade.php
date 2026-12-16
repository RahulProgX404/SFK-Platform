@extends('partner-portal::layout')

{{--
    ホーム of the 取引先ポータル (user 2026-12-11, PP-13): readable at a glance at any age. The greeting names the company
    (never a person); お知らせ take two thirds (date + title, the title opens the notice); the other third holds one big
    button per page the 取引先 comes for — メッセージ (with the number of new ones, kept current by the pulse), 納品書,
    請求書 (suppliers: 納品実績, 入金状況) — icon, the menu's own words and ›. 納品書 / 請求書 carry the number published since
    the account last looked, 未読 お知らせ are highlighted (user 2026-12-15); no other figures. On tablets and phones the
    buttons come first.

    Seen, not read (user 2026-12-15: understood at a glance at 70): each button's picture acts out what is behind it —
    the speech bubble types, the truck drives, lines are written on the 請求書, a coin drops into the box — the buttons
    taking turns from the top (`--pp-i`), counts pulse. The eye is always drawn to お知らせ (user 2026-12-15): its frame
    glows, its megaphone sways and a pointing hand taps the first 未読 one (with nothing new anywhere the newest; while
    only messages / 通知 / documents are new, no hand at all); every row is one big link
    with a › that nudges; on tablets and phones it comes first. Styles and timing: portal.css (「ホーム: seen, not
    read」), stopped on hover and for reduced motion.
--}}

@php
    /** @var list<\Modules\PartnerPortal\Application\NoticeEntry> $notices */
    /** @var int $unreadMessages */
    /** @var array<string, int> $unreadByKind */
    $hour = (int) now()->format('G');
    $greeting = match (true) {
        $hour >= 4 && $hour < 11 => 'おはようございます',
        $hour >= 11 && $hour < 18 => 'こんにちは',
        default => 'こんばんは',
    };
    $billing = $portalAccount->can_view_billing;
    $hasUnreadNotice = collect($notices)->contains(fn ($notice): bool => $notice->isUnread);
    // the pages, in the menu's words: route, label, icon, live count (badge key, count, its tooltip)
    $tiles = [['partner.messages', 'メッセージ', 'message', ['messages', $unreadMessages, '新着メッセージ']]];
    if ($portalPartner->is_customer) {
        $tiles[] = ['partner.delivery-notes', '納品書', 'truck', ['delivery-notes', $unreadByKind[\Modules\PartnerPortal\Domain\PartnerNotificationKind::DeliveryNote->value] ?? 0, '未読の納品書']];
        if ($billing) {
            $tiles[] = ['partner.invoices', '請求書', 'invoice', ['invoices', $unreadByKind[\Modules\PartnerPortal\Domain\PartnerNotificationKind::Invoice->value] ?? 0, '未読の請求書']];
        }
    }
    if ($portalPartner->is_supplier) {
        $tiles[] = ['partner.purchases', '納品実績', 'truck', null];
        if ($billing) {
            $tiles[] = ['partner.payments', '入金状況', 'money', null];
        }
    }
    // the hand taps the first 未読 お知らせ; with nothing new anywhere, the newest; never while only other things are new
    // (messages, 通知, documents — user 2026-12-15): then no hand at all
    $pointAt = null;
    foreach ($notices as $index => $notice) {
        if ($notice->isUnread) {
            $pointAt = $index;
            break;
        }
    }
    $otherNews = $unreadMessages > 0 || array_sum($unreadByKind) > 0;
    $fallback = $pointAt === null && ! $otherNews && $notices !== [];
    if ($fallback) {
        $pointAt = 0;
    }
@endphp

@section('title', 'ホーム')

@section('content')
    <div class="pp-home">
        <section class="pp-hello pp-home-hello" aria-label="ようこそ">
            <div>
                <p class="pp-num">{{ now()->locale('ja')->isoFormat('YYYY年M月D日（ddd）') }}</p>
                <h1>{{ $greeting }}、{{ $portalPartner->name }} 様</h1>
            </div>
        </section>

        <div class="pp-home-grid">
            <section class="pp-card pp-home-card is-notices" aria-labelledby="pp-home-notices">
                <header class="pp-home-head">
                    {{-- a megaphone that sways (stronger while a notice is 未読) --}}
                    <span class="pp-home-head-icon" data-news-for="notices" data-news="{{ $hasUnreadNotice ? '1' : '0' }}" aria-hidden="true">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3.5 10v4a1 1 0 0 0 1 1H7l7 4.5v-15L7 9H4.5a1 1 0 0 0-1 1Z" /><path d="M8 15.2l1.2 4.3a1 1 0 0 0 1 .7h1.3" /><path class="pp-home-wave" d="M17.5 9a4.5 4.5 0 0 1 0 6" /><path class="pp-home-wave is-far" d="M19.8 6.6a8 8 0 0 1 0 10.8" /></svg>
                    </span>
                    <h2 id="pp-home-notices">お知らせ</h2>
                </header>
                @if ($notices === [])
                    <x-core::empty-state class="pp-home-empty" title="お知らせはありません" why="当社からのお知らせが掲載されると、ここに表示されます。" action="メッセージを送る" :href="route('partner.messages')" />
                @else
                    <ul class="pp-home-notices">
                        @foreach ($notices as $notice)
                            <li @class(['is-unread' => $notice->isUnread])>
                                <time class="pp-home-date" datetime="{{ $notice->publishedAt->format('Y-m-d') }}">{{ $notice->publishedAt->format('Y年n月j日') }}</time>
                                <span class="pp-home-title">
                                    @if ($notice->isImportant)
                                        <span class="pp-home-tag is-important">重要</span>
                                    @endif
                                    {{-- the link covers the whole row (::after), a big target --}}
                                    <a href="{{ $notice->url() }}" class="pp-home-link">{{ $notice->title }}</a>
                                    @if ($notice->isUnread)
                                        <span class="pp-home-tag is-new">未読</span>
                                    @endif
                                </span>
                                <span class="pp-home-row-go" aria-hidden="true">›</span>
                                @if ($loop->index === $pointAt)
                                    {{-- "look here, press here", without words --}}
                                    <span class="pp-home-hand" aria-hidden="true" @if ($fallback) data-hand-fallback @endif>
                                        <span class="pp-home-hand-dot"></span>
                                        @include('core::partials.tap-hand')
                                    </span>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                    <div class="pp-home-foot">
                        <a href="{{ route('partner.notices') }}" class="pp-button is-secondary is-large">すべてのお知らせを見る</a>
                    </div>
                @endif
            </section>

            <nav class="pp-home-tiles" aria-label="ページ">
                @foreach ($tiles as [$route, $label, $icon, $badge])
                    @php($count = $badge === null ? 0 : $badge[1])
                    <a href="{{ route($route) }}" class="pp-home-tile" style="--pp-i: {{ $loop->index }}" @if ($badge !== null) data-news-for="{{ $badge[0] }}" @endif data-news="{{ $count > 0 ? '1' : '0' }}">
                        <span class="pp-home-tile-icon is-{{ $icon }}">
                            {{-- each picture acts out its page (portal.css): parts with pp-ti-* move --}}
                            @switch($icon)
                                @case('message')
                                    <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.6" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round">
                                        <path class="pp-ti-bubble" d="M4.5 4.5h15A2 2 0 0 1 21.5 6.5v9a2 2 0 0 1-2 2H11l-4.5 3.5v-3.5h-2a2 2 0 0 1-2-2v-9a2 2 0 0 1 2-2Z" />
                                        <circle class="pp-ti-dot" cx="8" cy="11" r="1.3" fill="currentColor" stroke="none" />
                                        <circle class="pp-ti-dot is-2" cx="12" cy="11" r="1.3" fill="currentColor" stroke="none" />
                                        <circle class="pp-ti-dot is-3" cx="16" cy="11" r="1.3" fill="currentColor" stroke="none" />
                                    </svg>
                                    @break
                                @case('truck')
                                    <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.6" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round">
                                        <path class="pp-ti-speed" d="M.8 9.5h2.4M.3 12.5h2.9M.8 15.5h2.4" />
                                        <g class="pp-ti-truck">
                                            <rect x="4.5" y="6.5" width="10" height="9.5" rx="1" />
                                            <path d="M14.5 9.5h3.6l3.4 3.8V16h-7Z" />
                                            <path d="M16.6 9.5v3.8h4.9" />
                                            <circle cx="8" cy="17.3" r="1.9" fill="#ffffff" />
                                            <circle cx="18" cy="17.3" r="1.9" fill="#ffffff" />
                                        </g>
                                        <path d="M3 20.5h19" stroke-dasharray="2.5 2" class="pp-ti-road" />
                                    </svg>
                                    @break
                                @case('invoice')
                                    <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.6" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="M6.5 2.5h8l4.5 4.5v13a1.5 1.5 0 0 1-1.5 1.5h-11A1.5 1.5 0 0 1 5 20V4a1.5 1.5 0 0 1 1.5-1.5Z" />
                                        <path d="M14.5 2.5V7H19" />
                                        <path class="pp-ti-line" pathLength="1" d="M8 11h8" />
                                        <path class="pp-ti-line is-2" pathLength="1" d="M8 14h8" />
                                        <path class="pp-ti-line is-3" pathLength="1" d="M8 17h5" />
                                    </svg>
                                    @break
                                @default
                                    <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.6" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round">
                                        <g class="pp-ti-coin">
                                            <circle cx="12" cy="6.8" r="4.8" fill="#ffffff" />
                                            <text x="12" y="9.3" text-anchor="middle" font-size="7" font-weight="700" fill="currentColor" stroke="none">¥</text>
                                        </g>
                                        <path d="M3 13.5h18v5.5a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2Z" fill="#ffffff" />
                                        <path d="M8.5 13.5h7" stroke-width="2.4" />
                                    </svg>
                            @endswitch
                            @if ($badge !== null)
                                @php([$key, , $tip] = $badge)
                                <span class="pp-home-tile-count" data-badge="{{ $key }}" title="{{ $tip }}" @if ($count === 0) hidden @endif>{{ $count > 99 ? '99+' : $count }}</span>
                            @endif
                        </span>
                        <span class="pp-home-tile-label">{{ $label }}</span>
                        <span class="pp-home-tile-go" aria-hidden="true">›</span>
                    </a>
                @endforeach
            </nav>
        </div>
    </div>
@endsection
