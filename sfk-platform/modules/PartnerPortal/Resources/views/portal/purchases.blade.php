@extends('partner-portal::layout')

@php
    /** @var \Illuminate\Contracts\Pagination\LengthAwarePaginator<int, \Modules\Purchasing\Models\Purchase> $purchases */
    use Modules\PartnerPortal\Application\PortalData;
@endphp

@section('title', '納品実績')

@section('content')
    <div class="pp-page-head">
        <div class="pp-page-title">
            @include('partner-portal::portal.partials.crumbs', ['crumbs' => [['納品実績', null]]])
            <h1>納品実績</h1>
        </div>
        <div class="pp-actions">
            <a href="{{ route('partner.export', 'purchases') }}" class="pp-button is-secondary">CSVダウンロード</a>
        </div>
    </div>

    <section class="pp-card">
        <form class="pp-toolbar" method="GET" action="{{ route('partner.purchases') }}" role="search" data-live-search>
            <input class="pp-input" type="search" name="q" value="{{ $search }}" placeholder="納品No・品名で検索" aria-label="検索">
            <input class="pp-input" type="month" name="month" value="{{ $month }}" aria-label="納品月" data-autosubmit>
            <span data-live-part="clear">
                @if ($search !== null || $month !== null)
                    <a href="{{ route('partner.purchases') }}" class="pp-button is-secondary is-small">クリア</a>
                @endif
            </span>
        </form>

        <div data-live-part="results">
        @if ($purchases->isEmpty())
            <p class="pp-empty">該当する納品実績はありません。</p>
        @else
            <div class="pp-table-wrap">
                <table class="pp-table">
                    <thead>
                        <tr>
                            <th>納品No</th>
                            <th>納品日</th>
                            <th>注番</th>
                            <th>品名</th>
                            <th class="is-num">数量</th>
                            <th class="is-num">単価</th>
                            <th class="is-num">金額</th>
                            <th class="is-num">加工・版代等</th>
                            <th class="is-num">合計</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($purchases as $purchase)
                            <tr>
                                <td class="pp-num">{{ $purchase->purchase_number }}</td>
                                <td class="pp-num">{{ $purchase->purchased_on->format('Y/m/d') }}</td>
                                <td class="pp-num">{{ $purchase->order?->order_number }}</td>
                                <td class="is-wrap">{{ $purchase->product_name }}</td>
                                <td class="is-num">{{ PortalData::number($purchase->quantity) }}</td>
                                <td class="is-num">{{ PortalData::number($purchase->unit_price) }}</td>
                                <td class="is-num">¥{{ number_format((int) $purchase->amount) }}</td>
                                <td class="is-num">¥{{ number_format((int) $purchase->cutting_amount + (int) $purchase->plate_amount + (int) $purchase->stored_plate_amount + (int) $purchase->spot_color_amount) }}</td>
                                <td class="is-num">¥{{ number_format((int) $purchase->total) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @include('partner-portal::portal.partials.pager', ['items' => $purchases])
        @endif
        </div>
    </section>
@endsection
