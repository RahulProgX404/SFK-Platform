{{--
    Styles of 取引先ポータル for the company (partner-portal::staff.page, PartnerPortalPage). Part of the theme
    (ThemeAssets::extend, PartnerPortalServiceProvider), scoped to their own classes; only the --sfk-* tokens.
--}}
<style>
    .sfk-pp { display: flex; flex-direction: column; gap: var(--sfk-space-5); padding: var(--sfk-space-5) var(--sfk-gutter) var(--sfk-space-8); }
    .sfk-pp-bar { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--sfk-space-3); border-bottom: 1px solid var(--sfk-line); }
    .sfk-pp-tabs { display: flex; gap: var(--sfk-space-1); }
    .sfk-pp-tabs button { display: inline-flex; align-items: center; gap: 6px; height: 40px; padding: 0 var(--sfk-space-4); border-bottom: 2px solid transparent; color: var(--sfk-muted); font-size: var(--sfk-fs-label); font-weight: var(--sfk-fw-medium); }
    .sfk-pp-tabs button:hover { color: var(--sfk-ink); }
    .sfk-pp-tabs button.is-active { border-bottom-color: var(--sfk-primary); color: var(--sfk-primary); }
    .sfk-pp-tabs b { display: inline-grid; place-items: center; min-width: 18px; height: 18px; padding: 0 5px; border-radius: 9999px; background: var(--sfk-danger); color: #fff; font-size: 11px; font-weight: var(--sfk-fw-bold); }
    .sfk-pp-tools { display: flex; align-items: center; gap: var(--sfk-space-2); flex-wrap: wrap; padding-bottom: 6px; }
    .sfk-pp-card { border-radius: var(--sfk-radius-lg); background: var(--sfk-surface); box-shadow: var(--sfk-ring), var(--sfk-shadow); }
    .sfk-pp-card > .sfk-pp-bar { padding: var(--sfk-space-3) var(--sfk-space-4); }
    .sfk-pp-card > .sfk-pp-bar .sfk-pp-tools { padding-bottom: 0; }
    .sfk-pp-login-url { display: flex; flex-wrap: wrap; align-items: center; gap: var(--sfk-space-2); font-size: var(--sfk-fs-small); color: var(--sfk-muted); }
    .sfk-pp-login-url a { color: var(--sfk-primary); }
    .sfk-pp-login-url button { padding: 0 8px; border: 1px solid var(--sfk-line); border-radius: var(--sfk-radius); background: var(--sfk-surface); color: var(--sfk-text); line-height: 1.8; }
    .sfk-pp-search { width: 260px; height: var(--sfk-control); padding: 0 10px; border: 1px solid var(--sfk-line-strong); border-radius: var(--sfk-radius); background: var(--sfk-surface); font-size: var(--sfk-fs-body); }
    .sfk-pp-none { margin: 0; padding: var(--sfk-space-8) var(--sfk-space-4); color: var(--sfk-muted); font-size: var(--sfk-fs-small); text-align: center; }
    .sfk-pp-tag { display: inline-flex; align-items: center; padding: 0 8px; border-radius: 6px; background: var(--sfk-line-soft); color: var(--sfk-muted); font-size: var(--sfk-fs-badge); font-weight: var(--sfk-fw-semibold); line-height: 1.7; white-space: nowrap; }
    .sfk-pp-tag.is-danger { background: var(--sfk-danger-soft); color: var(--sfk-danger-text); }
    .sfk-pp-tag.is-success { background: var(--sfk-success-soft); color: var(--sfk-success); }
    .sfk-pp-tag.is-info { background: var(--sfk-primary-soft); color: var(--sfk-primary); }

    /* メッセージ: chats left, the open chat right */
    .sfk-pp-inbox { display: grid; grid-template-columns: 320px minmax(0, 1fr); height: calc(100vh - 190px); min-height: 480px; overflow: clip; }
    .sfk-pp-threads { display: flex; flex-direction: column; min-height: 0; border-right: 1px solid var(--sfk-line-soft); }
    .sfk-pp-threads-head { padding: var(--sfk-space-3); border-bottom: 1px solid var(--sfk-line-soft); }
    .sfk-pp-threads-head .sfk-pp-search { width: 100%; }
    .sfk-pp-threads ul { flex: 1; margin: 0; padding: 0; overflow-y: auto; list-style: none; }
    .sfk-pp-thread { display: grid; gap: 2px; width: 100%; padding: 10px 14px; border-bottom: 1px solid var(--sfk-line-soft); text-align: left; }
    .sfk-pp-thread:hover { background: var(--sfk-hover); }
    .sfk-pp-thread.is-open { background: var(--sfk-primary-soft); box-shadow: inset 3px 0 0 var(--sfk-primary); }
    .sfk-pp-thread-top { display: flex; align-items: center; gap: var(--sfk-space-2); }
    .sfk-pp-thread-top strong { flex: 1; min-width: 0; overflow: hidden; color: var(--sfk-ink); font-size: var(--sfk-fs-body); font-weight: var(--sfk-fw-semibold); text-overflow: ellipsis; white-space: nowrap; }
    .sfk-pp-thread-top time { color: var(--sfk-subtle); font-size: var(--sfk-fs-badge); font-variant-numeric: tabular-nums; }
    .sfk-pp-thread-text { overflow: hidden; color: var(--sfk-muted); font-size: var(--sfk-fs-small); text-overflow: ellipsis; white-space: nowrap; }
    .sfk-pp-thread.is-waiting .sfk-pp-thread-text { color: var(--sfk-ink); font-weight: var(--sfk-fw-medium); }

    .sfk-pp-chat { display: flex; flex-direction: column; min-width: 0; min-height: 0; }
    .sfk-pp-chat-head { display: flex; flex-wrap: wrap; align-items: center; gap: var(--sfk-space-3); padding: var(--sfk-space-3) var(--sfk-space-4); border-bottom: 1px solid var(--sfk-line-soft); }
    .sfk-pp-chat-head h2 { flex: 1; min-width: 0; margin: 0; color: var(--sfk-ink); font-size: var(--sfk-fs-heading); font-weight: var(--sfk-fw-bold); }
    .sfk-pp-chat-head span { color: var(--sfk-muted); font-size: var(--sfk-fs-small); }
    .sfk-pp-log { flex: 1; min-height: 0; overflow-y: auto; padding: var(--sfk-space-4); background: var(--sfk-page); }
    .sfk-pp-msg { display: flex; flex-direction: column; align-items: flex-start; max-width: 72%; margin-bottom: var(--sfk-space-3); }
    .sfk-pp-msg.is-staff { align-items: flex-end; margin-left: auto; }
    .sfk-pp-msg-author { margin: 0 4px 3px; color: var(--sfk-muted); font-size: var(--sfk-fs-badge); }
    .sfk-pp-msg-to { margin-left: 6px; padding: 0 6px; border-radius: 4px; background: var(--sfk-primary-soft); color: var(--sfk-primary); font-weight: var(--sfk-fw-semibold); }
    .sfk-pp-msg-bubble { padding: 8px 12px; border-radius: 12px 12px 12px 4px; background: var(--sfk-surface); box-shadow: var(--sfk-ring); color: var(--sfk-ink); font-size: var(--sfk-fs-body); white-space: pre-wrap; overflow-wrap: anywhere; }
    .sfk-pp-msg.is-staff .sfk-pp-msg-bubble { border-radius: 12px 12px 4px 12px; background: var(--sfk-primary); box-shadow: none; color: #fff; }
    .sfk-pp-msg-file { display: inline-flex; align-items: center; gap: 6px; margin-top: 4px; padding: 6px 10px; border-radius: var(--sfk-radius); background: var(--sfk-surface); box-shadow: var(--sfk-ring); color: var(--sfk-ink); font-size: var(--sfk-fs-small); }
    .sfk-pp-msg-file:hover { background: var(--sfk-hover); }
    .sfk-pp-msg-file small { color: var(--sfk-muted); }
    /* 未読 / 既読 (user 2026-12-15, as in a messenger): a line with a filled label where the unread part begins, each unread
       message of the 取引先 ringed with a dot by its name; 既読 under the company's messages the 取引先 has read */
    .sfk-pp-unread-line { display: flex; align-items: center; gap: var(--sfk-space-3); margin: var(--sfk-space-4) 0 var(--sfk-space-3); color: var(--sfk-primary); font-size: var(--sfk-fs-small); font-weight: var(--sfk-fw-bold); animation: sfk-pp-unread-in .5s ease-out both; }
    .sfk-pp-unread-line::before, .sfk-pp-unread-line::after { content: ""; flex: 1; height: 2px; border-radius: 1px; background: var(--sfk-primary); opacity: .45; }
    .sfk-pp-unread-line span { padding: 3px 14px; border-radius: 9999px; background: var(--sfk-primary); color: #fff; box-shadow: 0 2px 8px rgba(5, 70, 126, .25); }
    .sfk-pp-msg.is-unread .sfk-pp-msg-bubble { background: var(--sfk-primary-soft); box-shadow: 0 0 0 2px var(--sfk-primary); }
    .sfk-pp-msg.is-unread .sfk-pp-msg-author::before { content: ""; display: inline-block; width: 8px; height: 8px; margin-right: 6px; border-radius: 9999px; background: var(--sfk-primary); vertical-align: 1px; animation: sfk-pp-unread-dot 1.6s ease-in-out infinite; }
    .sfk-pp-msg-read { margin-right: 6px; color: var(--sfk-primary); font-weight: var(--sfk-fw-semibold); }
    @keyframes sfk-pp-unread-in { from { opacity: 0; transform: translateY(-4px); } to { opacity: 1; transform: none; } }
    @keyframes sfk-pp-unread-dot { 0%, 100% { opacity: 1; } 50% { opacity: .3; } }
    @media (prefers-reduced-motion: reduce) { .sfk-pp-unread-line, .sfk-pp-msg.is-unread .sfk-pp-msg-author::before { animation: none; } }
    .sfk-pp-msg-image { display: block; max-width: 240px; max-height: 200px; margin-top: 4px; border-radius: var(--sfk-radius-lg); box-shadow: var(--sfk-ring); }
    .sfk-pp-msg-meta { margin: 2px 4px 0; color: var(--sfk-subtle); font-size: 11px; font-variant-numeric: tabular-nums; }
    .sfk-pp-reply { display: grid; gap: var(--sfk-space-2); padding: var(--sfk-space-3) var(--sfk-space-4); border-top: 1px solid var(--sfk-line-soft); }
    .sfk-pp-reply-row { display: flex; align-items: flex-end; gap: var(--sfk-space-2); }
    .sfk-pp-reply textarea { flex: 1; min-height: 44px; max-height: 200px; padding: 8px 10px; border: 1px solid var(--sfk-line-strong); border-radius: var(--sfk-radius); font-size: var(--sfk-fs-body); line-height: 1.6; resize: vertical; }
    .sfk-pp-reply textarea:focus { border-color: var(--sfk-primary); box-shadow: var(--sfk-focus); outline: none; }
    .sfk-pp-attach { position: relative; display: inline-grid; place-items: center; flex: none; width: var(--sfk-control); height: var(--sfk-control); border-radius: 9999px; color: var(--sfk-muted); cursor: pointer; }
    .sfk-pp-attach:hover { background: var(--sfk-hover); color: var(--sfk-ink); }
    .sfk-pp-attach input { position: absolute; inset: 0; opacity: 0; cursor: pointer; }
    .sfk-pp-attach svg { width: 20px; height: 20px; }
    .sfk-pp-reply-file { display: flex; align-items: center; gap: var(--sfk-space-2); color: var(--sfk-muted); font-size: var(--sfk-fs-small); }
    .sfk-pp-reply-file button { color: var(--sfk-danger-text); }
    .sfk-pp-error { margin: 0; color: var(--sfk-danger-text); font-size: var(--sfk-fs-small); }
    @media (max-width: 1023px) {
        .sfk-pp-inbox { grid-template-columns: minmax(0, 1fr); height: auto; }
        .sfk-pp-threads ul { max-height: 260px; }
        .sfk-pp-log { max-height: 60vh; }
    }

    /* tables of アカウント / お知らせ / アクセス履歴 */
    .sfk-pp-table-wrap { overflow-x: auto; }
    .sfk-pp-table { width: 100%; border-collapse: collapse; font-size: var(--sfk-fs-body); }
    .sfk-pp-table th { height: var(--sfk-thead); padding: 0 12px; background: var(--sfk-list-head); color: #fff; font-weight: var(--sfk-fw-semibold); text-align: left; white-space: nowrap; }
    .sfk-pp-table td { padding: 8px 12px; border-bottom: 1px solid var(--sfk-line-soft); white-space: nowrap; font-variant-numeric: tabular-nums; }
    .sfk-pp-table tr:hover td { background: var(--sfk-hover); }
    .sfk-pp-table td.is-wrap { min-width: 220px; white-space: normal; }
    .sfk-pp-table .is-muted { color: var(--sfk-muted); }
    .sfk-pp-row-actions { display: flex; justify-content: flex-end; gap: 2px; }
    .sfk-pp-row-actions button, .sfk-pp-row-actions a { display: inline-flex; align-items: center; height: 28px; padding: 0 8px; border-radius: var(--sfk-radius); color: var(--sfk-primary); font-size: var(--sfk-fs-small); white-space: nowrap; }
    .sfk-pp-row-actions button:hover, .sfk-pp-row-actions a:hover { background: var(--sfk-primary-soft); }
    .sfk-pp-row-actions button.is-danger { color: var(--sfk-danger-text); }
    .sfk-pp-row-actions button.is-danger:hover { background: var(--sfk-danger-soft); }

    .sfk-pp-invite { display: grid; gap: var(--sfk-space-2); padding: var(--sfk-space-4); border-radius: var(--sfk-radius-lg); background: var(--sfk-success-soft); box-shadow: 0 0 0 1px color-mix(in srgb, var(--sfk-success) 25%, transparent); }
    .sfk-pp-invite strong { color: var(--sfk-success); font-size: var(--sfk-fs-body); }
    .sfk-pp-invite-row { display: flex; gap: var(--sfk-space-2); }
    .sfk-pp-invite input { flex: 1; min-width: 0; height: var(--sfk-control); padding: 0 10px; border: 1px solid var(--sfk-line-strong); border-radius: var(--sfk-radius); background: var(--sfk-surface); font-size: var(--sfk-fs-small); }
</style>
