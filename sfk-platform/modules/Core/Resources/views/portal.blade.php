@php
    /** @var \App\Models\User $user */
    /** @var list<\Modules\Core\Http\Portal\DashboardEntry> $dashboards */
    /** @var list<array{id: int, title: string, html: string|null, important: bool, pinned: bool, date: string, new: bool}> $notices */
    /** @var string|null $manageUrl 共通管理 → お知らせ (administrators) */
    /** @var string|null $createUrl お知らせを追加 (administrators) */
    /** @var string|null $keyboardUrl Space / Enter opens this dashboard (白石封筒) */
    $now = now();
    $hour = (int) $now->format('G');
    $greeting = match (true) {
        $hour >= 4 && $hour < 11 => 'おはようございます',
        $hour >= 11 && $hour < 18 => 'こんにちは',
        default => 'こんばんは',
    };
@endphp

<x-core::layouts.account title="ポータル" :user="$user" page="is-portal">

    @if (session('status'))
        <div class="kt-alert kt-alert-success" role="status">{{ session('status') }}</div>
    @endif

    <section class="sp-welcome" aria-label="ようこそ">
        <div class="sp-welcome-text">
            <p class="sp-eyebrow">{{ $now->locale('ja')->isoFormat('YYYY年M月D日（ddd）') }}</p>
            <h1><span>{{ $greeting }}、</span><span>{{ $user->name }} <small>さん</small></span></h1>
            <p class="sp-welcome-note">今日もよろしくお願いします。</p>
            @if ($dashboards !== [])
                <nav class="sp-open" aria-label="ダッシュボード">
                    @foreach ($dashboards as $dashboard)
                        <a href="{{ $dashboard->url }}" @class(['is-main' => $loop->first, 'is-secondary' => ! $loop->first])>
                            @if ($loop->first)
                                {{-- the cue to press it (user 2026-12-15): rings, a light, a hand that taps --}}
                                <span class="sp-ring" aria-hidden="true"></span>
                                <span class="sp-ring is-late" aria-hidden="true"></span>
                                <span class="sp-shine" aria-hidden="true"></span>
                            @endif
                            {{ $dashboard->label }}
                            <svg class="sp-arrow" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5 21 12m0 0-7.5 7.5M21 12H3" /></svg>
                            @if ($loop->first)
                                <span class="sp-hand" aria-hidden="true">
                                    <span class="sp-hand-dot"></span>
                                    @include('core::partials.tap-hand')
                                </span>
                            @endif
                        </a>
                    @endforeach
                </nav>
            @endif
        </div>

            {{-- a desk with a laptop, a plant and a cup --}}
            <svg class="sp-welcome-art" viewBox="0 0 270 170" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                <defs>
                    <linearGradient id="sp-glow" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#cfe3fb" stop-opacity="0" /><stop offset="1" stop-color="#b9d6f8" stop-opacity=".9" /></linearGradient>
                    <linearGradient id="sp-screen" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#f4f9ff" /><stop offset="1" stop-color="#dcebfd" /></linearGradient>
                    <linearGradient id="sp-body" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#3a6ea8" /><stop offset="1" stop-color="#22507f" /></linearGradient>
                </defs>
                <ellipse cx="150" cy="150" rx="120" ry="34" fill="url(#sp-glow)" />
                <g fill="#ffffff" fill-opacity=".7"><circle cx="40" cy="34" r="3" /><circle cx="236" cy="22" r="4" /><circle cx="214" cy="56" r="2.5" /></g>
                {{-- laptop --}}
                <rect x="86" y="30" width="134" height="92" rx="7" fill="url(#sp-body)" />
                <rect x="92" y="36" width="122" height="80" rx="3" fill="url(#sp-screen)" />
                <rect x="92" y="36" width="122" height="11" rx="3" fill="#3b82f6" />
                <g fill="#9cc5f6"><rect x="100" y="55" width="44" height="6" rx="3" /><rect x="100" y="66" width="62" height="5" rx="2.5" /><rect x="100" y="76" width="54" height="5" rx="2.5" /></g>
                <rect x="100" y="88" width="50" height="20" rx="3" fill="#ffffff" stroke="#c9def7" />
                <g fill="#3b82f6"><rect x="168" y="86" width="8" height="22" rx="2" /><rect x="180" y="78" width="8" height="30" rx="2" /><rect x="192" y="92" width="8" height="16" rx="2" fill="#93c5fd" /></g>
                <rect x="168" y="56" width="36" height="16" rx="3" fill="#ffffff" stroke="#c9def7" />
                <path d="M74 122 H232 L244 134 Q244 138 240 138 H66 Q62 138 62 134 Z" fill="#d7e3f1" />
                <path d="M136 122 H170 L167 127 H139 Z" fill="#b8c9dc" />
                {{-- plant --}}
                <path d="M40 104 C28 88 30 66 36 54 C44 70 46 88 44 104 Z" fill="#5cc28f" />
                <path d="M46 104 C46 82 56 66 66 60 C66 80 58 96 50 106 Z" fill="#34a873" />
                <path d="M38 106 C24 100 16 88 14 78 C28 82 38 92 42 106 Z" fill="#7fd3a6" />
                <rect x="28" y="104" width="30" height="34" rx="6" fill="#ffffff" stroke="#cfe0f5" />
                {{-- cup --}}
                <rect x="246" y="116" width="20" height="22" rx="4" fill="#ffffff" stroke="#cfe0f5" />
                <path d="M266 121 h3 a5 5 0 0 1 0 10 h-3" fill="none" stroke="#cfe0f5" stroke-width="2.5" />
                <path d="M251 110 c0 -4 4 -4 4 -8 M258 110 c0 -4 4 -4 4 -8" fill="none" stroke="#b9d6f8" stroke-width="1.6" stroke-linecap="round" />
            </svg>
    </section>

    <section @class(['sp-notice', 'has-news' => collect($notices)->contains(fn (array $notice): bool => $notice['important'] || $notice['new'])]) aria-labelledby="sp-notice-title">
        <header class="sp-notice-head">
            <svg class="sp-notice-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M16.881 4.345A23.112 23.112 0 0 1 8.25 6H7.5a5.25 5.25 0 0 0-.88 10.427 21.593 21.593 0 0 0 1.378 3.94c.464 1.004 1.674 1.32 2.582.796l.657-.379c.88-.508 1.165-1.593.772-2.468a17.116 17.116 0 0 1-.628-1.607c1.918.258 3.76.75 5.5 1.446A21.727 21.727 0 0 0 18 11.25c0-2.414-.393-4.735-1.119-6.905ZM18.26 3.74a23.22 23.22 0 0 1 1.24 7.51 23.22 23.22 0 0 1-1.41 7.992.75.75 0 1 0 1.409.516 24.555 24.555 0 0 0 1.415-6.43 2.992 2.992 0 0 0 .836-2.078c0-.807-.319-1.54-.836-2.078a24.65 24.65 0 0 0-1.415-6.43.75.75 0 1 0-1.409.516c.059.16.116.321.17.483Z" /></svg>
            <h2 class="sp-notice-title" id="sp-notice-title">お知らせ</h2>
            @if ($notices !== [])
                <span class="sp-notice-count">{{ count($notices) }}</span>
            @endif
            @if ($createUrl !== null || $manageUrl !== null)
                <span class="sp-notice-tools">
                    @if ($manageUrl !== null)
                        <a href="{{ $manageUrl }}">管理</a>
                    @endif
                    @if ($createUrl !== null)
                        <a href="{{ $createUrl }}" class="is-primary">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M10.75 4.75a.75.75 0 0 0-1.5 0v4.5h-4.5a.75.75 0 0 0 0 1.5h4.5v4.5a.75.75 0 0 0 1.5 0v-4.5h4.5a.75.75 0 0 0 0-1.5h-4.5v-4.5Z" /></svg>
                            お知らせを追加
                        </a>
                    @endif
                </span>
            @endif
        </header>

        @if ($notices === [])
            @if ($createUrl !== null)
                <x-core::empty-state class="sp-notice-none" title="お知らせはありません" why="掲載中のお知らせがないため、表示するものがありません。社内に伝えたいことはここに掲載できます。" action="お知らせを追加" :href="$createUrl" />
            @elseif ($dashboards !== [])
                <x-core::empty-state class="sp-notice-none" title="お知らせはありません" why="会社からのお知らせが掲載されると、ここに表示されます。" action="{{ $dashboards[0]->label }}を開く" :href="$dashboards[0]->url" />
            @else
                <x-core::empty-state class="sp-notice-none" title="お知らせはありません" why="会社からのお知らせが掲載されると、ここに表示されます。" />
            @endif
        @else
            <ul class="sp-notice-list">
                @foreach ($notices as $notice)
                    <li @class(['sp-notice-item', 'is-important' => $notice['important'], 'is-new' => $notice['new']])>
                        {{-- 固定 / 重要 notices and the first one open by themselves; the others open on a click --}}
                        <details @if ($loop->first || $notice['pinned'] || $notice['important']) open @endif>
                            <summary>
                                @if ($notice['important'] || $notice['new'])
                                    <span class="sp-beacon" aria-hidden="true"></span>
                                @endif
                                <time>{{ $notice['date'] }}</time>
                                @if ($notice['pinned'])
                                    <span class="sp-tag is-pinned">固定</span>
                                @endif
                                @if ($notice['important'])
                                    <span class="sp-tag is-important">重要</span>
                                @endif
                                @if ($notice['new'])
                                    <span class="sp-tag is-new">NEW</span>
                                @endif
                                <strong>{{ $notice['title'] }}</strong>
                                @if ($notice['html'] !== null)
                                    <svg class="sp-chevron" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M5.22 8.22a.75.75 0 0 1 1.06 0L10 11.94l3.72-3.72a.75.75 0 1 1 1.06 1.06l-4.25 4.25a.75.75 0 0 1-1.06 0L5.22 9.28a.75.75 0 0 1 0-1.06Z" clip-rule="evenodd" /></svg>
                                @endif
                            </summary>
                            @if ($notice['html'] !== null)
                                <div class="sp-notice-body"><div class="sp-notice-content">{!! $notice['html'] !!}</div></div>
                            @endif
                        </details>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    @if ($keyboardUrl !== null)
        {{-- Space / Enter opens 白石封筒 (the main dashboard) — not while a link, button or field has the focus (they keep
             their own Enter / Space), nor with a modifier key, a held-down key or while typing Japanese (IME).
             Every statement ends with ";": PHP drops the line break after the URL printed by @js. --}}
        <script>
            (() => {
                const url = @js($keyboardUrl);
                const own = 'a[href], button, input, textarea, select, summary, label, [contenteditable]:not([contenteditable="false"]), [role="button"], [role="link"], [role="menuitem"], [role="textbox"]';
                let opening = false;
                window.addEventListener('pageshow', () => { opening = false; });
                document.addEventListener('keydown', (event) => {
                    if (event.key !== 'Enter' && event.key !== ' ' && event.key !== 'Spacebar') return;
                    if (opening || event.defaultPrevented || event.repeat || event.isComposing || event.keyCode === 229) return;
                    if (event.ctrlKey || event.altKey || event.metaKey || event.shiftKey) return;
                    const target = event.target instanceof Element ? event.target : null;
                    if (target && target !== document.body && target.closest(own)) return;
                    event.preventDefault();
                    opening = true;
                    window.location.assign(url);
                });
            })();
        </script>
    @endif

    {{-- the way into a dashboard starts while the pointer rests on its button (or the moment it is pressed): the browser
         fetches the dashboard ahead (Speculation Rules, caching pass 2026-12-18) and opens it from that copy; browsers
         without them just open it --}}
    <script type="speculationrules">{"prefetch": [{"where": {"selector_matches": ".sp-open a[href]"}, "eagerness": "moderate"}]}</script>
</x-core::layouts.account>
