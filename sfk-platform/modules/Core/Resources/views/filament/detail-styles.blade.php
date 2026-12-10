{{--
    The record pages of the apps (HasAppChrome::isDetailPage(): page class `sfk-detail`; not the quick-entry apps, not
    the print view), in the cached theme (ThemeAssets). After the user's receipt-like sample (image.png, 2026-12-10 —
    「詳細」 readable in a second):
    - the record is one white card on the page's grey ground, its title on top (core::filament.record-head);
    - each group heading with its fields is one block (Records\DetailGroups): a bold title (18px) across, its fields
      under it in two columns (read row by row, as on the entry form) as 「label ： value」 rows (user 2026-12-10: no lines, a colon, two columns) — the labels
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

    /* ---- the blocks: the title across, the fields under it in two columns read row by row in the layout's order —
       each field at the same place as on the entry form (form-styles); one column on a narrow screen ---------------- */
    .sfk-detail .sfk-detail-group {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        column-gap: var(--sfk-detail-column-gap);
        align-items: start;
        padding: 40px 0 36px;
        border-top: 1px solid var(--sfk-line);
    }

    /* inside a block the legacy rows give way: every field is a cell of the block's grid (the wrappers of the schema
       draw nothing; a field, a table and a panel keep their own insides) */
    .sfk-detail .sfk-detail-group :is(.fi-sc, .fi-grid-col, .fi-sc-component, div:has(> .fi-sc)):not(:is(.fi-in-entry, .kt-subtable, .sfk-order-bag-head, .sfk-order-past, .sfk-related, .sfk-related-table, .sfk-data-table-wrap) *, .sfk-order-bag-head) {
        display: contents;
    }

    .sfk-detail .sfk-detail-group .kt-spacer {
        display: none;
    }

    /* each legacy row starts in the left column, as on the entry form */
    .sfk-detail .sfk-detail-group .fi-sc>.fi-grid-col:first-child>.fi-sc-component>.fi-in-entry:not(.kt-subtable *),
    .sfk-detail .sfk-detail-group .fi-sc>.fi-grid-col:first-child:has(> .fi-sc-component > .kt-spacer)+.fi-grid-col>.fi-sc-component>.fi-in-entry:not(.kt-subtable *) {
        grid-column-start: 1;
    }

    /* no cell is wider than its column (a wide table scrolls inside its frame) */
    .sfk-detail .sfk-detail-group :is(.fi-in-entry, .sfk-order-past, .sfk-related, .sfk-related-table, .sfk-data-table-wrap):not(.kt-subtable *) {
        min-width: 0;
        max-width: 100%;
    }

    /* the title, a sub-title, a table (サブテーブル, a related list — empty ones too) and a wide panel (過去の受注履歴検索 …)
       across the block: a table always on a row of its own, its name over it at the left edge (user 2026-12-10) */
    .sfk-detail .sfk-detail-group :is(.kt-record-label, .sfk-order-label, .sfk-order-sublabel, .sfk-order-bag-head, .sfk-order-past, .sfk-related, .sfk-related-table, .sfk-data-table-wrap),
    .sfk-detail .sfk-detail-group .fi-in-entry:has(> .fi-in-entry-content-col .kt-subtable) {
        grid-column: 1 / -1;
    }

    /* room above every table and panel, so it reads apart from the rows before it */
    .sfk-detail .sfk-detail-group :is(.sfk-order-past, .sfk-related, .sfk-data-table-wrap),
    .sfk-detail .sfk-detail-group .fi-in-entry:has(> .fi-in-entry-content-col .kt-subtable) {
        margin: 18px 0 8px;
    }

    .sfk-detail .sfk-detail-group .sfk-related .sfk-related-table {
        margin: 0;
    }

    .sfk-detail .sfk-detail-group .sfk-related-title {
        margin: 0 0 6px;
        padding: 0;
        color: var(--kt-label);
        font-size: var(--sfk-fs-label);
        font-weight: var(--sfk-fw-semibold);
        text-align: start;
    }

    /* a card with a title of its own (各種原価, 開発者用フィールド of 04): its title drawn like a block's, at the left
       edge (Filament's header is padded) */
    .sfk-detail .kt-record:not(.kt-record-titled)>.fi-section>.fi-section-header {
        justify-content: flex-start;
        margin: 0;
        padding: 40px 0 0;
        border-top: 1px solid var(--sfk-line);
        background: none;
    }

    .sfk-detail .kt-record:not(.kt-record-titled)>.fi-section>.fi-section-header .fi-section-header-heading {
        color: var(--sfk-ink);
        font-size: var(--sfk-fs-title);
        font-weight: var(--sfk-fw-bold);
        line-height: 1.4;
        text-align: start;
    }

    .sfk-detail .kt-record:not(.kt-record-titled)>.fi-section>.fi-section-header~.fi-section-content-ctn {
        border-top: 0;
    }

    .sfk-detail .kt-record:not(.kt-record-titled)>.fi-section>.fi-section-header~.fi-section-content-ctn .sfk-detail-group:first-child {
        padding-top: 12px;
        border-top: 0;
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
        margin: 22px 0 6px;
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

    .sfk-detail .sfk-detail-group :is(.fi-in-entry-label-ctn, .fi-in-entry-label):not(.kt-subtable *) {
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
        padding: 0;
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

    @media (max-width: 1023px) {
        .sfk-detail .sfk-detail-group {
            grid-template-columns: minmax(0, 1fr);
        }
    }

    @media (max-width: 767px) {
        .sfk-detail {
            --sfk-detail-pad: 16px;
            --sfk-detail-label: 8em;
        }
    }
</style>
