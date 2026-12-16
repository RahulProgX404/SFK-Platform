@extends('partner-portal::layout')

@php
    /** @var \Modules\Orders\Models\Order $order */
    /** @var \Modules\PartnerPortal\Domain\OrderStage $stage */
    /** @var \Illuminate\Database\Eloquent\Collection<int, \Modules\Sales\Models\Sale> $deliveries */
    use Modules\PartnerPortal\Application\PortalData;
    use Modules\PartnerPortal\Domain\DocumentPublication;
@endphp

@section('title', 'ご注文 '.$order->order_number)

@section('content')
    <div class="pp-page-head">
        <div class="pp-page-title">
            @include('partner-portal::portal.partials.crumbs', ['crumbs' => [['注文状況', route('partner.orders')], [$order->order_number, null]]])
            <h1>{{ $order->product_name ?: 'ご注文' }}</h1>
        </div>
        <div class="pp-actions">
            <a href="{{ route('partner.messages', ['about' => $order->order_number]) }}" class="pp-button is-secondary">このご注文について問い合わせる</a>
        </div>
    </div>

    <section class="pp-card">
        <div class="pp-card-body">
            @include('partner-portal::portal.partials.steps', ['stage' => $stage])
        </div>
    </section>

    <section class="pp-card">
        <header class="pp-card-head"><h2>ご注文内容</h2></header>
        <div class="pp-card-body">
            <dl class="pp-facts">
                <div><dt>注番</dt><dd>{{ $order->order_number }}</dd></div>
                <div><dt>受注日</dt><dd>{{ $order->order_date?->format('Y年n月j日') ?? '-' }}</dd></div>
                <div><dt>納期</dt><dd>{{ $order->due_date?->format('Y年n月j日') ?? '-' }}@if ($order->due_time) {{ substr((string) $order->due_time, 0, 5) }}@endif</dd></div>
                <div><dt>状況</dt><dd class="is-strong">{{ $stage->label() }}</dd></div>
                <div><dt>品名</dt><dd>{{ $order->product_name ?: '-' }}</dd></div>
                <div><dt>数量</dt><dd>{{ PortalData::number($order->quantity) ?: '-' }} {{ $order->unit }}</dd></div>
                <div><dt>製造済数量</dt><dd>{{ PortalData::number($order->manufactured_quantity) ?: '0' }}</dd></div>
                <div><dt>納品済数量</dt><dd>{{ PortalData::number($order->sold_quantity) ?: '0' }}</dd></div>
                @if (filled($order->size_no) || filled($order->envelope_shape))
                    <div><dt>形状・サイズ</dt><dd>{{ trim($order->envelope_shape.' '.$order->size_no) }}</dd></div>
                @endif
            </dl>
        </div>
    </section>

    <section class="pp-card">
        <header class="pp-card-head"><h2>納品</h2></header>
        @if ($deliveries->isEmpty())
            <x-core::empty-state class="pp-empty" compact title="まだ納品はありません" why="このご注文の品物が納品されると、納品日と数量がここに表示されます。" action="ご注文の一覧へ戻る" :href="route('partner.orders')" />
        @else
            <div class="pp-table-wrap">
                <table class="pp-table">
                    <thead>
                        <tr><th>納品日</th><th>品名</th><th class="is-num">数量</th><th>納品書</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($deliveries as $sale)
                            <tr>
                                <td class="pp-num">{{ $sale->sold_on->format('Y/m/d') }}</td>
                                <td class="is-wrap">{{ $sale->product_name }}</td>
                                <td class="is-num">{{ PortalData::number($sale->quantity) }} {{ $sale->unit }}</td>
                                <td>
                                    @if ($sale->deliveryNote !== null && DocumentPublication::isPublished($sale->deliveryNote->send_status))
                                        <a href="{{ route('partner.delivery-notes.show', $sale->deliveryNote->id) }}">No.{{ $sale->deliveryNote->number }}</a>
                                    @else
                                        <span class="pp-muted">準備中</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
@endsection
