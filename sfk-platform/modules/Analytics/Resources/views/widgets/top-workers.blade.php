{{-- 作業者ランキング (Modules\Analytics\Filament\Widgets\TopWorkersCard): the five 作業者 who made the most in the period —
     place, name, their share of what all 作業者 made and their hours, the amount on the right and a bar against the first
     (sfk-dash-ranking); the signed-in user's own row is tinted (bug.md 2026-11-06). --}}
@php
    use Modules\Analytics\Filament\Dashboard\DashboardTips;
    use Modules\Core\Filament\Support\AppFormat;

    $topTotal = max(1, (int) ($workers[0]['total'] ?? 0));
@endphp

<div class="sfk-dash-cell sfk-dash-span-4 is-fit">
    {{-- live: redrawn when what it reads changes (DashboardCard::liveTables(), DataPulse) --}}
    @include('core::filament.live-data', ['tables' => $this::liveTables()])
    <section class="sfk-dash-card" aria-labelledby="sfk-top-workers-title">
        <header class="sfk-dash-card-head">
            <div class="sfk-dash-card-titles">
                <h2 class="sfk-dash-card-title" id="sfk-top-workers-title">作業者ランキング</h2>
                <span class="sfk-dash-caption"><span class="sfk-dash-tag is-selected">選択期間</span>{{ $this->periodCaption() }}</span>
            </div>
            @if ($analysisUrl !== null)
                <a href="{{ $analysisUrl }}" class="sfk-dash-more" x-tooltip="{{ \Modules\Core\Filament\Support\Tip::text('日報分析を見る')->x() }}"><x-filament::icon icon="heroicon-m-arrow-right" /><span class="fi-sr-only">日報分析を見る</span></a>
            @endif
        </header>

        <div class="sfk-dash-stack">
            @include('analytics::widgets.partials.ghost', ['kind' => 'ranking', 'rows' => \Modules\Analytics\Filament\Widgets\TopWorkersCard::ROWS, 'class' => 'sfk-workers'])
            @forelse ($workers as $index => $worker)
                @if ($loop->first)
                    <ol class="sfk-dash-ranking sfk-workers">
                @endif
                @php($tip = DashboardTips::ranking($worker['name'], $worker['share'], [['日報', number_format($worker['reports']).'件']]))
                <li @class(['sfk-workers-row', 'is-'.($index + 1), 'is-me' => $worker['user_id'] === $me]) @if ($worker['user_id'] === $me) aria-current="true" @endif tabindex="0" data-sfk-tip x-tooltip="{{ $tip->x() }}">
                    <span @class(['sfk-dash-rankno', 'is-'.($index + 1)])>{{ $index + 1 }}</span>
                    <span class="sfk-dash-ranking-name">
                        <strong>{{ $worker['name'] }}</strong>
                        <small>{{ $worker['share'] }}%・{{ \Modules\Core\Domain\Numbers\TrimmedNumber::format($worker['total_hours'], 1) }}時間</small>
                    </span>
                    <span class="sfk-dash-ranking-figure"><strong>{{ AppFormat::yen($worker['total']) }}</strong></span>
                    <span class="sfk-dash-meter" aria-hidden="true"><i style="width: {{ max(2, (int) round($worker['total'] / $topTotal * 100)) }}%"></i></span>
                </li>
                @if ($loop->last)
                    </ol>
                @endif
            @empty
                <x-core::empty-state class="sfk-dash-empty" compact why="選択期間に日報がないため、作業者の順位を出せません。期間を広げるか、日報を入力すると表示されます。" action="日報を入力する" :href="\Modules\Production\Filament\Resources\DailyReports\DailyReportResource::newRecordUrl()" />
            @endforelse
        </div>
    </section>
</div>
