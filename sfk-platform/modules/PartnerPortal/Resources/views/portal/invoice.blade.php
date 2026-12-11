@extends('partner-portal::layout')

@php
    /** @var \Modules\Sales\Models\Invoice $invoice */
    /** @var array{billed: int, settled: int, remaining: int, due: \DateTimeImmutable|null, state: \Modules\PartnerPortal\Domain\PaymentState} $payment */
    use Modules\PartnerPortal\Application\PortalData;
    $breakdown = $invoice->taxBreakdown();
    // お支払済額 / 残額 / 支払期限 / お支払い状況 / お支払い履歴: hidden for now (PortalFeatures::invoicePaymentsShown(),
    // user 2026-12-11); the 請求書's own figures (前回御請求額 … 今回御請求額) stay as printed
    $payments = \Modules\PartnerPortal\Application\PortalFeatures::invoicePaymentsShown();
    $receipts = $payments ? ($invoice->receipt?->lines->sortBy('received_on') ?? collect()) : collect();
@endphp

@section('title', '請求書 No.'.$invoice->number)

@section('content')
    <div class="pp-page-head">
        <div class="pp-page-title">
            @include('partner-portal::portal.partials.crumbs', ['crumbs' => [['請求書', route('partner.invoices')], ['No.'.$invoice->number, null]]])
            <h1>請求書 No.{{ $invoice->number }} @if ($payments)<span class="pp-badge is-{{ $payment['state']->tone() }}">{{ $payment['state']->label() }}</span>@endif</h1>
        </div>
        <div class="pp-actions">
            <a href="{{ route('partner.messages', ['about' => '請求書 No.'.$invoice->number]) }}" class="pp-button is-secondary">問い合わせる</a>
            <a href="{{ route('partner.invoices.pdf', $invoice->id) }}" target="_blank" rel="noopener" class="pp-button">PDFをダウンロード</a>
        </div>
    </div>

    <section class="pp-card">
        <header class="pp-card-head"><h2>ご請求の内容</h2></header>
        <div class="pp-card-body">
            <dl class="pp-facts">
                <div><dt>請求日</dt><dd>{{ $invoice->invoiced_on?->format('Y年n月j日') ?? '-' }}</dd></div>
                <div><dt>今回御請求額</dt><dd class="is-strong">¥{{ number_format($payment['billed']) }}</dd></div>
                @if ($payments)
                    <div><dt>お支払済額</dt><dd>¥{{ number_format($payment['settled']) }}</dd></div>
                    <div><dt>残額</dt><dd @class(['is-strong' => $payment['remaining'] > 0])>¥{{ number_format($payment['remaining']) }}</dd></div>
                    <div><dt>支払期限</dt><dd>{{ $payment['due']?->format('Y年n月j日') ?? '-' }}</dd></div>
                @endif
                @if (filled($invoice->registration_number))
                    <div><dt>登録番号</dt><dd>{{ $invoice->registration_number }}</dd></div>
                @endif
            </dl>
        </div>
        <div class="pp-statement">
            <div><span>前回御請求額</span><strong>¥{{ number_format($invoice->previous_amount) }}</strong></div>
            <div><span>ご入金額</span><strong>¥{{ number_format($invoice->received_amount) }}</strong></div>
            <div><span>繰越金額</span><strong>¥{{ number_format($invoice->carried_amount) }}</strong></div>
            <div><span>今回御買上額（税込）</span><strong>¥{{ number_format($invoice->purchaseTotal()) }}</strong></div>
            <div><span>今回御請求額</span><strong>¥{{ number_format($invoice->billed_total) }}</strong></div>
        </div>
    </section>

    <section class="pp-card">
        <header class="pp-card-head"><h2>明細</h2></header>
        <div class="pp-table-wrap">
            <table class="pp-table">
                <thead>
                    <tr><th>日付</th><th>伝票番号</th><th>注番</th><th>品名</th><th class="is-num">数量</th><th>単位</th><th class="is-num">単価</th><th class="is-num">金額</th><th class="is-center">税率</th></tr>
                </thead>
                <tbody>
                    @foreach ($invoice->lines as $line)
                        <tr>
                            <td class="pp-num">{{ $line->getAttribute('line_date') ? \Illuminate\Support\Carbon::parse($line->getAttribute('line_date'))->format('Y/m/d') : '' }}</td>
                            <td class="pp-num">{{ $line->slip_number }}</td>
                            <td class="pp-num">{{ $line->getAttribute('order_number') }}</td>
                            <td class="is-wrap">{{ $line->getAttribute('product_name') }}</td>
                            <td class="is-num">{{ PortalData::number($line->getAttribute('quantity')) }}</td>
                            <td>{{ $line->getAttribute('unit') }}</td>
                            <td class="is-num">{{ PortalData::number($line->getAttribute('unit_price')) }}</td>
                            <td class="is-num">¥{{ number_format((int) $line->getAttribute('amount')) }}</td>
                            <td class="is-center">{{ $line->getAttribute('tax_rate') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="pp-totals">
            <div><span>小計（税抜）</span><span>¥{{ number_format($breakdown->subtotal()) }}</span></div>
            <div><span>消費税</span><span>¥{{ number_format($breakdown->tax()) }}</span></div>
            <div class="is-total"><span>今回御買上額</span><span>¥{{ number_format($breakdown->subtotal() + $breakdown->tax()) }}</span></div>
        </div>
    </section>

    @if ($receipts->isNotEmpty())
        <section class="pp-card">
            <header class="pp-card-head"><h2>お支払い履歴</h2></header>
            <div class="pp-table-wrap">
                <table class="pp-table">
                    <thead>
                        <tr><th>支払日</th><th>金種</th><th class="is-num">支払額</th><th class="is-num">手数料</th><th class="is-num">値引</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($receipts as $line)
                            <tr>
                                <td class="pp-num">{{ $line->received_on?->format('Y/m/d') }}</td>
                                <td>{{ $line->method }}</td>
                                <td class="is-num">¥{{ number_format($line->amount) }}</td>
                                <td class="is-num">¥{{ number_format($line->fee) }}</td>
                                <td class="is-num">¥{{ number_format($line->discount) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif
@endsection
