@extends('partner-portal::layout')

@php
    /** @var array<int, true> $unread published since the account last looked (user 2026-12-15) */
    /** @var \Illuminate\Contracts\Pagination\LengthAwarePaginator<int, \Modules\Sales\Models\Invoice> $invoices */
    /** @var \Modules\PartnerPortal\Application\PortalData $data */
    /** @var bool $payments the payment columns and tabs (hidden for now, PortalFeatures::invoicePaymentsShown()) */
@endphp

@section('title', '請求書')

@section('content')
    <div class="pp-page-head">
        <div class="pp-page-title">
            @include('partner-portal::portal.partials.crumbs', ['crumbs' => [['請求書', null]]])
            <h1>請求書</h1>
        </div>
        <div class="pp-actions">
            <a href="{{ route('partner.export', 'invoices') }}" class="pp-button is-secondary">CSVダウンロード</a>
        </div>
    </div>

    <section class="pp-card">
        <div class="pp-toolbar">
            @if ($payments)
                <span class="pp-tabs">
                    @foreach (['all' => 'すべて', 'outstanding' => '未払い', 'paid' => '支払済'] as $key => $label)
                        <a href="{{ route('partner.invoices', array_filter(['filter' => $key === 'all' ? null : $key, 'month' => $month])) }}" @class(['is-active' => $filter === $key])>{{ $label }}</a>
                    @endforeach
                </span>
            @endif
            <span class="pp-spacer"></span>
            <form method="GET" action="{{ route('partner.invoices') }}">
                @if ($filter !== 'all')
                    <input type="hidden" name="filter" value="{{ $filter }}">
                @endif
                <input class="pp-input" type="month" name="month" value="{{ $month }}" aria-label="請求月" data-autosubmit>
            </form>
        </div>

        @if ($invoices->isEmpty())
            @if (filled($month ?? null) || ($filter ?? 'all') !== 'all')
            <x-core::empty-state class="pp-empty" title="条件に合う請求書はありません" why="選んだ月・区分に当てはまる請求書が見つかりませんでした。" action="すべての請求書を表示" :href="route('partner.invoices')" />
        @else
            <x-core::empty-state class="pp-empty" title="請求書はまだありません" why="請求書が発行されると、ここに表示され、PDFで保存・印刷できます。" action="メッセージで問い合わせる" :href="route('partner.messages')" />
        @endif
        @else
            <div class="pp-table-wrap">
                <table class="pp-table">
                    <thead>
                        <tr>
                            <th>請求書番号</th>
                            <th>請求日</th>
                            <th class="is-num">今回御買上額</th>
                            <th class="is-num">今回御請求額</th>
                            @if ($payments)
                                <th class="is-num">お支払済額</th>
                                <th class="is-num">残額</th>
                                <th>支払期限</th>
                                <th>お支払い状況</th>
                            @endif
                            <th class="is-center">PDF</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($invoices as $invoice)
                            @php($payment = $data->payment($partner, $invoice))
                            <tr class="is-link" data-href="{{ route('partner.invoices.show', $invoice->id) }}">
                                <td class="pp-num"><a href="{{ route('partner.invoices.show', $invoice->id) }}">{{ $invoice->number }}</a>@if (isset($unread[$invoice->id])) <span class="pp-badge is-info">未読</span>@endif</td>
                                <td class="pp-num">{{ $invoice->invoiced_on?->format('Y/m/d') }}</td>
                                <td class="is-num">¥{{ number_format($invoice->purchaseTotal()) }}</td>
                                <td class="is-num">¥{{ number_format($payment['billed']) }}</td>
                                @if ($payments)
                                    <td class="is-num">¥{{ number_format($payment['settled']) }}</td>
                                    <td class="is-num">¥{{ number_format($payment['remaining']) }}</td>
                                    <td class="pp-num">{{ $payment['due']?->format('Y/m/d') ?? '-' }}</td>
                                    <td><span class="pp-badge is-{{ $payment['state']->tone() }}">{{ $payment['state']->label() }}</span></td>
                                @endif
                                <td class="is-center"><a href="{{ route('partner.invoices.pdf', $invoice->id) }}" target="_blank" rel="noopener" class="pp-button is-secondary is-small">PDF</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @include('partner-portal::portal.partials.pager', ['items' => $invoices])
        @endif
    </section>
@endsection
