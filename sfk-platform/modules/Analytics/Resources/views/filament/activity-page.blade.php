{{--
    アクティビティ (Modules\Analytics\Filament\Pages\ActivityPage): the user's 50 latest entries as one timeline (the
    styles of analytics::widgets.partials.card-styles, part of the theme). $items, $liveTables
--}}
@php
    $kinds = [
        'notice' => ['tone' => 'blue', 'icon' => 'heroicon-o-bell'],
        'created' => ['tone' => 'green', 'icon' => 'heroicon-o-document-plus'],
        'updated' => ['tone' => 'purple', 'icon' => 'heroicon-o-pencil-square'],
        'comment' => ['tone' => 'amber', 'icon' => 'heroicon-o-chat-bubble-left-ellipsis'],
    ];
@endphp

<x-filament-panels::page>
    {{-- live: redrawn when the user's 通知, 変更履歴 or コメント change (DataPulse) --}}
    @include('core::filament.live-data', ['tables' => $liveTables])
    <section class="sfk-dash-card sfk-activity-card" aria-label="アクティビティ">
        @if ($items === [])
            <x-core::empty-state class="sfk-dash-empty" title="まだアクティビティはありません" why="レコードの登録・変更、コメント、通知があると、ここに新しい順に並びます。" action="ダッシュボードを開く" :href="filament()->getUrl()" />
        @else
            <ol class="sfk-activity is-single">
                @foreach ($items as $item)
                    @php($kind = $kinds[$item['kind']] ?? $kinds['notice'])
                    <li class="sfk-activity-item sfk-tone-{{ $kind['tone'] }}">
                        <span class="sfk-activity-icon" aria-hidden="true"><x-filament::icon :icon="$kind['icon']" /></span>
                        @if (filled($item['url']))
                            <a href="{{ $item['url'] }}" class="sfk-activity-text">
                        @else
                            <div class="sfk-activity-text">
                        @endif
                            <span class="sfk-activity-head">
                                <strong title="{{ $item['title'] }}">{{ $item['title'] }}</strong>
                                <time datetime="{{ $item['at']->toIso8601String() }}">{{ $item['at']->locale('ja')->diffForHumans() }}<small>{{ $item['at']->format('n/j H:i') }}</small></time>
                            </span>
                            @if (filled($item['body']))
                                <span class="sfk-activity-body" title="{{ $item['body'] }}">{{ $item['body'] }}</span>
                            @endif
                        @if (filled($item['url']))
                            </a>
                        @else
                            </div>
                        @endif
                    </li>
                @endforeach
            </ol>
        @endif
    </section>
</x-filament-panels::page>
