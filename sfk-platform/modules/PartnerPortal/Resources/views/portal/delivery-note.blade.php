@extends('partner-portal::layout')

@php
    /** @var \Modules\Sales\Models\DeliveryNote $note */
    use Modules\PartnerPortal\Application\PortalData;
    $breakdown = $note->taxBreakdown();
@endphp

@section('title', '納品書 No.'.$note->number)

@section('content')
    <div class="pp-page-head">
        <div class="pp-page-title">
            @include('partner-portal::portal.partials.crumbs', ['crumbs' => [['納品書', route('partner.delivery-notes')], ['No.'.$note->number, null]]])
            <h1>納品書 No.{{ $note->number }}</h1>
        </div>
        <div class="pp-actions">
            <a href="{{ route('partner.messages', ['about' => '納品書 No.'.$note->number]) }}" class="pp-button is-secondary">問い合わせる</a>
            <a href="{{ route('partner.delivery-notes.pdf', $note->id) }}" target="_blank" rel="noopener" class="pp-button">PDFをダウンロード</a>
        </div>
    </div>

    <section class="pp-card">
        <header class="pp-card-head"><h2>納品書の内容</h2></header>
        <div class="pp-card-body">
            <dl class="pp-facts">
                <div><dt>納品日</dt><dd>{{ $note->sold_on?->format('Y年n月j日') ?? '-' }}</dd></div>
                <div><dt>納品書番号</dt><dd>{{ $note->number }}</dd></div>
                <div><dt>納品先</dt><dd>@if ($note->postal_code)〒{{ $note->postal_code }} @endif{{ $note->address ?: '-' }}</dd></div>
                <div><dt>合計（税込）</dt><dd class="is-strong">¥{{ number_format($breakdown->subtotal() + $breakdown->tax()) }}</dd></div>
            </dl>
        </div>
    </section>

    <section class="pp-card">
        <header class="pp-card-head"><h2>明細</h2></header>
        <div class="pp-table-wrap">
            <table class="pp-table">
                <thead>
                    <tr><th>日付</th><th>注番</th><th>品名</th><th>摘要</th><th class="is-num">数量</th><th>単位</th><th class="is-num">単価</th><th class="is-num">金額</th><th class="is-center">税率</th></tr>
                </thead>
                <tbody>
                    @foreach ($note->lines as $line)
                        <tr>
                            <td class="pp-num">{{ $line->getAttribute('line_date') ? \Illuminate\Support\Carbon::parse($line->getAttribute('line_date'))->format('Y/m/d') : '' }}</td>
                            <td class="pp-num">{{ $line->getAttribute('order_number') }}</td>
                            <td class="is-wrap">{{ $line->getAttribute('product_name') }}</td>
                            <td class="is-wrap">{{ $line->getAttribute('summary') }}</td>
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
            @foreach ($breakdown->subtotals as $rate => $amount)
                @if ($amount !== 0)
                    <div><span>{{ $rate }} 対象</span><span>¥{{ number_format($amount) }}</span></div>
                @endif
            @endforeach
            <div><span>小計（税抜）</span><span>¥{{ number_format($breakdown->subtotal()) }}</span></div>
            <div><span>消費税</span><span>¥{{ number_format($breakdown->tax()) }}</span></div>
            <div class="is-total"><span>合計（税込）</span><span>¥{{ number_format($breakdown->subtotal() + $breakdown->tax()) }}</span></div>
        </div>
    </section>
@endsection
