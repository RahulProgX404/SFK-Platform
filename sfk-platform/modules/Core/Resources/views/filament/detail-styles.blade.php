{{--
    The record pages of the apps (HasAppChrome::isDetailPage(): page class `sfk-detail`; not the quick-entry apps, not
    the print view), in the cached theme (ThemeAssets). After the user's receipt-like sample (image.png, 2026-12-10 —
    「詳細」 readable in a second):
    - the record is one white card on the page's grey ground, its title on top (core::filament.record-head);
    - each group heading with its fields is one block (Records\DetailGroups): a bold title (18px) across, its fields
      under it in two columns as 「label ： value」 rows (user 2026-12-10: no lines, a colon, two columns) — the labels
      (14px) left-aligned in a column of their own, the colons of all rows on one straight line at its end, every value
      (16px, semibold) left-aligned right after them; tables and wide panels (サブテーブル, 過去の受注履歴検索 …) across the block;
    - an empty value is a quiet —; legacy SPACERs are left out; tables have a light header row.
--}}
<style>
    .sfk-detail {
        --sfk-detail-width: 1636px; /* the 1,500 px canvas + the card's padding + the コメント | 変更履歴 bar */
        --sfk-detail-pad: 28px;
        --sfk-detail-radius: var(--sfk-radius);
        --sfk-detail-shadow: 0 1px 4px rgba(16, 24, 40, .08);
        --sfk-detail-column: 460px;
        --sfk-detail-column-gap: 80px;
        --sfk-detail-label: 12.5em;
        --sfk-detail-table-head: #eff6f8;
        --sfk-detail-table-line: #e3eaed;
    }

    /* ---- the card ----------------------------------------------------------------------------------------------- */
    .sfk-detail .fi-page-header-main-ctn {
        row-gap: 0;
    }

    .sfk-detail .fi-page-main {
        margin-top: 0;
    }

    .sfk-detail .fi-page-content>.fi-sc {
        width: 100%;
        max-width: var(--sfk-detail-width);
        margin-inline: auto;
    }

    /* the title, the tabs and the record's cards are one card, its frame drawn once around all of it */
    .sfk-detail .fi-sc:has(> .fi-grid-col > .sfk-record-head, > .fi-grid-col > .fi-sc-component > .sfk-record-head) {
        row-gap: 0;
        border-radius: var(--sfk-detail-radius);
        background: var(--sfk-surface);
        box-shadow: var(--sfk-detail-shadow);
    }

    .sfk-record-head {
        padding: 24px var(--sfk-detail-pad) 0;
    }

    .sfk-record-head-title {
        margin: 0;
        color: var(--sfk-ink);
        font-size: 1.25rem;
        font-weight: var(--sfk-fw-bold);
        line-height: 1.3;
        font-variant-numeric: tabular-nums;
        overflow-wrap: anywhere;
    }

    /* the record's cards: their blocks one after another in the card (the cards themselves draw nothing) */
    .sfk-detail .fi-page-content :is(.fi-sc, .kt-record-tabbed):has(> .fi-grid-col > .fi-sc-component > .kt-record, > .fi-grid-col > .kt-record) {
        display: block;
        padding: 16px var(--sfk-detail-pad) 0;
        border-radius: var(--sfk-detail-radius);
        background: var(--sfk-surface);
        box-shadow: var(--sfk-detail-shadow);
    }

    .sfk-detail .fi-sc:has(> .fi-grid-col > .sfk-record-head, > .fi-grid-col > .fi-sc-component > .sfk-record-head) :is(.fi-sc, .kt-record-tabbed):has(> .fi-grid-col > .fi-sc-component > .kt-record, > .fi-grid-col > .kt-record) {
        box-shadow: none;
    }

    .sfk-detail .fi-page-content :is(.fi-sc, .kt-record-tabbed):has(> .fi-grid-col > .fi-sc-component > .kt-record, > .fi-grid-col > .kt-record)>.fi-grid-col,
    .sfk-detail .fi-page-content :is(.fi-sc, .kt-record-tabbed):has(> .fi-grid-col > .fi-sc-component > .kt-record, > .fi-grid-col > .kt-record)>.fi-grid-col>.fi-sc-component,
    .sfk-detail .kt-record:not(.kt-record-titled),
    .sfk-detail .kt-record:not(.kt-record-titled)>.fi-section,
    .sfk-detail .kt-record:not(.kt-record-titled)>.fi-section>.fi-section-content-ctn,
    .sfk-detail .kt-record:not(.kt-record-titled)>.fi-section>.fi-section-content-ctn>.fi-section-content,
    .sfk-detail .kt-record:not(.kt-record-titled)>.fi-section>.fi-section-content-ctn>.fi-section-content>.fi-grid-col {
        display: contents;
    }

    /* the tabs of 01 (基本情報 | 仕入先情報 | 見積履歴 …) and a titled card (開発者用フィールド) */
    .sfk-detail .kt-record-tabbed>.fi-sc>.fi-grid-col:has(> .fi-sc-component > .kt-record-tabs, > .kt-record-tabs),
    .sfk-detail .fi-grid-col:has(> .fi-sc-component > .kt-record-titled) {
        margin-bottom: 24px;
    }

    .sfk-detail .kt-record-tabbed {
        gap: 0;
    }

    .sfk-detail .kt-record-tabbed>.fi-sc {
        display: contents;
    }

    /* ---- the blocks: the title across, the rows in two columns under it (one on a narrow screen; a column is read
       top to bottom, in the layout's order) --------------------------------------------------------------------------- */
    .sfk-detail .sfk-detail-group {
        display: block;
        column-width: var(--sfk-detail-column);
        column-count: 2;
        column-gap: var(--sfk-detail-column-gap);
        padding: 32px 0 36px;
        border-top: 1px solid var(--sfk-line);
    }


    /* inside a block everything is one list: the legacy rows' grids give way to plain rows */
    .sfk-detail .sfk-detail-group :is(.fi-grid, .fi-grid-col, .fi-sc-component):not(.kt-subtable *) {
        display: block;
    }

    .sfk-detail .sfk-detail-group .fi-grid-col:has(> .fi-sc-component > .kt-spacer, > .kt-spacer) {
        display: none;
    }

    .sfk-detail .sfk-detail-group .fi-in-entry:not(.kt-subtable *) {
        break-inside: avoid;
    }

    /* the title, a table (サブテーブル) and a wide panel (過去の受注履歴検索 …) across the block */
    .sfk-detail .sfk-detail-group .fi-grid-col:has(> .fi-sc-component > :is(.kt-record-label, .sfk-order-label, .sfk-order-bag-head),
        > :is(.kt-record-label, .sfk-order-label, .sfk-order-bag-head),
        .kt-subtable, .sfk-order-past, .sfk-related-table, .sfk-data-table-wrap):not(.kt-subtable *) {
        column-span: all;
    }

    .sfk-detail .sfk-detail-group .fi-grid-col:has(.kt-subtable, .sfk-order-past, .sfk-related-table, .sfk-data-table-wrap):not(.kt-subtable *) {
        margin-block: 8px;
    }

    /* a sub-title (刷版, 原価 of 04) stays with the row under it */
    .sfk-detail .sfk-detail-group .fi-grid-col:has(> .fi-sc-component > .sfk-order-sublabel, > .sfk-order-sublabel) {
        break-after: avoid;
        break-inside: avoid;
    }

    /* ---- block titles --------------------------------------------------------------------------------------------- */
    .sfk-detail .sfk-detail-group :is(.kt-record-label, .sfk-order-label),
    .sfk-detail .sfk-detail-group .sfk-order-bag-head {
        display: flex;
        align-items: center;
        gap: 12px;
        width: 100%;
        margin: 0 0 12px;
        padding: 0;
        border: 0;
        border-radius: 0;
        background: none;
        color: var(--sfk-ink);
        font-size: var(--sfk-fs-title);
        font-weight: var(--sfk-fw-bold);
        line-height: 1.4;
        letter-spacing: .02em;
    }

    .sfk-detail .sfk-detail-group :is(.kt-record-label, .sfk-order-label)::before {
        display: none;
    }

    .sfk-detail .sfk-detail-group .sfk-order-bag-head .sfk-order-label {
        width: auto;
        margin: 0;
    }

    .sfk-detail .sfk-detail-group .sfk-order-bag-head>.fi-grid {
        display: flex !important;
        align-items: center;
        gap: 12px;
    }

    /* a title straight after another (e.g. two notes): its small sub-title */
    .sfk-detail .sfk-detail-group .fi-grid-col+.fi-grid-col .kt-record-label {
        margin-top: 4px;
        font-size: var(--sfk-fs-heading);
    }

    /* titles inside a block (刷版, 原価 of 04) */
    .sfk-detail .sfk-detail-group .sfk-order-sublabel {
        display: block;
        margin: 14px 0 4px;
        color: var(--sfk-ink);
        font-size: var(--sfk-fs-heading);
        font-weight: var(--sfk-fw-bold);
    }

    .sfk-detail .sfk-detail-group .sfk-order-sublabel::after {
        display: none;
    }

    /* ---- the rows: 「label ： value」 (user 2026-12-10) — the labels left-aligned in a column of their own, the colons
       of all rows on one straight line at its end, every value left-aligned right after them; no lines, the rows held
       by their spacing ------------------------------------------------------------------------------------------------- */
    .sfk-detail .sfk-detail-group .fi-in-entry {
        display: grid;
        grid-template-columns: var(--sfk-detail-label) minmax(0, 1fr);
        column-gap: 10px;
        align-items: baseline;
        padding: 7px 0;
        border: 0;
    }

    .sfk-detail .sfk-detail-group .fi-in-entry:not(.kt-subtable *)>.fi-in-entry-label-col {
        display: flex;
        align-items: baseline;
        justify-content: space-between;
        gap: 8px;
        text-align: start;
    }

    .sfk-detail .sfk-detail-group .fi-in-entry:not(.kt-subtable *)>.fi-in-entry-label-col::after {
        content: "：";
        flex: none;
        color: var(--sfk-muted);
        font-size: var(--sfk-fs-label);
        line-height: 1.5;
    }

    .sfk-detail .sfk-detail-group .fi-in-entry-label-col,
    .sfk-detail .sfk-detail-group .fi-in-entry-content-col {
        min-width: 0;
    }

    .sfk-detail .sfk-detail-group :is(.fi-in-entry-label-ctn, .fi-in-entry-label) {
        overflow: visible;
        white-space: normal;
        text-overflow: clip;
    }

    .sfk-detail .sfk-detail-group .fi-in-entry-label {
        color: var(--kt-label);
        font-size: var(--sfk-fs-label);
        font-weight: var(--sfk-fw-regular);
        line-height: 1.5;
    }

    .sfk-detail .sfk-detail-group .fi-in-entry-content {
        min-height: 0;
        padding: 0;
        border: 0;
        border-radius: 0;
        background: none;
        color: var(--sfk-ink);
        font-size: var(--sfk-fs-heading);
        font-weight: var(--sfk-fw-semibold);
        line-height: 1.5;
        font-variant-numeric: tabular-nums;
        overflow-wrap: anywhere;
    }

    .sfk-detail .sfk-detail-group .fi-in-entry-content :is(.fi-in-text-item, .fi-in-text) {
        font-size: inherit;
        font-weight: inherit;
        line-height: inherit;
    }

    .sfk-detail .sfk-detail-group .fi-in-placeholder {
        margin: 0;
        color: var(--sfk-subtle);
        font-size: inherit;
        font-weight: var(--sfk-fw-regular);
        line-height: inherit;
    }

    /* a table's entry: its name over the table, which keeps its own frame */
    .sfk-detail .sfk-detail-group .fi-in-entry:has(> .fi-in-entry-content-col .kt-subtable) {
        display: block;
        padding: 6px 0 4px;
    }

    .sfk-detail .sfk-detail-group .fi-in-entry:has(> .fi-in-entry-content-col .kt-subtable)>.fi-in-entry-label-col {
        justify-content: flex-start;
        text-align: start;
    }

    .sfk-detail .sfk-detail-group .fi-in-entry:has(> .fi-in-entry-content-col .kt-subtable)>.fi-in-entry-label-col::after {
        content: none;
    }

    .sfk-detail .sfk-detail-group .fi-in-entry:has(> .fi-in-entry-content-col .kt-subtable) .fi-in-entry-label {
        margin-bottom: 6px;
        font-weight: var(--sfk-fw-semibold);
    }

    .sfk-detail .sfk-detail-group .fi-in-entry:has(> .fi-in-entry-content-col .kt-subtable)>.fi-in-entry-content-col .fi-in-entry-content {
        font-size: var(--sfk-fs-small);
        font-weight: var(--sfk-fw-regular);
    }

    /* ---- tables: light header row, hairline rows ------------------------------------------------------------------- */
    .sfk-detail :is(.kt-subtable, .sfk-related-table, .sfk-order-past-table, .sfk-record-tab-table) {
        border-radius: var(--sfk-detail-radius);
        box-shadow: 0 0 0 1px var(--sfk-detail-table-line);
    }

    .sfk-detail .kt-subtable>table>thead>tr>th,
    .sfk-detail .kt-subtable>table>thead>tr>th.fi-fo-table-repeater-empty-header-cell,
    .sfk-detail :is(.sfk-related-table, .sfk-order-past-table) th,
    .sfk-detail .sfk-record-tab-table th {
        background: var(--sfk-detail-table-head) !important;
        border-color: var(--sfk-detail-table-line) !important;
        border-bottom: 1px solid var(--sfk-detail-table-line) !important;
        color: var(--sfk-ink) !important;
        font-size: var(--sfk-fs-small);
        font-weight: var(--sfk-fw-semibold);
    }

    .sfk-detail .kt-subtable>table>tbody>tr>td,
    .sfk-detail :is(.sfk-related-table, .sfk-order-past-table) td,
    .sfk-detail .sfk-record-tab-table td {
        border-color: var(--sfk-detail-table-line) !important;
        font-size: var(--sfk-fs-small);
    }

    /* the cells of a サブテーブル: plain values in the table's grid, no list rows */
    .sfk-detail .kt-subtable .fi-in-entry {
        display: block;
        padding: 0;
        border: 0;
    }

    .sfk-detail .kt-subtable .fi-in-entry-content {
        min-height: 0;
        padding: 4px 6px;
        border: 0;
        background: none;
        color: var(--sfk-text);
        font-size: var(--sfk-fs-small);
        font-weight: var(--sfk-fw-regular);
        line-height: var(--sfk-lh-tight);
    }

    @media (max-width: 767px) {
        .sfk-detail {
            --sfk-detail-pad: 16px;
            --sfk-detail-label: 8em;
        }
    }
</style>
