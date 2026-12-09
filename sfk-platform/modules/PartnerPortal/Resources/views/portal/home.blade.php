@extends('partner-portal::layout')

@php
    /** @var array<string, mixed> $summary */
    /** @var \Modules\PartnerPortal\Models\PartnerThread|null $thread */
    use Modules\PartnerPortal\Domain\OrderStage;
    $hour = (int) now()->format('G');
    $greeting = match (true) {
        $hour >= 4 && $hour < 11 => 'おはようございます',
        $hour >= 11 && $hour < 18 => 'こんにちは',
        default => 'こんばんは',
    };
    $billing = $portalAccount->can_view_billing;
@endphp

@section('title', 'ホーム')

@section('content')
    <section class="pp-hello" aria-label="ようこそ">
        <div>
            <p class="pp-num">{{ now()->locale('ja')->isoFormat('YYYY年M月D日（ddd）') }}</p>
            <h1>{{ $greeting }}、{{ $portalAccount->name }} 様 <small>{{ $portalPartner->name }}</small></h1>
        </div>
        <div class="pp-hello-actions">
            <a href="{{ route('partner.messages') }}" class="pp-button">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M7.5 8.25h9m-9 3H12m-9.75 1.51c0 1.6 1.123 2.994 2.707 3.227 1.129.166 2.27.293 3.423.379.35.026.67.21.865.501L12 21l2.755-4.133a1.14 1.14 0 0 1 .865-.501 48.172 48.172 0 0 0 3.423-.379c1.584-.233 2.707-1.626 2.707-3.228V6.741c0-1.602-1.123-2.995-2.707-3.228A48.394 48.394 0 0 0 12 3c-2.392 0-4.744.175-7.043.513C3.373 3.746 2.25 5.14 2.25 6.741v6.018Z" /></svg>
                お問い合わせ
            </a>
        </div>
    </section>

    @foreach ($summary['notices'] as $notice)
        @if ($notice->is_important)
            <a href="{{ route('partner.notices.show', $notice) }}" class="pp-alert is-danger">
                <strong>【重要】{{ $notice->title }}</strong>
            </a>
        @endif
    @endforeach

    <div class="pp-stats">
        @if ($portalPartner->is_customer)
            <a href="{{ route('partner.orders') }}" class="pp-stat">
                <span>進行中のご注文</span>
                <strong>{{ number_format($summary['open_orders']) }}<small>件</small></strong>
                <em>7日以内に納期: {{ number_format($summary['due_soon']) }}件</em>
            </a>
            <a href="{{ route('partner.delivery-notes') }}" class="pp-stat">
                <span>今月の納品書</span>
                <strong>{{ number_format($summary['month_deliveries']) }}<small>件</small></strong>
            </a>
            @if ($billing)
                <a href="{{ route('partner.invoices', ['filter' => 'outstanding']) }}" @class(['pp-stat', 'is-danger' => $summary['overdue'] > 0])>
                    <span>未払いのご請求</span>
                    <strong>¥{{ number_format($summary['outstanding']) }}</strong>
                    <em>
                        {{ number_format($summary['outstanding_count']) }}件
                        @if ($summary['overdue'] > 0)
                            ・期限超過 ¥{{ number_format($summary['overdue']) }}
                        @elseif ($summary['next_due'] !== null)
                            ・次回期限 {{ $summary['next_due']['due']->format('Y/m/d') }}
                        @endif
                    </em>
                </a>
                @if ($summary['balance'] !== null)
                    <a href="{{ route('partner.statement') }}" class="pp-stat">
                        <span>売掛残高（最新の締め）</span>
                        <strong>¥{{ number_format((int) $summary['balance']) }}</strong>
                    </a>
                @endif
            @endif
        @endif
        @if ($portalPartner->is_supplier)
            <a href="{{ route('partner.purchases') }}" class="pp-stat">
                <span>今月の納品実績</span>
                <strong>¥{{ number_format($summary['month_purchases']) }}</strong>
                <em>{{ number_format($summary['month_purchase_count']) }}件</em>
            </a>
            @if ($billing)
                <a href="{{ route('partner.payments') }}" class="pp-stat">
                    <span>前回のお支払い</span>
                    @if ($summary['last_payment'] !== null)
                        <strong>¥{{ number_format($summary['last_payment']->amount) }}</strong>
                        <em>{{ ($summary['last_payment']->withdrawn_on ?? $summary['last_payment']->payment->paid_on)->format('Y/m/d') }}</em>
                    @else
                        <strong>-</strong>
                    @endif
                </a>
                @if ($summary['payable'] !== null)
                    <a href="{{ route('partner.payments') }}" class="pp-stat">
                        <span>未払残高（当社から）</span>
                        <strong>¥{{ number_format((int) $summary['payable']) }}</strong>
                    </a>
                @endif
            @endif
        @endif
    </div>

    <div class="pp-grid is-2">
        @if ($portalPartner->is_customer)
            <section class="pp-card">
                <header class="pp-card-head">
                    <h2>進行中のご注文</h2>
                    <a href="{{ route('partner.orders') }}">すべて表示</a>
                </header>
                @if ($summary['recent_orders']->isEmpty())
                    <p class="pp-empty">進行中のご注文はありません。</p>
                @else
                    <ul class="pp-list">
                        @foreach ($summary['recent_orders'] as $order)
                            @php($stage = OrderStage::of($order->status, $order->quantity === null ? null : (float) $order->quantity, (float) $order->sold_quantity))
                            <li>
                                <a href="{{ route('partner.orders.show', $order->id) }}" class="pp-row">
                                    <span class="pp-row-main">
                                        <strong>{{ $order->product_name ?: $order->order_number }}</strong>
                                        <span class="pp-num">{{ $order->order_number }}@if ($order->due_date) ・納期 {{ $order->due_date->format('Y/m/d') }}@endif</span>
                                    </span>
                                    <span class="pp-badge is-info">{{ $stage->label() }}</span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            <section class="pp-card">
                <header class="pp-card-head">
                    <h2>最近の納品書</h2>
                    <a href="{{ route('partner.delivery-notes') }}">すべて表示</a>
                </header>
                @if ($summary['recent_documents']->isEmpty())
                    <p class="pp-empty">納品書はまだありません。</p>
                @else
                    <ul class="pp-list">
                        @foreach ($summary['recent_documents'] as $note)
                            <li>
                                <a href="{{ route('partner.delivery-notes.show', $note->id) }}" class="pp-row">
                                    <span class="pp-row-main">
                                        <strong>納品書 No.{{ $note->number }}</strong>
                                        <span class="pp-num">{{ $note->sold_on?->format('Y/m/d') }}</span>
                                    </span>
                                    <span class="pp-row-side">¥{{ number_format((int) $note->subtotal + (int) $note->tax_total) }}</span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        @endif

        <section class="pp-card">
            <header class="pp-card-head">
                <h2>メッセージ</h2>
                <a href="{{ route('partner.messages') }}">開く</a>
            </header>
            <div class="pp-card-body">
                @if ($thread === null || $thread->last_message_at === null)
                    <p class="pp-muted">メッセージはまだありません。</p>
                @elseif ($thread->isUnreadByPartner())
                    <p><span class="pp-badge is-danger">未読</span> {{ config('partner-portal.company.name') }}から新しいメッセージが届いています（{{ $thread->last_message_at->format('Y/m/d H:i') }}）。</p>
                @elseif ($thread->awaitsReply())
                    <p><span class="pp-badge is-warning">回答待ち</span> お問い合わせを受け付けました（{{ $thread->last_message_at->format('Y/m/d H:i') }}）。</p>
                @else
                    <p class="pp-num pp-muted">最終のやり取り: {{ $thread->last_message_at->format('Y/m/d H:i') }}</p>
                @endif
            </div>
        </section>

        <section class="pp-card">
            <header class="pp-card-head">
                <h2>お知らせ</h2>
                <a href="{{ route('partner.notices') }}">すべて表示</a>
            </header>
            @if ($summary['notices']->isEmpty())
                <p class="pp-empty">お知らせはありません。</p>
            @else
                <ul class="pp-list">
                    @foreach ($summary['notices'] as $notice)
                        <li>
                            <a href="{{ route('partner.notices.show', $notice) }}" @class(['pp-row', 'is-important' => $notice->is_important])>
                                <span class="pp-row-main"><strong>{{ $notice->title }}</strong></span>
                                <span class="pp-row-side">{{ $notice->published_at->format('Y/m/d') }}</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>
@endsection
