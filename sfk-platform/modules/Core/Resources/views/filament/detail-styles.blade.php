{{--
    The record pages of the apps (HasAppChrome::isDetailPage(): page class `sfk-detail`; user 2026-12-10: 「詳細」 more
    readable), in the cached theme (ThemeAssets), after core::filament.form-styles, whose sheet they share: the lavender
    ground, the record in one white sheet with lavender section bands, its top the record's title
    (core::filament.record-head). For reading:
    - a value is plain text on a hairline, larger and stronger than its label — no grey box that looks like a locked input;
    - an empty value is a quiet —;
    - tables (サブテーブル) keep their own frame.
--}}
<style>
    /* ---- the sheet: as wide as the entry form's, with the コメント | 変更履歴 panel beside it --------------------------- */
    .sfk-detail .fi-page-content>.fi-sc {
        width: 100%;
        max-width: calc(var(--sfk-form-width) + 72px);
        margin-inline: auto;
    }

    /* the title band joins the sheet under it */
    .sfk-detail .fi-sc:has(> .fi-grid-col > .sfk-record-head, > .fi-grid-col > .fi-sc-component > .sfk-record-head) {
        row-gap: 0;
    }

    .sfk-record-head {
        padding: 22px var(--sfk-form-pad);
        border-bottom: 1px solid var(--sfk-form-band-line);
        border-radius: var(--sfk-form-radius) var(--sfk-form-radius) 0 0;
        background: var(--sfk-form-band);
        box-shadow: var(--sfk-form-shadow);
    }

    .sfk-record-head-title {
        margin: 0;
        color: var(--sfk-form-ink);
        font-size: 1.375rem;
        font-weight: var(--sfk-fw-semibold);
        line-height: 1.3;
        letter-spacing: .02em;
        font-variant-numeric: tabular-nums;
        overflow-wrap: anywhere;
    }

    /* a record with tabs (01's 基本情報 | 仕入先情報 | 見積履歴 …): the tabs are the top of the sheet */
    .sfk-detail .kt-record-tabs {
        border-radius: var(--sfk-form-radius) var(--sfk-form-radius) 0 0;
    }

    /* ---- labels and values -------------------------------------------------------------------------------------- */
    .sfk-detail .kt-record .fi-in-entry {
        row-gap: 2px;
    }

    .sfk-detail .kt-record .fi-in-entry-label {
        color: var(--kt-label);
        font-size: var(--sfk-fs-label);
        font-weight: var(--sfk-fw-regular);
    }

    .sfk-detail .kt-record .fi-in-entry-content {
        min-height: 0;
        padding: 5px 0 9px;
        border: 0;
        border-bottom: 1px solid var(--sfk-line);
        border-radius: 0;
        background: none;
        color: var(--sfk-ink);
        font-size: var(--sfk-fs-heading);
        font-weight: var(--sfk-fw-medium);
        line-height: 1.5;
        font-variant-numeric: tabular-nums;
    }

    .sfk-detail .kt-record .fi-in-entry-content :is(.fi-in-text-item, .fi-in-text) {
        font-size: inherit;
        font-weight: inherit;
        line-height: inherit;
    }

    .sfk-detail .kt-record .fi-in-placeholder {
        color: var(--sfk-subtle);
        font-weight: var(--sfk-fw-regular);
    }

    /* a table (サブテーブル) keeps its own frame: no line under it */
    .sfk-detail .kt-record .fi-in-entry-content:has(> .kt-subtable) {
        padding: 4px 0 0;
        border-bottom: 0;
        font-size: var(--sfk-fs-body);
        font-weight: var(--sfk-fw-regular);
    }

    /* the cells of a table: plain values in the table's grid */
    .sfk-detail .kt-record .kt-subtable .fi-in-entry-content {
        padding: 4px 6px;
        border-bottom: 0;
        font-size: var(--sfk-fs-body);
        font-weight: var(--sfk-fw-regular);
        line-height: var(--sfk-lh-tight);
    }
</style>
