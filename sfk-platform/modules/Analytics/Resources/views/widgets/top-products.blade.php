{{-- 売れ筋 TOP3 (Modules\Analytics\Filament\Widgets\TopProductsCard): the three 品名 with the most sales in the period as
     horizontal bars — place, 品名 (two lines at most, the whole name on hover), the amount and the number of sales, the bar
     against the first. Across the narrow card nothing overlaps (2026-11-11; the upright bars crowded their labels). --}}
@php
    use Modules\Analytics\Filament\Dashboard\DashboardTips;
    use Modules\Core\Filament\Support\AppFormat;

    $colors = ['var(--sfk-primary)', '#16956b', '#d48806'];
@endphp

{{-- not is-fit: as high as 売上の推移 and 上位の売上先 of the same row (user 2026-11-18) --}}
<div class="sfk-dash-cell sfk-dash-span-20p">
    {{-- live: redrawn when what it reads changes (DashboardCard::liveTables(), DataPulse) --}}
    @include('core::filament.live-data', ['tables' => $this::liveTables()])
    <section class="sfk-dash-card" aria-labelledby="sfk-products-title">
        <header class="sfk-dash-card-head">
            <div class="sfk-dash-card-titles">
                <h2 class="sfk-dash-card-title" id="sfk-products-title">売れ筋 TOP3</h2>
                <span class="sfk-dash-caption"><span class="sfk-dash-tag is-selected">選択期間</span>{{ $this->periodCaption() }}</span>
            </div>
            @if ($salesUrl !== null)
                <a href="{{ $salesUrl }}" class="sfk-dash-more" x-tooltip="{{ \Modules\Core\Filament\Support\Tip::text('売上入力を開く')->x() }}"><x-filament::icon icon="heroicon-m-arrow-right" /><span class="fi-sr-only">売上入力を開く</span></a>
            @endif
        </header>

        <div class="sfk-dash-stack">
            @include('analytics::widgets.partials.ghost', ['kind' => 'products', 'rows' => \Modules\Analytics\Filament\Widgets\TopProductsCard::ROWS])
            @if ($products === [])
                <x-core::empty-state class="sfk-dash-empty" compact why="選択期間に売上がないため、売れ筋を出せません。期間を広げるか、売上を入力すると表示されます。" action="売上を入力する" :href="\Modules\Sales\Filament\Resources\Sales\SaleResource::newRecordUrl()" />
            @else
                <ol class="sfk-products">
                    @foreach ($products as $index => $product)
                        @php($tip = DashboardTips::ranking($product['name'], DashboardTips::share($product['amount'], $whole)))
                        <li class="sfk-products-item" tabindex="0" data-sfk-tip x-tooltip="{{ $tip->x() }}">
                            <span @class(['sfk-dash-rankno', 'is-'.($index + 1)])>{{ $index + 1 }}</span>
                            <span class="sfk-products-name">{{ $product['name'] }}</span>
                            <span class="sfk-products-bar" aria-hidden="true"><i style="width: {{ max(3, (int) round($product['amount'] / $top * 100)) }}%; background: {{ $colors[$index] ?? $colors[0] }}"></i></span>
                            <span class="sfk-products-figure">
                                <span class="sfk-products-amount">{{ AppFormat::yen($product['amount']) }}</span>
                                <span class="sfk-products-count">{{ number_format($product['count']) }}件</span>
                            </span>
                        </li>
                    @endforeach
                </ol>
            @endif
        </div>
    </section>
</div>
