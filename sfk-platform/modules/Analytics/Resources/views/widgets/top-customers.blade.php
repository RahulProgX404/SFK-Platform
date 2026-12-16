{{-- 上位の売上先 (Modules\Analytics\Filament\Widgets\TopCustomersCard): the customers with the most sales in the period —
     place, name and number of sales, the amount on the right and a bar against the first (core::filament.portal,
     sfk-dash-ranking) --}}
@php
    use Modules\Analytics\Filament\Dashboard\DashboardTips;
    use Modules\Core\Filament\Support\AppFormat;

    $top = max(1, (int) ($customers[0]['amount'] ?? 0));
@endphp

{{-- not is-fit: as high as 売上の推移 and 売れ筋 TOP3 of the same row (user 2026-11-18) --}}
<div class="sfk-dash-cell sfk-dash-span-30p">
    {{-- live: redrawn when what it reads changes (DashboardCard::liveTables(), DataPulse) --}}
    @include('core::filament.live-data', ['tables' => $this::liveTables()])
    <section class="sfk-dash-card" aria-labelledby="sfk-top-customers-title">
        <header class="sfk-dash-card-head">
            <div class="sfk-dash-card-titles">
                <h2 class="sfk-dash-card-title" id="sfk-top-customers-title">上位の売上先</h2>
                <span class="sfk-dash-caption"><span class="sfk-dash-tag is-selected">選択期間</span>{{ $this->periodCaption() }}</span>
            </div>
            @if ($salesUrl !== null)
                <a href="{{ $salesUrl }}" class="sfk-dash-more" x-tooltip="{{ \Modules\Core\Filament\Support\Tip::text('売上入力を開く')->x() }}"><x-filament::icon icon="heroicon-m-arrow-right" /><span class="fi-sr-only">売上入力を開く</span></a>
            @endif
        </header>

        <div class="sfk-dash-stack">
            @include('analytics::widgets.partials.ghost', ['kind' => 'ranking', 'rows' => \Modules\Analytics\Filament\Widgets\TopCustomersCard::ROWS])
            @forelse ($customers as $index => $customer)
                @if ($loop->first)
                    <ol class="sfk-dash-ranking">
                @endif
                @php($tip = DashboardTips::ranking(($customer['code'] ? $customer['code'].' ' : '').$customer['name'], DashboardTips::share($customer['amount'], $whole)))
                <li tabindex="0" data-sfk-tip x-tooltip="{{ $tip->x() }}">
                    <span @class(['sfk-dash-rankno', 'is-'.($index + 1)])>{{ $index + 1 }}</span>
                    <span class="sfk-dash-ranking-name">
                        <strong>{{ $customer['name'] }}</strong>
                        <small>{{ number_format($customer['count']) }}件</small>
                    </span>
                    <span class="sfk-dash-ranking-figure"><strong>{{ AppFormat::yen($customer['amount']) }}</strong></span>
                    <span class="sfk-dash-meter" aria-hidden="true"><i style="width: {{ max(2, (int) round($customer['amount'] / $top * 100)) }}%"></i></span>
                </li>
                @if ($loop->last)
                    </ol>
                @endif
            @empty
                <x-core::empty-state class="sfk-dash-empty" compact why="選択期間に売上がないため、売上先の順位を出せません。期間を広げるか、売上を入力すると表示されます。" action="売上を入力する" :href="\Modules\Sales\Filament\Resources\Sales\SaleResource::newRecordUrl()" />
            @endforelse
        </div>
    </section>
</div>
