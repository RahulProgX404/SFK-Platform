{{--
    The room of a list card's full length (user 2026-11-17: 上位の売上先, 売れ筋 TOP3, 担当者別売上, 作業者ランキング,
    最近表示した項目 keep the height they have with all their rows — also with fewer
    rows or none). An invisible copy of the card's rows — the same markup and classes, no text — that lies under the real
    content in the same grid cell (`.sfk-dash-stack`, core::filament.portal): the cell is as high as the full list, the
    real rows fill it from the top and a 「…はありません」 text sits in its middle.

    $kind  ranking | people | products | recent
    $rows  rows of the full list
    $class extra classes of the list (ranking: sfk-workers; people: is-compact)
--}}
@php
    $rows = max(1, (int) $rows);
    $class ??= '';
@endphp
<div class="sfk-dash-ghost" aria-hidden="true" inert>
    @switch($kind)
        @case('ranking')
            <ol class="sfk-dash-ranking {{ $class }}">
                @for ($i = 0; $i < $rows; $i++)
                    <li @class(['sfk-workers-row' => str_contains($class, 'sfk-workers')])>
                        <span class="sfk-dash-rankno">0</span>
                        <span class="sfk-dash-ranking-name"><strong>&nbsp;</strong><small>&nbsp;</small></span>
                        <span class="sfk-dash-ranking-figure"><strong>&nbsp;</strong></span>
                        <span class="sfk-dash-meter"><i></i></span>
                    </li>
                @endfor
            </ol>
            @break

        @case('people')
            <ul class="sfk-dash-people {{ $class }}">
                @for ($i = 0; $i < $rows; $i++)
                    <li>
                        <span class="sfk-dash-avatar">&nbsp;</span>
                        <span class="sfk-dash-people-text"><strong>&nbsp;</strong><small>&nbsp;</small></span>
                        <span class="sfk-dash-people-figure"><small>&nbsp;</small><strong>&nbsp;</strong></span>
                    </li>
                @endfor
            </ul>
            @break

        @case('products')
            <ol class="sfk-products">
                @for ($i = 0; $i < $rows; $i++)
                    <li class="sfk-products-item">
                        <span class="sfk-dash-rankno">0</span>
                        <span class="sfk-products-name">&nbsp;</span>
                        <span class="sfk-products-bar"><i></i></span>
                        <span class="sfk-products-figure"><span class="sfk-products-amount">&nbsp;</span><span class="sfk-products-count">&nbsp;</span></span>
                    </li>
                @endfor
            </ol>
            @break

        @case('recent')
            <ul class="sfk-recent">
                @for ($i = 0; $i < $rows; $i++)
                    <li>
                        <span class="sfk-recent-link">
                            <span class="sfk-recent-icon">&nbsp;</span>
                            <span class="sfk-recent-text"><strong>&nbsp;</strong><small>&nbsp;</small></span>
                        </span>
                    </li>
                @endfor
            </ul>
            @break

    @endswitch
</div>
