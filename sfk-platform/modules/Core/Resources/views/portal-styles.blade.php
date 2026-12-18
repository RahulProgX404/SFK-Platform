{{-- The portal's look (core::portal), in Core AccountAssets' cached stylesheet. --}}
<style>
    /* /portal (user, 2026-12-08): the greeting, then ONE お知らせ section (PortalNotices) */
    body.is-portal main { max-width: 1040px; }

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
