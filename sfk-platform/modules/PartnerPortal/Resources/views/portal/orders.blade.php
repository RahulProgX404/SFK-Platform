@extends('partner-portal::layout')

@php
    /** @var \Illuminate\Contracts\Pagination\LengthAwarePaginator<int, \Modules\Orders\Models\Order> $orders */
    use Modules\PartnerPortal\Application\PortalData;
    use Modules\PartnerPortal\Domain\OrderStage;
@endphp

@section('title', '注文状況')

@section('content')
    <div class="pp-page-head">
        <div class="pp-page-title">
            @include('partner-portal::portal.partials.crumbs', ['crumbs' => [['注文状況', null]]])
            <h1>注文状況</h1>
        </div>
    </div>

    <section class="pp-card">
        <div class="pp-toolbar">
            <span class="pp-tabs" data-live-part="tabs">
                @foreach (['open' => '進行中', 'done' => '完了', 'all' => 'すべて'] as $key => $label)
                    <a href="{{ route('partner.orders', array_filter(['filter' => $key, 'q' => $search])) }}" @class(['is-active' => $filter === $key])>{{ $label }}</a>
                @endforeach
            </span>
            <span class="pp-spacer"></span>
            <form method="GET" action="{{ route('partner.orders') }}" role="search" data-live-search>
                <input type="hidden" name="filter" value="{{ $filter }}">
                <input class="pp-input" type="search" name="q" value="{{ $search }}" placeholder="注番・品名で検索" aria-label="注番・品名で検索">
            </form>
        </div>

        <div data-live-part="results">
        @include('partner-portal::portal.partials.search-fix')
        @if ($orders->isEmpty())
            @if (filled($search ?? null) || filled($month ?? null))
                <x-core::empty-state class="pp-empty" title="条件に合うご注文はありません" why="{{ filled($search ?? null) ? '「'.$search.'」' : '' }}{{ filled($month ?? null) ? $month.'の' : '' }}ご注文が見つかりませんでした。検索の言葉を短くするか（品名の一部など）、月の指定を外してください。" action="条件をクリア" :href="route('partner.orders')" />
            @else
                <x-core::empty-state class="pp-empty" title="この区分のご注文はありません" why="進行中・完了のタブを切り替えると、ほかのご注文を表示できます。" action="メッセージで問い合わせる" :href="route('partner.messages')" />
            @endif
        @else
            <div class="pp-table-wrap">
                <table class="pp-table">
                    <thead>
                        <tr>
                            <th>注番</th>
                            <th>受注日</th>
                            <th>品名</th>
                            <th class="is-num">数量</th>
                            <th class="is-num">納品済</th>
                            <th>納期</th>
                            <th>状況</th>
                            <th class="is-center">進捗</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($orders as $order)
                            @php($stage = OrderStage::of($order->status, $order->quantity === null ? null : (float) $order->quantity, (float) $order->sold_quantity))
                            <tr class="is-link" data-href="{{ route('partner.orders.show', $order->id) }}">
                                <td class="pp-num"><a href="{{ route('partner.orders.show', $order->id) }}">{{ $order->order_number }}</a></td>
                                <td class="pp-num">{{ $order->order_date?->format('Y/m/d') }}</td>
                                <td class="is-wrap">{{ $order->product_name }}</td>
                                <td class="is-num">{{ PortalData::number($order->quantity) }} {{ $order->unit }}</td>
                                <td class="is-num">{{ PortalData::number($order->sold_quantity) }}</td>
                                <td class="pp-num">{{ $order->due_date?->format('Y/m/d') }}</td>
                                <td><span @class(['pp-badge', 'is-success' => ! $stage->isOpen(), 'is-info' => $stage->isOpen()])>{{ $stage->label() }}</span></td>
                                <td>@include('partner-portal::portal.partials.steps', ['stage' => $stage, 'compact' => true])</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @include('partner-portal::portal.partials.pager', ['items' => $orders])
        @endif
        </div>
    </section>
@endsection
