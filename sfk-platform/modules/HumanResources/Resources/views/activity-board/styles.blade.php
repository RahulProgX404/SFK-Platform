{{--
    Styles of 行先掲示板 (hr::activity-board.page), its icon (hr::activity-board.icon) and its button in the top bar of the
    dashboard's home (hr::activity-board.topbar-button). Part of the theme (ThemeAssets::extend, HumanResourcesServiceProvider), scoped to
    their own classes; only the --sfk-* tokens.
--}}
<style>
    .sfk-board { display: grid; gap: var(--sfk-space-5); padding: var(--sfk-space-5) var(--sfk-gutter) var(--sfk-space-8); }
    .sfk-board-bar { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--sfk-space-3); }
    .sfk-board-day { display: flex; align-items: center; gap: var(--sfk-space-2); }
    .sfk-board-step, .sfk-board-today { display: inline-grid; place-items: center; height: var(--sfk-control); min-width: var(--sfk-control); padding: 0 var(--sfk-space-3); border: 1px solid var(--sfk-line); border-radius: var(--sfk-radius); background: var(--sfk-surface); color: var(--sfk-text); font-size: var(--sfk-fs-label); cursor: pointer; }
    .sfk-board-step { padding: 0; }
    .sfk-board-step .fi-icon { width: 18px; height: 18px; }
    .sfk-board-step:hover, .sfk-board-today:hover { background: var(--sfk-hover); }
    .sfk-board-today.is-current { color: var(--sfk-muted); cursor: default; }
    .sfk-board-today.is-current:hover { background: var(--sfk-surface); }
    .sfk-board-date { position: relative; display: inline-flex; align-items: center; height: var(--sfk-control); padding: 0 var(--sfk-space-4); border: 1px solid var(--sfk-line); border-radius: var(--sfk-radius); background: var(--sfk-surface); color: var(--sfk-ink); font-size: var(--sfk-fs-heading); font-weight: var(--sfk-fw-semibold); font-variant-numeric: tabular-nums; cursor: pointer; }
    .sfk-board-date:hover { background: var(--sfk-hover); }
    /* the native date picker over the label: a click opens it */
    .sfk-board-date input { position: absolute; inset: 0; width: 100%; height: 100%; opacity: 0; cursor: pointer; }
    .sfk-board-date input::-webkit-calendar-picker-indicator { position: absolute; inset: 0; width: 100%; height: 100%; cursor: pointer; }

    .sfk-board-card { display: grid; gap: var(--sfk-space-4); padding: var(--sfk-space-5); border-radius: var(--sfk-radius-lg); box-shadow: 0 0 0 1px var(--sfk-line); background: var(--sfk-surface); }
    .sfk-board-card-head { display: flex; align-items: center; justify-content: space-between; gap: var(--sfk-space-3); }
    .sfk-board-card-head h2 { margin: 0; color: var(--sfk-ink); font-size: var(--sfk-fs-heading); font-weight: var(--sfk-fw-bold); }
    .sfk-board-count { color: var(--sfk-muted); font-size: var(--sfk-fs-small); font-variant-numeric: tabular-nums; }
    .sfk-board-more { display: grid; place-items: center; width: 28px; height: 28px; border-radius: 50%; box-shadow: 0 0 0 1px var(--sfk-line); color: var(--sfk-muted); }
    .sfk-board-more:hover { background: var(--sfk-hover); color: var(--sfk-ink); }
    .sfk-board-more .fi-icon { width: 16px; height: 16px; }
    .sfk-board-none { margin: 0; padding: var(--sfk-space-6) 0; color: var(--sfk-muted); font-size: var(--sfk-fs-small); text-align: center; }

    .sfk-board-avatar { flex: none; display: inline-grid; place-items: center; width: 28px; height: 28px; border-radius: 50%; background: var(--sfk-primary); color: #ffffff; font-size: var(--sfk-fs-badge); font-weight: var(--sfk-fw-semibold); }
    .sfk-board-chip { display: inline-block; padding: 1px 8px; border-radius: 9999px; background: var(--sfk-tone-soft); color: var(--sfk-tone); font-size: var(--sfk-fs-badge); font-weight: var(--sfk-fw-semibold); white-space: nowrap; font-variant-numeric: tabular-nums; }

    .sfk-board-table td { vertical-align: middle; }
    .sfk-board-person { white-space: nowrap; }
    .sfk-board-person > span:last-child { margin-inline-start: var(--sfk-space-2); color: var(--sfk-ink); font-weight: var(--sfk-fw-medium); }
    .sfk-board-reason { max-width: 28rem; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .sfk-board-time { white-space: nowrap; font-variant-numeric: tabular-nums; }
    .sfk-board-actions { width: 1%; white-space: nowrap; text-align: end; }
    .sfk-board-actions-row { display: inline-flex; flex-wrap: nowrap; align-items: center; justify-content: flex-end; gap: var(--sfk-space-1); }
    .sfk-board-actions-row > * { flex: none; }
    .sfk-board-table tr.is-done td:not(.sfk-board-actions) { color: var(--sfk-muted); }
    /* phones: one card per outing */
    @media (max-width: 639px) {
        .sfk-board-table thead { display: none; }
        .sfk-board-table, .sfk-board-table tbody, .sfk-board-table tr, .sfk-board-table td { display: block; width: auto; }
        .sfk-board-table tr { padding: var(--sfk-space-3) 0; border-top: 1px solid var(--sfk-line-soft); }
        .sfk-board-table td { padding: 2px 12px !important; border: 0 !important; }
        .sfk-board-table td[data-label]:not(.sfk-board-person)::before { content: attr(data-label) "："; color: var(--sfk-muted); font-size: var(--sfk-fs-small); }
        .sfk-board-reason { max-width: none; white-space: normal; }
        .sfk-board-actions { text-align: start; }
    }

    /* 休暇・勤怠予定: 今日 / 明日 / 今後の予定 */
    .sfk-board-absences .sfk-board-group th { padding: 8px 12px !important; background: var(--sfk-primary-soft) !important; color: var(--sfk-ink) !important; font-size: var(--sfk-fs-small); font-weight: var(--sfk-fw-semibold); text-align: start; }
    .sfk-board-absences .sfk-board-person a { margin-inline-start: var(--sfk-space-2); color: var(--sfk-ink); font-weight: var(--sfk-fw-medium); }
    .sfk-board-absences .sfk-board-person a:hover { color: var(--sfk-primary); text-decoration: underline; }
    .sfk-board-absences .sfk-board-empty td { color: var(--sfk-muted); font-size: var(--sfk-fs-small); }
    @media (max-width: 639px) {
        .sfk-board-absences .sfk-board-group th { display: block; }
        .sfk-board-absences .sfk-board-empty td::before { content: none; }
    }

    /* the user's own status (today): who / where + their next step */
    .sfk-board-me { display: flex; flex-wrap: wrap; align-items: center; gap: var(--sfk-space-4); padding: var(--sfk-space-4) var(--sfk-space-5); border-radius: var(--sfk-radius-lg); background: var(--sfk-tone-soft); box-shadow: inset 4px 0 0 var(--sfk-tone), 0 0 0 1px var(--sfk-line); }
    .sfk-board-me-text { flex: 1 1 16rem; min-width: 0; display: grid; gap: var(--sfk-space-1); }
    .sfk-board-me-head { display: flex; align-items: center; gap: var(--sfk-space-2); margin: 0; color: var(--sfk-ink); font-size: var(--sfk-fs-heading); font-weight: var(--sfk-fw-semibold); }
    .sfk-board-me-head .sfk-board-chip { font-size: var(--sfk-fs-small); padding: 2px 10px; background: var(--sfk-surface); }
    .sfk-board-me-detail { display: flex; flex-wrap: wrap; gap: var(--sfk-space-1) var(--sfk-space-3); margin: 0; color: var(--sfk-text); font-size: var(--sfk-fs-body); }
    .sfk-board-me-reason { overflow-wrap: anywhere; }
    .sfk-board-me-back { color: var(--sfk-ink); font-weight: var(--sfk-fw-semibold); font-variant-numeric: tabular-nums; }
    .sfk-board-me-actions { display: flex; flex-wrap: wrap; align-items: center; gap: var(--sfk-space-2); }
    .sfk-board-avatar.is-large { width: 40px; height: 40px; font-size: var(--sfk-fs-body); }

    /* 在席状況: the filters (one tap, no request) and the search */
    .sfk-wb-tools { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--sfk-space-3); }
    .sfk-wb-filters { display: flex; flex-wrap: wrap; gap: var(--sfk-space-2); }
    .sfk-wb-filter { display: inline-flex; align-items: center; gap: var(--sfk-space-2); height: var(--sfk-control); padding: 0 var(--sfk-space-3); border: 1px solid var(--sfk-line); border-radius: 9999px; background: var(--sfk-surface); color: var(--sfk-text); font-size: var(--sfk-fs-label); cursor: pointer; }
    .sfk-wb-filter:hover { background: var(--sfk-hover); }
    .sfk-wb-filter.is-active { border-color: var(--sfk-primary); background: var(--sfk-primary-soft); color: var(--sfk-primary-dark, var(--sfk-primary)); font-weight: var(--sfk-fw-semibold); }
    .sfk-wb-filter-count { min-width: 1.5em; padding: 0 6px; border-radius: 9999px; background: var(--sfk-head); color: var(--sfk-ink); font-size: var(--sfk-fs-badge); font-weight: var(--sfk-fw-semibold); font-variant-numeric: tabular-nums; text-align: center; }
    .sfk-wb-dot { width: 8px; height: 8px; border-radius: 50%; }
    .sfk-wb-filter-in .sfk-wb-dot { background: #16956b; }
    .sfk-wb-filter-out .sfk-wb-dot { background: var(--sfk-primary); }
    .sfk-wb-search { display: inline-flex; align-items: center; gap: var(--sfk-space-2); height: var(--sfk-control); width: min(100%, 16rem); padding: 0 var(--sfk-space-3); border: 1px solid var(--sfk-line); border-radius: var(--sfk-radius); background: var(--sfk-surface); color: var(--sfk-muted); }
    .sfk-wb-search:focus-within { border-color: var(--sfk-primary); }
    .sfk-wb-search .fi-icon { width: 16px; height: 16px; flex: none; }
    .sfk-wb-search input { flex: 1; min-width: 0; border: 0; padding: 0; background: transparent; color: var(--sfk-ink); font-size: var(--sfk-fs-body); outline: none; box-shadow: none; }

    /* the whiteboard: one card per person, coloured by where they are (white while 在社) */
    .sfk-wb-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(15rem, 1fr)); align-items: start; gap: var(--sfk-space-3); }
    .sfk-wb-card { display: grid; align-content: start; gap: var(--sfk-space-2); min-width: 0; padding: var(--sfk-space-3) var(--sfk-space-4); border-radius: var(--sfk-radius-lg); background: var(--sfk-surface); box-shadow: inset 4px 0 0 var(--sfk-tone), 0 0 0 1px var(--sfk-line); }
    .sfk-wb-card.is-out, .sfk-wb-card.is-overdue, .sfk-wb-card.is-leave { background: var(--sfk-tone-soft); }
    /* 在社 is the usual state: no colour bar, only its chip — the colours point at who is away */
    .sfk-wb-card.is-in { box-shadow: 0 0 0 1px var(--sfk-line); }
    .sfk-wb-card.is-in.is-me { box-shadow: 0 0 0 2px var(--sfk-primary); }
    .sfk-wb-card.is-unknown { box-shadow: 0 0 0 1px var(--sfk-line-soft); }
    .sfk-wb-card.is-unknown .sfk-wb-name { color: var(--sfk-muted); }
    .sfk-wb-card.is-me { box-shadow: inset 4px 0 0 var(--sfk-tone), 0 0 0 2px var(--sfk-primary); }
    .sfk-wb-head { display: flex; align-items: center; gap: var(--sfk-space-2); min-width: 0; }
    .sfk-wb-name { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; color: var(--sfk-ink); font-size: var(--sfk-fs-body); font-weight: var(--sfk-fw-semibold); }
    .sfk-wb-card .sfk-board-chip { flex: none; background: var(--sfk-surface); box-shadow: inset 0 0 0 1px var(--sfk-tone); }
    .sfk-wb-card.is-in .sfk-board-chip { background: var(--sfk-tone-soft); box-shadow: none; }
    .sfk-wb-reason { margin: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; color: var(--sfk-text); font-size: var(--sfk-fs-small); }
    .sfk-wb-time { display: flex; align-items: baseline; gap: var(--sfk-space-2); margin: 0; color: var(--sfk-muted); font-size: var(--sfk-fs-small); }
    .sfk-wb-time strong { color: var(--sfk-ink); font-size: var(--sfk-fs-figure); font-weight: var(--sfk-fw-bold); font-variant-numeric: tabular-nums; }
    .sfk-wb-card.is-overdue .sfk-wb-time strong { color: var(--sfk-tone); }
    .sfk-wb-meta { margin: 0; color: var(--sfk-muted); font-size: var(--sfk-fs-small); font-variant-numeric: tabular-nums; }
    .sfk-wb-actions { display: flex; flex-wrap: wrap; align-items: center; justify-content: flex-end; gap: var(--sfk-space-1); }
    @media (max-width: 639px) {
        .sfk-wb-grid { grid-template-columns: 1fr; }
        .sfk-wb-search { width: 100%; }
        .sfk-board-me-actions { width: 100%; }
    }

    /* the board's own icon inside Filament's icon box (sidebar, top bar) */
    .sfk-board-icon { display: block; width: 100%; height: 100%; }

    /* the top bar of the dashboard's home: labelled like アプリ, with the number of people out now — first, before アプリ
       (user 2026-12-04; the hooks of the top bar draw アプリ first, so the flex order puts it ahead) */
    .fi-topbar-end > .sfk-board-trigger { order: -1; }
    .sfk-board-trigger { display: inline-flex; align-items: center; gap: 8px; height: 38px; padding: 0 12px 0 10px; border-radius: 9999px; background: var(--sfk-page); box-shadow: inset 0 0 0 1px var(--sfk-line); color: var(--sfk-ink); font-size: var(--sfk-fs-label); font-weight: var(--sfk-fw-semibold); white-space: nowrap; }
    .sfk-board-trigger:hover { background: var(--sfk-primary-soft); box-shadow: inset 0 0 0 1px var(--sfk-primary-soft-strong); color: var(--sfk-primary-dark, var(--sfk-primary)); }
    .sfk-board-trigger .fi-icon { width: 20px; height: 20px; color: var(--sfk-primary); }
    .sfk-board-trigger-count { display: inline-grid; place-items: center; min-width: 20px; height: 20px; padding: 0 6px; border-radius: 9999px; background: var(--sfk-primary); color: #ffffff; font-size: var(--sfk-fs-badge); font-variant-numeric: tabular-nums; }
    @media (max-width: 639px) {
        .sfk-board-trigger { padding: 0 8px; }
        .sfk-board-trigger-label { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); white-space: nowrap; }
    }
</style>
