{{--
    Header of the dashboard (Modules\Core\Filament\Portal\PortalPage; design_ref/Dashboard.png): ダッシュボード, then
    全体 | 個人 (whose money the cards show; users whose 財務分析の範囲 is 全体), the period (a date button: presets or
    two dates) and 新規作成 (a menu of the apps the user may add records to — the page itself when there is one,
    disabled when there is none).
    $from, $to: Y-m-d; $preset: the preset they are (今年度 …) or null; $scope: overall | personal; $switchesScope: bool; $createTarget: [label, url, app] or null — 新規作成 is one button (user 2026-12-04; app: the quick-create panel it opens on the dashboard, AppResource::QUICK_CREATE_EVENT)
--}}
@php
    use Illuminate\Support\Carbon;
    use Illuminate\Support\Js;
    use Modules\Core\Filament\AppResource;

    $label = Carbon::parse($from)->format('Y/m/d').' 〜 '.Carbon::parse($to)->format('Y/m/d');
    // phones: the year once when both days are in it (2026/05/01〜11/14)
    $shortLabel = Carbon::parse($from)->format('Y/m/d').'〜'.Carbon::parse($to)->format(substr($from, 0, 4) === substr($to, 0, 4) ? 'm/d' : 'Y/m/d');
    $presets = ['today' => '今日', '7d' => '過去7日間', '30d' => '過去30日間', 'month' => '今月', 'lastMonth' => '先月', 'year' => '今年', 'fiscalYear' => '今年度'];
@endphp

<header class="sfk-dash-header">
    <h1 class="sfk-dash-heading">ダッシュボード</h1>

    <div class="sfk-dash-header-tools">
        @if ($switchesScope)
            <div class="sfk-dash-scope" role="radiogroup" aria-label="表示範囲">
                @foreach (['overall' => ['全体', 'heroicon-o-building-office-2'], 'personal' => ['個人', 'heroicon-o-user']] as $value => [$scopeLabel, $scopeIcon])
                    <button type="button" role="radio" aria-checked="{{ $scope === $value ? 'true' : 'false' }}" @class(['sfk-dash-scope-option', 'is-active' => $scope === $value])
                        wire:click="setScope(@js($value))" wire:loading.attr="disabled">
                        <x-filament::icon :icon="$scopeIcon" class="sfk-dash-scope-icon" />
                        <span>{{ $scopeLabel }}</span>
                    </button>
                @endforeach
            </div>
        @endif

        <x-filament::dropdown placement="bottom-end" width="sm" :teleport="true" class="sfk-dash-date-menu">
            <x-slot name="trigger">
                <button type="button" class="sfk-dash-date">
                    <x-filament::icon icon="heroicon-o-calendar" class="sfk-dash-date-icon" />
                    <span class="sfk-dash-date-kind">選択期間</span>
                    @if ($preset !== null)
                        <span class="sfk-dash-tag is-selected">{{ $presets[$preset] }}</span>
                    @endif
                    <span class="sfk-dash-date-long">{{ $label }}</span>
                    <span class="sfk-dash-date-short">{{ $shortLabel }}</span>
                    <x-filament::icon icon="heroicon-m-chevron-down" class="sfk-dash-date-chevron" />
                </button>
            </x-slot>

            <div class="sfk-dash-date-panel" x-data="{ from: @js($from), to: @js($to) }">
                <div class="sfk-dash-date-presets">
                    @foreach ($presets as $presetKey => $presetLabel)
                        <button type="button" @class(['is-active' => $presetKey === $preset]) wire:click="setPeriod(@js($presetKey))" x-on:click="close()">{{ $presetLabel }}</button>
                    @endforeach
                </div>
                <div class="sfk-dash-date-range">
                    <label>開始日<input type="date" x-model="from" class="sfk-dash-date-input"></label>
                    <label>終了日<input type="date" x-model="to" class="sfk-dash-date-input"></label>
                </div>
                <div class="sfk-dash-date-actions">
                    <button type="button" class="sfk-filter-btn sfk-filter-btn-submit" x-on:click="if (from && to) { $wire.applyPeriod(from, to); close() }">適用</button>
                </div>
            </div>
        </x-filament::dropdown>

        @if ($createTarget !== null)
            <a href="{{ $createTarget['url'] }}" class="sfk-dash-create"
                @if ($createTarget['app']) x-on:click.prevent="$dispatch({{ Js::from(AppResource::QUICK_CREATE_EVENT) }}, { app: {{ Js::from($createTarget['app']) }} })" @endif>
                <x-filament::icon icon="heroicon-m-plus-circle" class="sfk-dash-create-icon" />
                <span>新規作成</span>
            </a>
        @else
            <button type="button" class="sfk-dash-create" disabled title="追加できるアプリがありません">
                <x-filament::icon icon="heroicon-m-plus-circle" class="sfk-dash-create-icon" />
                <span>新規作成</span>
            </button>
        @endif
    </div>
</header>
