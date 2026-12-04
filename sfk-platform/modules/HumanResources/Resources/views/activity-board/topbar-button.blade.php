{{--
    行先掲示板 in the top bar of the dashboard's home, first — before アプリ (HumanResourcesPlugin, GLOBAL_SEARCH_AFTER, moved by CSS order;
    user 2026-12-04): a labelled button like アプリ — the board's icon, its name and the number of people out now
    (外出中 / 戻り予定超過; none when no one is out). Phones keep the icon and the number. $url, $out
--}}
@php
    use Modules\HumanResources\Filament\Pages\ActivityBoardPage;
@endphp
<a href="{{ $url }}" class="sfk-board-trigger" data-sfk-board-link
    title="{{ $out > 0 ? '行先掲示板（外出中 '.$out.'人）' : '行先掲示板' }}">
    <x-filament::icon :icon="ActivityBoardPage::icon()" />
    <span class="sfk-board-trigger-label">行先掲示板</span>
    @if ($out > 0)
        <span class="sfk-board-trigger-count"><span class="fi-sr-only">外出中</span>{{ $out }}</span>
    @endif
</a>
