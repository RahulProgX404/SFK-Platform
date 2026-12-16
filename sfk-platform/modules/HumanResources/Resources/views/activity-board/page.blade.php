{{--
    行先掲示板 (Modules\HumanResources\Filament\Pages\ActivityBoardPage; whiteboard design 2026-12-04): the day bar (‹ date ›
    今日), the user's own status with 外出を登録 / 帰社 (today), 在席状況 — a card per person, coloured by where they are
    (Presence), filtered by すべて / 在社 / 外出中 and a name in the browser (Alpine, no request; 外出中 first when someone
    is out, else 在社 — user 2026-12-04) — and 休暇・勤怠予定 (今日 / 明日 / 今後の予定). No list of outings (user
    2026-12-04): each card carries the buttons of its outing (通知, 帰社, 帰社を取り消す, 編集, 削除), as the board's own
    permission flags say (no query per card; after 帰社 administrators only). Styles: hr::activity-board.styles (theme).
    $date, $today, $isToday, $cards, $me, $counts, $absences, $requestsUrl, $liveTables
--}}
@php
    $weekdays = ['日', '月', '火', '水', '木', '金', '土'];
    $initial = fn (string $name): string => mb_substr(trim($name) !== '' ? trim($name) : '?', 0, 1);
    $shown = $date->format('Y-m-d');
    // a time of another day than the one shown carries its date (a trip of several days)
    $when = fn (string $day, ?string $time): string => ($day !== $shown ? \Carbon\CarbonImmutable::parse($day)->format('n/j').($time !== null ? ' ' : '') : '').($time ?? '');
    $groups = [
        'today' => '今日 '.$today->format('n月j日').'（'.$weekdays[(int) $today->format('w')].'）',
        'tomorrow' => '明日 '.$today->addDay()->format('n月j日').'（'.$weekdays[(int) $today->addDay()->format('w')].'）',
        'later' => '今後の予定',
    ];
@endphp

<x-filament-panels::page>
<div class="sfk-board" x-data="{
    show: @js($counts['out'] > 0 ? 'out' : ($isToday ? 'in' : 'all')),
    q: '',
    shown(el) {
        return (this.show === 'all' || el.dataset.group === this.show) && (this.q.trim() === '' || el.dataset.name.includes(this.q.trim()));
    },
}">
    {{-- live: redrawn when outings, requests or users change (DataPulse) --}}
    @include('core::filament.live-data', ['tables' => $liveTables])
    @if ($refreshIn !== null)
        {{-- the next 外出 time: redraw then, so its 帰社 button turns on --}}
        <span hidden wire:key="sfk-board-tick-{{ $refreshIn }}-{{ now()->timestamp }}" x-data x-init="setTimeout(() => $wire.$refresh(), {{ $refreshIn }})"></span>
    @endif

    <div class="sfk-board-bar">
        <div class="sfk-board-day" role="group" aria-label="日付">
            <button type="button" class="sfk-board-step" wire:click="shiftDay(-1)" aria-label="前の日">
                <x-filament::icon icon="heroicon-m-chevron-left" />
            </button>
            <label class="sfk-board-date">
                <span>{{ $date->format('Y年n月j日') }}（{{ $weekdays[(int) $date->format('w')] }}）</span>
                <input type="date" wire:model.live="day" aria-label="日付を選択">
            </label>
            <button type="button" class="sfk-board-step" wire:click="shiftDay(1)" aria-label="次の日">
                <x-filament::icon icon="heroicon-m-chevron-right" />
            </button>
            <button type="button" @class(['sfk-board-today', 'is-current' => $isToday]) wire:click="showToday" @disabled($isToday)>今日</button>
        </div>
        @unless ($isToday && $me !== null)
            {{ $this->addAction }}
        @endunless
    </div>

    @if ($isToday && $me !== null)
        {{-- the user's own status and their next step --}}
        <section class="sfk-board-me sfk-tone-{{ $me['presence']->tone() }}" aria-label="あなたの状況">
            <span class="sfk-board-avatar is-large" aria-hidden="true">{{ $initial($me['name']) }}</span>
            <div class="sfk-board-me-text">
                <p class="sfk-board-me-head">
                    <span>あなた</span>
                    <span class="sfk-board-chip sfk-tone-{{ $me['presence']->tone() }}">{{ $me['label'] }}</span>
                </p>
                @if ($me['reason'] !== null)
                    <p class="sfk-board-me-detail">
                        <span class="sfk-board-me-reason">{{ $me['reason'] }}</span>
                        @if ($me['presence']->value === 'planned')
                            <span class="sfk-board-me-back">{{ $me['departs'] ?? '—' }} 外出</span>
                        @elseif ($me['returns'] !== null)
                            <span class="sfk-board-me-back">{{ $when((string) $me['comes_back'], $me['returns']) }} 戻り予定</span>
                        @endif
                    </p>
                @elseif ($me['returned'] !== null)
                    <p class="sfk-board-me-detail">帰社 {{ $me['returned'] }}</p>
                @endif
            </div>
            <div class="sfk-board-me-actions">
                @if ($me['outing'] !== null && in_array($me['presence']->value, ['out', 'overdue'], true))
                    @if (($return = ($this->returnAction)(['outing' => $me['outing']]))->isVisible())
                        {{ $return }}
                    @endif
                @endif
                {{ $this->addAction }}
            </div>
        </section>
    @endif

    <section class="sfk-board-card" aria-labelledby="sfk-board-people">
        <header class="sfk-board-card-head">
            <h2 id="sfk-board-people">在席状況</h2>
        </header>
        <div class="sfk-wb-tools">
            <div class="sfk-wb-filters" role="group" aria-label="表示">
                @foreach (['all' => 'すべて', 'in' => '在社', 'out' => '外出中'] as $group => $groupLabel)
                    @continue($group === 'in' && ! $isToday)
                    <button type="button" class="sfk-wb-filter sfk-wb-filter-{{ $group }}" x-on:click="show = @js($group)"
                        x-bind:class="{ 'is-active': show === @js($group) }" x-bind:aria-pressed="show === @js($group)">
                        @if ($group !== 'all')
                            <span class="sfk-wb-dot" aria-hidden="true"></span>
                        @endif
                        <span>{{ $groupLabel }}</span>
                        <span class="sfk-wb-filter-count">{{ $counts[$group] }}</span>
                    </button>
                @endforeach
            </div>
            <label class="sfk-wb-search">
                <x-filament::icon icon="heroicon-m-magnifying-glass" />
                <input type="search" x-model="q" placeholder="名前で検索" aria-label="名前で検索" autocomplete="off">
            </label>
        </div>

        <div class="sfk-wb-grid">
            @foreach ($cards as $card)
                <article wire:key="wb-{{ $card['user_id'] }}" data-group="{{ $card['presence']->group() }}" data-name="{{ $card['name'] }}" x-show="shown($el)"
                    @class(['sfk-wb-card', 'sfk-tone-'.$card['presence']->tone(), 'is-'.$card['presence']->value, 'is-me' => $card['is_me']])>
                    <div class="sfk-wb-head">
                        <span class="sfk-board-avatar" aria-hidden="true">{{ $initial($card['name']) }}</span>
                        <span class="sfk-wb-name">{{ $card['name'] }}</span>
                        @if ($card['label'] !== '')
                            <span class="sfk-board-chip sfk-tone-{{ $card['presence']->tone() }}">{{ $card['label'] }}</span>
                        @endif
                    </div>
                    @if ($card['reason'] !== null)
                        <p class="sfk-wb-reason" title="{{ $card['reason'] }}">{{ $card['reason'] }}</p>
                        <p class="sfk-wb-time">
                            @if ($card['presence']->value === 'planned')
                                <span>外出</span><strong>{{ $card['departs'] ?? '—' }}</strong>
                            @else
                                <span>戻り</span><strong>{{ $card['returns'] !== null ? $when((string) $card['comes_back'], $card['returns']) : '未定' }}</strong>
                            @endif
                        </p>
                    @elseif ($card['returned'] !== null && $card['presence']->value === 'in')
                        <p class="sfk-wb-meta">帰社 {{ $card['returned'] }}</p>
                    @endif
                    @if ($card['outing'] !== null && ($card['can_watch'] || $card['can_change'] || $card['can_return']))
                        {{-- the buttons of the card's outing: 通知 (others out), 帰社, then 帰社を取り消す / 編集 / 削除 --}}
                        <div class="sfk-wb-actions">
                            @if ($card['can_watch'])
                                {{ ($this->watchAction)(['outing' => $card['outing']]) }}
                            @endif
                            @if ($card['can_return'])
                                {{-- greyed out before the 外出 time and after 帰社済 (user 2026-12-03) --}}
                                {{ ($this->returnAction)(['outing' => $card['outing']]) }}
                            @endif
                            @if ($card['can_change'])
                                @if ($card['returned'] !== null)
                                    {{ ($this->undoReturnAction)(['outing' => $card['outing']]) }}
                                @endif
                                {{ ($this->editAction)(['outing' => $card['outing']]) }}
                                {{ ($this->deleteAction)(['outing' => $card['outing']]) }}
                            @endif
                        </div>
                    @endif
                </article>
            @endforeach
        </div>
        <p class="sfk-board-none" x-cloak x-show="! [...$el.previousElementSibling.children].some((card) => shown(card))">該当する人はいません。</p>
    </section>

    <section class="sfk-board-card" aria-labelledby="sfk-board-absences">
        <header class="sfk-board-card-head">
            <h2 id="sfk-board-absences">休暇・勤怠予定</h2>
            @if ($requestsUrl !== null)
                <a href="{{ $requestsUrl }}" class="sfk-board-more" title="申請管理を開く">
                    <x-filament::icon icon="heroicon-m-arrow-right" />
                    <span class="fi-sr-only">申請管理を開く</span>
                </a>
            @endif
        </header>

        <div class="sfk-data-table-wrap">
            <table class="sfk-data-table sfk-board-table sfk-board-absences">
                <thead>
                    <tr>
                        <th>日付</th>
                        <th>氏名</th>
                        <th>区分</th>
                        <th>時間</th>
                        <th>状況</th>
                    </tr>
                </thead>
                @foreach ($groups as $key => $label)
                    <tbody>
                        <tr class="sfk-board-group">
                            <th colspan="5" scope="rowgroup">{{ $label }}</th>
                        </tr>
                        @forelse ($absences[$key] as $absence)
                            <tr>
                                <td class="sfk-board-time" data-label="日付">{{ $absence['date']->format('n/j') }}（{{ $weekdays[(int) $absence['date']->format('w')] }}）</td>
                                <td class="sfk-board-person" data-label="氏名">
                                    <span class="sfk-board-avatar" aria-hidden="true">{{ $initial($absence['name']) }}</span>
                                    <a href="{{ $absence['url'] }}">{{ $absence['name'] }}</a>
                                </td>
                                <td data-label="区分">{{ collect([$absence['category'], $absence['type']])->filter()->implode('・') }}</td>
                                <td class="sfk-board-time" data-label="時間">{{ filled($absence['time']) ? $absence['time'] : '—' }}</td>
                                <td data-label="状況">
                                    <span class="sfk-board-chip {{ $absence['approved'] ? 'sfk-tone-green' : 'sfk-tone-amber' }}">{{ $absence['approved'] ? '承認済' : '申請中' }}</span>
                                </td>
                            </tr>
                        @empty
                            <tr class="sfk-board-empty">
                                <td colspan="5"><x-core::empty-state compact title="この期間の休暇・勤怠の予定はありません" why="申請管理で申請・承認された休暇や遅刻・早退があると、ここに表示されます。" :action="($leaveUrl = \Modules\HumanResources\Filament\Resources\LeaveRequests\LeaveRequestResource::newRecordUrl()) !== null ? '休暇を申請する' : null" :href="$leaveUrl" /></td>
                            </tr>
                        @endforelse
                    </tbody>
                @endforeach
            </table>
        </div>
    </section>
</div>
</x-filament-panels::page>
