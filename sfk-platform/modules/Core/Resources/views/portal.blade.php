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

<x-core::layouts.account title="ポータル" :user="$user">
    <style>
        /* /portal (user, 2026-12-08): the greeting, then ONE お知らせ section (PortalNotices) */
        main { max-width: 1040px; }

        /* welcome card: ようこそ, the greeting with the name, the date, the way into the dashboards; a desk on the right */
        .sp-welcome { position: relative; display: flex; align-items: center; min-height: 196px; margin: 2px 0 28px; padding: 28px 32px; overflow: hidden; border-radius: 12px; background: linear-gradient(100deg, #f6f9fe 0%, #edf4fd 50%, #dceafb 100%); box-shadow: 0 0 0 1px #e1ecf7, 0 8px 24px rgba(5, 70, 126, .07); }
        .sp-welcome-text { position: relative; z-index: 1; min-width: 0; max-width: calc(100% - 290px); }
        .sp-eyebrow { margin: 0 0 6px; font-size: 13px; font-weight: 500; color: #1d6fd8; font-variant-numeric: tabular-nums; }
        .sp-welcome h1 { margin: 0; font-size: 22px; font-weight: 700; line-height: 1.4; color: var(--sfk-ink); }
        .sp-welcome h1 > span { white-space: nowrap; }
        .sp-welcome h1 small { font-size: 18px; font-weight: 700; }
        .sp-welcome-note { margin: 8px 0 0; font-size: 14px; color: #4b5563; }
        .sp-open { display: flex; flex-wrap: wrap; align-items: center; gap: 14px; margin-top: 22px; padding-bottom: 36px; }
        .sp-open a { position: relative; display: inline-flex; align-items: center; gap: 8px; height: 40px; padding: 0 18px; border-radius: var(--sfk-radius); background: var(--kt-blue); color: #fff; font-size: 15px; font-weight: 600; transition: transform .15s ease, box-shadow .15s ease, background-color .15s ease; }
        .sp-open a:hover { background: var(--kt-blue-dark); text-decoration: none; transform: translateY(-2px); }
        .sp-open a.is-secondary { background: #fff; color: var(--kt-blue); box-shadow: 0 0 0 1px #c9def7; }
        .sp-open a.is-secondary:hover { background: #f3f7fb; box-shadow: 0 0 0 1px #9fc4ee, 0 6px 14px rgba(5, 70, 126, .12); }
        .sp-open svg { width: 16px; height: 16px; }

        /* "press here" without words (user 2026-12-15): the main dashboard's button (the first) is larger, a ring spreads
           from it, a light runs over it, its arrow nudges forward and a hand taps it; the other buttons' arrows nudge
           gently. Only transform / opacity move (no layout, no repaint of the page); all of it stops once the pointer
           or the keyboard is on the button, and for people who ask their system for less motion. */
        .sp-open a.is-main { height: 48px; padding: 0 24px; font-size: 17px; box-shadow: 0 8px 20px rgba(5, 70, 126, .28); }
        .sp-open a.is-main svg { width: 18px; height: 18px; }
        .sp-ring { position: absolute; inset: 0; border: 2px solid #3b82f6; border-radius: inherit; opacity: 0; pointer-events: none; animation: sp-ring 2.4s ease-out infinite; }
        .sp-ring.is-late { animation-delay: .8s; }
        .sp-shine { position: absolute; inset: 0; overflow: hidden; border-radius: inherit; pointer-events: none; }
        .sp-shine::after { content: ""; position: absolute; top: 0; bottom: 0; left: -40%; width: 30%; background: linear-gradient(100deg, transparent, rgba(255, 255, 255, .45), transparent); transform: translateX(0) skewX(-18deg); animation: sp-shine 3.2s ease-in-out infinite; }
        .sp-arrow { animation: sp-nudge 1.2s ease-in-out infinite; }
        .sp-open a.is-secondary .sp-arrow { animation-duration: 2.4s; }
        .sp-hand { position: absolute; right: -18px; bottom: -40px; width: 46px; height: 46px; pointer-events: none; transform-origin: 40% 10%; animation: sp-tap 2.4s ease-in-out infinite; }
        .sp-open a.is-main .sp-hand svg { display: block; width: 46px; height: 46px; filter: drop-shadow(0 3px 4px rgba(5, 40, 80, .25)); }
        .sp-hand-dot { position: absolute; left: 8px; top: -7px; width: 24px; height: 24px; border: 2px solid #3b82f6; border-radius: 9999px; opacity: 0; animation: sp-dot 2.4s ease-out infinite; }
        .sp-open a.is-main:hover .sp-ring, .sp-open a.is-main:focus-visible .sp-ring,
        .sp-open a.is-main:hover .sp-hand, .sp-open a.is-main:focus-visible .sp-hand { animation: none; opacity: 0; }
        .sp-open a:hover .sp-arrow, .sp-open a:focus-visible .sp-arrow { animation: none; transform: translateX(4px); }
        @keyframes sp-ring { 0% { opacity: .75; transform: scale(1); } 80%, 100% { opacity: 0; transform: scale(1.12, 1.6); } }
        @keyframes sp-shine { 0%, 55% { transform: translateX(0) skewX(-18deg); } 100% { transform: translateX(560%) skewX(-18deg); } }
        @keyframes sp-nudge { 0%, 100% { transform: translateX(0); } 50% { transform: translateX(5px); } }
        /* the hand comes in, presses (smaller), lets go and leaves */
        @keyframes sp-tap {
            0% { opacity: 0; transform: translate(18px, 16px) rotate(-18deg); }
            22% { opacity: 1; transform: translate(0, 0) rotate(-18deg); }
            34% { opacity: 1; transform: translate(-1px, -2px) rotate(-18deg) scale(.86); }
            46% { opacity: 1; transform: translate(0, 0) rotate(-18deg) scale(1); }
            78% { opacity: 1; transform: translate(0, 0) rotate(-18deg); }
            100% { opacity: 0; transform: translate(18px, 16px) rotate(-18deg); }
        }
        /* where the finger presses: a ring that spreads */
        @keyframes sp-dot { 0%, 30% { opacity: 0; transform: scale(.4); } 36% { opacity: .9; transform: scale(.6); } 62%, 100% { opacity: 0; transform: scale(1.8); } }
        @media (prefers-reduced-motion: reduce) {
            .sp-ring, .sp-shine::after, .sp-arrow, .sp-hand-dot { animation: none; }
            .sp-hand { animation: none; transform: rotate(-18deg); }
        }
        .sp-welcome-art { position: absolute; right: 12px; bottom: 0; width: 270px; height: 170px; pointer-events: none; }
        @media (max-width: 640px) {
            .sp-welcome { min-height: 0; padding: 22px 20px 24px; }
            .sp-welcome-text { max-width: none; }
            .sp-welcome h1 > span { white-space: normal; overflow-wrap: anywhere; }
            .sp-welcome-art { right: -40px; opacity: .25; }
        }

        /* お知らせ: one card — the head (title, count, 追加 / 管理 for administrators), then a row per notice */
        .sp-notice { overflow: hidden; border-radius: 12px; background: #fff; box-shadow: 0 0 0 1px #e1ecf7, 0 8px 24px rgba(5, 70, 126, .07); }
        .sp-notice-head { display: flex; flex-wrap: wrap; align-items: center; gap: 8px 12px; padding: 14px 20px; border-bottom: 1px solid #e4ebf3; }
        .sp-notice-icon { width: 22px; height: 22px; flex: none; color: #1d6fd8; }
        .sp-notice-title { margin: 0; font-size: 18px; font-weight: 700; line-height: 1.3; color: var(--sfk-ink); }
        .sp-notice-count { display: grid; place-items: center; min-width: 22px; height: 22px; padding: 0 6px; border-radius: 9999px; background: #e7f0fb; color: #1d6fd8; font-size: 12px; font-weight: 700; }
        .sp-notice-tools { display: flex; gap: 8px; margin-left: auto; }
        .sp-notice-tools a { display: inline-flex; align-items: center; gap: 6px; height: 32px; padding: 0 12px; border-radius: var(--sfk-radius); box-shadow: 0 0 0 1px var(--kt-border); color: var(--sfk-ink); font-size: 13px; font-weight: 600; }
        .sp-notice-tools a:hover { background: #f3f7fb; text-decoration: none; }
        .sp-notice-tools a.is-primary { background: var(--kt-blue); box-shadow: none; color: #fff; }
        .sp-notice-tools a.is-primary:hover { background: var(--kt-blue-dark); }
        .sp-notice-tools svg { width: 15px; height: 15px; }
        .sp-notice-none { margin: 0; padding: 28px 20px; text-align: center; font-size: 13px; color: var(--kt-muted); }
        .sp-notice-list { margin: 0; padding: 0; list-style: none; }
        .sp-notice-item + .sp-notice-item { border-top: 1px solid #edf1f6; }
        .sp-notice-item details > summary { display: flex; align-items: center; gap: 12px; padding: 14px 20px; cursor: pointer; list-style: none; }
        .sp-notice-item details > summary::-webkit-details-marker { display: none; }
        .sp-notice-item details > summary:hover { background: #f8fafd; }
        .sp-notice-item time { flex: none; color: var(--kt-muted); font-size: 13px; font-variant-numeric: tabular-nums; }
        .sp-notice-item strong { flex: 1; min-width: 0; color: var(--sfk-ink); font-size: 14px; font-weight: 600; overflow-wrap: anywhere; }
        .sp-notice-item.is-important strong { color: #b91c1c; }
        .sp-tag { flex: none; padding: 1px 8px; border-radius: 6px; font-size: 12px; font-weight: 600; line-height: 1.6; }
        .sp-tag.is-important { background: #fde8e8; color: #b91c1c; }
        .sp-tag.is-pinned { background: #e7f0fb; color: #1d6fd8; }
        .sp-tag.is-new { background: #e7f6ec; color: #15803d; }
        .sp-chevron { width: 16px; height: 16px; flex: none; color: var(--kt-muted); transition: transform .15s; }
        /* 重要 and NEW notices draw the eye (user 2026-12-15): 重要 always on a red ground with a red bar and a red beacon,
           NEW on a green one; the megaphone sways while there is one — animation only, no hand (user 2026-12-15). Only
           transform / opacity move; nothing moves for people who ask for less motion.
           Literal colours as the rest of this page: the panel tokens are not loaded here. */
        .sp-notice-item { position: relative; }
        .sp-notice-item.is-important { background: #fff1f1; box-shadow: inset 4px 0 0 #dc2626; }
        .sp-notice-item.is-new:not(.is-important) { background: #edf9f1; box-shadow: inset 4px 0 0 #16a34a; }
        .sp-notice-item.is-important details > summary:hover, .sp-notice-item.is-new details > summary:hover { background: rgba(255, 255, 255, .45); }
        .sp-notice-item.is-new strong { font-weight: 700; }
        .sp-notice-item.is-important .sp-tag.is-important { background: #dc2626; color: #fff; }
        .sp-notice-item.is-new .sp-tag.is-new { background: #16a34a; color: #fff; }
        .sp-beacon { position: relative; flex: none; width: 10px; height: 10px; border-radius: 9999px; background: #16a34a; }
        .sp-notice-item.is-important .sp-beacon { background: #dc2626; }
        .sp-beacon::after { content: ""; position: absolute; inset: -5px; border: 2px solid currentColor; border-radius: 9999px; color: #16a34a; opacity: 0; animation: sp-beacon 2s ease-out infinite; }
        .sp-notice-item.is-important .sp-beacon::after { color: #dc2626; }
        .sp-notice.has-news .sp-notice-icon { transform-origin: 30% 60%; animation: sp-sway 3.2s ease-in-out infinite; }
        @keyframes sp-beacon { 0% { opacity: .9; transform: scale(.6); } 80%, 100% { opacity: 0; transform: scale(1.6); } }
        @keyframes sp-sway { 0%, 34%, 100% { transform: rotate(0); } 6%, 18% { transform: rotate(-10deg); } 12%, 24% { transform: rotate(8deg); } }
        @media (prefers-reduced-motion: reduce) {
            .sp-beacon::after, .sp-notice.has-news .sp-notice-icon { animation: none; }
        }
        .sp-notice-item details[open] .sp-chevron { transform: rotate(180deg); }
        .sp-notice-body { padding: 0 20px 20px 20px; }
        @media (max-width: 640px) {
            .sp-notice-head, .sp-notice-item details > summary { padding: 12px 14px; }
            .sp-notice-item details > summary { flex-wrap: wrap; gap: 6px 10px; }
            .sp-notice-item strong { flex-basis: 100%; order: 3; }
            .sp-notice-body { padding: 0 14px 16px; }
        }

        .sp-notice-content { font-size: 14px; line-height: 1.7; color: #1f2937; overflow-x: auto; }
        .sp-notice-content > * + * { margin-top: 10px; }
        .sp-notice-content p { margin: 0; }
        .sp-notice-content a { color: #1d6fd8; text-decoration: underline; }
        .sp-notice-content strong { font-weight: 700; }
        /* 文字色 of the editor: <span class="color" style="--color: …"> */
        .sp-notice-content .color { color: var(--color); }
        .sp-notice-content h2 { margin: 14px 0 4px; font-size: 18px; font-weight: 700; }
        /* 見出し (H3): a heading with a blue bar */
        .sp-notice-content h3 { display: flex; align-items: center; gap: 10px; margin: 18px 0 6px; font-size: 16px; font-weight: 700; color: var(--sfk-ink); }
        .sp-notice-content h3::before { content: ""; flex: none; width: 4px; height: 20px; border-radius: 2px; background: #1d6fd8; }
        /* 引用: a box — red with ! (an important point), amber with ⚠ when its text is orange / amber */
        .sp-notice-content blockquote { position: relative; margin: 0; padding: 10px 16px 10px 52px; border: 0; border-radius: 8px; background: #fde8e8; color: #dc2626; font-size: 15px; font-weight: 700; }
        .sp-notice-content blockquote::before { content: "!"; position: absolute; left: 14px; top: 50%; display: grid; place-items: center; width: 26px; height: 26px; border-radius: 9999px; background: #e11d27; color: #fff; font-size: 16px; font-weight: 900; transform: translateY(-50%); }
        .sp-notice-content blockquote:has(.color[data-color="orange"], .color[data-color="amber"]) { background: #fef3dc; color: #1f2937; font-size: 14px; }
        .sp-notice-content blockquote:has(.color[data-color="orange"], .color[data-color="amber"])::before { content: ""; width: 28px; height: 25px; border-radius: 0; background: #f59e0b; clip-path: polygon(50% 0, 100% 100%, 0 100%); }
        .sp-notice-content blockquote:has(.color[data-color="orange"], .color[data-color="amber"])::after { content: "!"; position: absolute; left: 25px; top: 50%; color: #fff; font-size: 14px; font-weight: 900; transform: translateY(-36%); }
        .sp-notice-content blockquote p + p { margin-top: 4px; }
        /* ハイライト: a chip — the ※注 labels and marked words; orange when its text is orange / amber */
        .sp-notice-content mark { display: inline-block; padding: 0 8px; border-radius: 6px; background: #e3effb; color: #1d6fd8; font-weight: 700; line-height: 1.75; }
        .sp-notice-content mark:has(.color[data-color="orange"], .color[data-color="amber"]),
        .sp-notice-content .color[data-color="orange"] mark,
        .sp-notice-content .color[data-color="amber"] mark { background: #fdebd8; }
        .sp-notice-content mark .color { color: inherit; }
        .sp-notice-content mark:has(.color[data-color="orange"], .color[data-color="amber"]) { color: #ea7a17; }
        /* a line starting with a chip (※注1 …): indented, the chip and the text in two columns */
        .sp-notice-content > p:has(> mark:first-child) { margin: 6px 0 0 20px; }
        .sp-notice-content > p > mark:first-child { min-width: 60px; margin-right: 22px; text-align: center; }
        .sp-notice-content > h3 + p:has(> mark:first-child) { margin-top: 0; }
        .sp-notice-content hr { margin: 16px 0; border: 0; border-top: 1px solid #dfe5ec; }
        .sp-notice-content ul { margin: 12px 0 0; padding: 0; list-style: none; }
        .sp-notice-content ul li { position: relative; padding-left: 40px; }
        .sp-notice-content ul li + li { margin-top: 8px; }
        .sp-notice-content ul li::before { content: ""; position: absolute; left: 12px; top: .65em; width: 7px; height: 7px; border-radius: 9999px; background: #1d6fd8; }
        .sp-notice-content ol { list-style: decimal; padding-left: 24px; }
        .sp-notice-content table { border-collapse: collapse; margin: 8px 0; }
        .sp-notice-content td, .sp-notice-content th { border: 1px solid var(--kt-border); padding: 4px 8px; }
        /* phones: the ※注 chip above its text, no deep indents */
        @media (max-width: 520px) {
            .sp-notice-content { font-size: 13px; }
            .sp-notice-content blockquote { padding-left: 46px; font-size: 14px; }
            .sp-notice-content blockquote::before { left: 12px; }
            .sp-notice-content > p:has(> mark:first-child) { margin-left: 0; }
            .sp-notice-content > p > mark:first-child { display: table; min-width: 0; margin: 0 0 2px; }
            .sp-notice-content ul li { padding-left: 22px; }
            .sp-notice-content ul li::before { left: 6px; }
        }
    </style>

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
</x-core::layouts.account>
