{{-- 担当者別売上 (Modules\Analytics\Filament\Widgets\StaffSalesCard): the 担当者 by 売上金額, each with a bar against the
     first (sfk-dash-ranking); 個人 ($latest): the user's own newest sales --}}
@php
    use Modules\Analytics\Filament\Dashboard\DashboardCard;
    use Modules\Analytics\Filament\Dashboard\DashboardTips;
    use Modules\Core\Filament\Support\AppFormat;
@endphp

<div class="sfk-dash-cell sfk-dash-span-4 is-fit">
    {{-- live: redrawn when what it reads changes (DashboardCard::liveTables(), DataPulse) --}}
    @include('core::filament.live-data', ['tables' => $this::liveTables()])
    <section class="sfk-dash-card" aria-labelledby="sfk-staff-sales-title">
        <header class="sfk-dash-card-head">
            <div class="sfk-dash-card-titles">
                <h2 class="sfk-dash-card-title" id="sfk-staff-sales-title">{{ $latest === null ? '担当者別売上' : '担当した売上' }}</h2>
                <span class="sfk-dash-caption"><span class="sfk-dash-tag is-selected">選択期間</span>{{ $this->periodCaption() }}</span>
            </div>
            @if ($analysisUrl !== null)
                <a href="{{ $analysisUrl }}" class="sfk-dash-more" x-tooltip="{{ \Modules\Core\Filament\Support\Tip::text('売上分析を見る')->x() }}"><x-filament::icon icon="heroicon-m-arrow-right" /><span class="fi-sr-only">売上分析を見る</span></a>
            @endif
        </header>

        @if ($latest !== null)
            <div class="sfk-dash-stack">
                @include('analytics::widgets.partials.ghost', ['kind' => 'people', 'rows' => \Modules\Analytics\Filament\Widgets\StaffSalesCard::ROWS])
                @forelse ($latest as $index => $sale)
                    @if ($loop->first)
                        <ul class="sfk-dash-people">
                    @endif
                    <li wire:key="latest-sale-{{ $sale['id'] }}">
                        <span class="sfk-dash-avatar is-solid is-{{ $index + 1 }}">{{ DashboardCard::initials($sale['customer']) }}</span>
                        @if ($sale['url'] !== null)
                            <a href="{{ $sale['url'] }}" class="sfk-dash-people-text">
                        @else
                            <span class="sfk-dash-people-text">
                        @endif
                            <strong>{{ $sale['customer'] }}</strong>
                            <small>{{ $sale['sold_on'] }}{{ filled($sale['product']) ? '・'.$sale['product'] : '' }}</small>
                        @if ($sale['url'] !== null)
                            </a>
                        @else
                            </span>
                        @endif
                        <span class="sfk-dash-people-figure">
                            <small>売上金額</small>
                            <strong>{{ AppFormat::yen($sale['amount']) }}</strong>
                        </span>
                    </li>
                    @if ($loop->last)
                        </ul>
                    @endif
                @empty
                    <x-core::empty-state class="sfk-dash-empty" compact title="この期間の売上はありません" why="選択期間に売上日がある売上がないため、担当者別に集計できません。期間を広げるか、売上を入力すると表示されます。" action="売上を入力する" :href="\Modules\Sales\Filament\Resources\Sales\SaleResource::newRecordUrl()" />
                @endforelse
            </div>
        @else
            @php
                $topAmount = max(1, (int) ($staff[0]['amount'] ?? 0));
            @endphp
            <div class="sfk-dash-stack">
                @include('analytics::widgets.partials.ghost', ['kind' => 'ranking', 'rows' => \Modules\Analytics\Filament\Widgets\StaffSalesCard::ROWS])
                @forelse ($staff as $index => $person)
                    @if ($loop->first)
                        <ol class="sfk-dash-ranking">
                    @endif
                    @php($tip = DashboardTips::ranking($person['name'], DashboardTips::share($person['amount'], $whole)))
                    <li tabindex="0" data-sfk-tip x-tooltip="{{ $tip->x() }}">
                        <span @class(['sfk-dash-rankno', 'is-'.($index + 1)])>{{ $index + 1 }}</span>
                        <span class="sfk-dash-ranking-name">
                            <strong>{{ $person['name'] }}</strong>
                            <small>売上件数 {{ number_format($person['count']) }}件</small>
                        </span>
                        <span class="sfk-dash-ranking-figure"><strong>{{ AppFormat::yen($person['amount']) }}</strong></span>
                        <span class="sfk-dash-meter" aria-hidden="true"><i style="width: {{ max(2, (int) round($person['amount'] / $topAmount * 100)) }}%"></i></span>
                    </li>
                    @if ($loop->last)
                        </ol>
                    @endif
                @empty
                    <x-core::empty-state class="sfk-dash-empty" compact title="この期間の売上はありません" why="選択期間に売上日がある売上がないため、担当者別に集計できません。期間を広げるか、売上を入力すると表示されます。" action="売上を入力する" :href="\Modules\Sales\Filament\Resources\Sales\SaleResource::newRecordUrl()" />
                @endforelse
            </div>
        @endif
    </section>
</div>
