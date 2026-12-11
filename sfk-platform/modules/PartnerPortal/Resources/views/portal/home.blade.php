@extends('partner-portal::layout')

{{--
    ホーム of the 取引先ポータル (user 2026-12-11, PP-13): readable at a glance at any age. The greeting names the company
    (never a person); お知らせ take two thirds (date + title, the title opens the notice); the other third holds one big
    button per page the 取引先 comes for — メッセージ (with the number of new ones, kept current by the pulse), 納品書,
    請求書 (suppliers: 納品実績, 入金状況) — icon, the menu's own words and ›. No figures. On tablets and phones the
    buttons come first.
--}}

@php
    /** @var list<\Modules\PartnerPortal\Application\NoticeEntry> $notices */
    /** @var int $unreadMessages */
    $hour = (int) now()->format('G');
    $greeting = match (true) {
        $hour >= 4 && $hour < 11 => 'おはようございます',
        $hour >= 11 && $hour < 18 => 'こんにちは',
        default => 'こんばんは',
    };
    $billing = $portalAccount->can_view_billing;
    $icons = [
        'message' => 'M8.625 9.75a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Zm0 0H8.25m4.125 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Zm0 0H12m4.125 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Zm0 0h-.375m-13.5 3.01c0 1.6 1.123 2.994 2.707 3.227 1.087.16 2.185.283 3.293.369V21l4.184-4.183a1.14 1.14 0 0 1 .778-.332 48.294 48.294 0 0 0 5.83-.498c1.585-.233 2.708-1.626 2.708-3.228V6.741c0-1.602-1.123-2.995-2.707-3.228A48.394 48.394 0 0 0 12 3c-2.392 0-4.744.175-7.043.513C3.373 3.746 2.25 5.14 2.25 6.741v6.018Z',
        'truck' => 'M8.25 18.75a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m3 0h6m-9 0H3.375a1.125 1.125 0 0 1-1.125-1.125V14.25m17.25 4.5a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m3 0h1.125c.621 0 1.129-.504 1.09-1.124a17.902 17.902 0 0 0-3.213-9.193 2.056 2.056 0 0 0-1.58-.86H14.25M16.5 18.75h-2.25m0-11.177v-.958c0-.568-.422-1.048-.987-1.106a48.554 48.554 0 0 0-10.026 0 1.106 1.106 0 0 0-.987 1.106v7.635m12-6.677v6.677m0 4.5v-4.5m0 0h-12',
        'invoice' => 'M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z',
        'money' => 'M2.25 18.75a60.07 60.07 0 0 1 15.797 2.101c.727.198 1.453-.342 1.453-1.096V18.75M3.75 4.5v.75A.75.75 0 0 1 3 6h-.75m0 0v-.375c0-.621.504-1.125 1.125-1.125H20.25M2.25 6v9m18-10.5v.75c0 .414.336.75.75.75h.75m-1.5-1.5h.375c.621 0 1.125.504 1.125 1.125v9.75c0 .621-.504 1.125-1.125 1.125h-.375m1.5-1.5H21a.75.75 0 0 0-.75.75v.75m0 0H3.75m0 0h-.375a1.125 1.125 0 0 1-1.125-1.125V15m1.5 1.5v-.75A.75.75 0 0 0 3 15h-.75M15 10.5a3 3 0 1 1-6 0 3 3 0 0 1 6 0Zm3 0h.008v.008H18V10.5Zm-12 0h.008v.008H6V10.5Z',
    ];
    // the pages, in the menu's words: route, label, icon, live count
    $tiles = [['partner.messages', 'メッセージ', 'message', 'messages']];
    if ($portalPartner->is_customer) {
        $tiles[] = ['partner.delivery-notes', '納品書', 'truck', null];
        if ($billing) {
            $tiles[] = ['partner.invoices', '請求書', 'invoice', null];
        }
    }
    if ($portalPartner->is_supplier) {
        $tiles[] = ['partner.purchases', '納品実績', 'truck', null];
        if ($billing) {
            $tiles[] = ['partner.payments', '入金状況', 'money', null];
        }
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
            <section class="pp-card pp-home-card" aria-labelledby="pp-home-notices">
                <header class="pp-home-head">
                    <h2 id="pp-home-notices">お知らせ</h2>
                </header>
                @if ($notices === [])
                    <p class="pp-home-empty">お知らせはありません。</p>
                @else
                    <ul class="pp-home-notices">
                        @foreach ($notices as $notice)
                            <li>
                                <time class="pp-home-date" datetime="{{ $notice->publishedAt->format('Y-m-d') }}">{{ $notice->publishedAt->format('Y年n月j日') }}</time>
                                <span class="pp-home-title">
                                    @if ($notice->isImportant)
                                        <span class="pp-home-tag is-important">重要</span>
                                    @endif
                                    <a href="{{ $notice->url() }}" class="pp-home-link">{{ $notice->title }}</a>
                                    @if ($notice->isUnread)
                                        <span class="pp-home-tag is-new">未読</span>
                                    @endif
                                </span>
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
                    <a href="{{ route($route) }}" class="pp-home-tile">
                        <span class="pp-home-tile-icon">
                            <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.6" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $icons[$icon] }}" /></svg>
                            @if ($badge === 'messages')
                                <span class="pp-home-tile-count" data-badge="messages" title="新着メッセージ" @if ($unreadMessages === 0) hidden @endif>{{ $unreadMessages > 99 ? '99+' : $unreadMessages }}</span>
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
