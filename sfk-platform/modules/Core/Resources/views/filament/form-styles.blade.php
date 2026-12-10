{{--
    The entry forms of the apps (create / edit pages, HasAppChrome::isEntryForm(): page class `sfk-form`; user 2026-12-10:
    simple, clear, easy to fill — the legacy order of the fields kept, not a step-by-step entry like 18). The look
    of a sheet form (user 2026-12-10, after the KYC form they showed): in the cached theme (ThemeAssets), scoped to
    `.sfk-form`:
    - the form is one white sheet in the middle of a soft lavender ground, as wide as the legacy rows need
      (--sfk-form-width), its top a title band (core::filament.form-index: 受注入力 · 新規 / 編集); the cards of a form
      with several (04's) join into the one sheet;
    - each section heading is a lavender band inside the sheet (基本情報, 金額, …); a heading straight after another is its
      plain sub-heading;
    - the fields as on the record page (detail-styles, user 2026-12-10): 「label ： input」 rows in two columns, read row
      by row in the legacy app's order, each legacy row starting in the left column — the labels left-aligned in a column of their own, the colons of all rows on one
      straight line at its end, every input left-aligned right after them (one column on a narrow screen, the label
      over its input on a phone); tables and wide panels across the sheet;
    - 40px fields with a clear grey frame and a soft ring on focus;
    - 必須 in a red tag after the label of a required field, in place of *;
    - amounts and quantities with tabular figures;
    - キャンセル / 保存 in the footer bar, lined up with the sheet;
    - the index of the sections (core::filament.form-index, sfkFormIndex), which stays at the top while the form scrolls.
--}}
<style>
    .sfk-form {
        --sfk-form-width: 1564px; /* the 1,500 px canvas of the layouts + the sheet's padding */
        --sfk-form-ground: #f3f3fe;
        --sfk-form-band: #e5e7f2;
        --sfk-form-band-line: #d7d8e1;
        --sfk-form-field-line: #b8bdc9;
        --sfk-form-field-hover: #8f97a8;
        --sfk-form-ink: #2c3345;
        --sfk-form-radius: 4px;
        --sfk-form-shadow: 0 4px 4px rgba(87, 100, 126, .21);
        --sfk-form-pad: 32px;
        --sfk-form-label: 14em;
        --sfk-form-column-gap: 64px;
    }

    .sfk-form {
        --sfk-control: 40px;
    }

    /* ---- the ground and the sheet --------------------------------------------------------------------------------- */
    /* the ground starts right under the breadcrumb */
    .sfk-form .fi-page-header-main-ctn {
        row-gap: 0;
    }

    .sfk-form .fi-page-main {
        margin-top: 0;
    }

    .sfk-form .fi-page-content {
        row-gap: 0;
        background: var(--sfk-form-ground);
    }

    .sfk-form .sfk-form-head,
    .sfk-form .fi-sc-form>.fi-sc:first-child {
        width: 100%;
        max-width: var(--sfk-form-width);
        margin-inline: auto;
    }

    /* what the page shows after the form (none on most) keeps its distance */
    .sfk-form .fi-page-content>.fi-sc~* {
        margin-top: var(--sfk-space-6);
    }

    .sfk-form .sfk-form-head {
        display: flex;
        align-items: center;
        gap: var(--sfk-space-3);
        padding: 26px var(--sfk-form-pad);
        border-bottom: 1px solid var(--sfk-form-band-line);
        border-radius: var(--sfk-form-radius) var(--sfk-form-radius) 0 0;
        background: var(--sfk-form-band);
        box-shadow: var(--sfk-form-shadow);
    }

    .sfk-form-head-title {
        margin: 0;
        color: var(--sfk-form-ink);
        font-size: 1.375rem;
        font-weight: var(--sfk-fw-semibold);
        line-height: 1.3;
        letter-spacing: .02em;
    }

    .sfk-form-head-mode {
        display: inline-flex;
        align-items: center;
        height: 24px;
        padding: 0 10px;
        border-radius: 9999px;
        background: var(--sfk-surface);
        box-shadow: 0 0 0 1px var(--sfk-form-band-line);
        color: var(--sfk-form-ink);
        font-size: var(--sfk-fs-small);
        font-weight: var(--sfk-fw-medium);
    }

    /* the cards of the form: one sheet under the title band */
    .sfk-form .fi-page-content :is(.fi-sc, .kt-record-tabbed):has(> .fi-grid-col > .fi-sc-component > .kt-record, > .fi-grid-col > .kt-record) {
        row-gap: 0;
    }

    .sfk-form .fi-page-content .kt-record>.fi-section:not(.fi-section-not-contained) {
        border-radius: 0;
        background: var(--sfk-surface);
        box-shadow: var(--sfk-form-shadow) !important;
    }

    .sfk-form .fi-page-content .fi-grid-col:last-child>.fi-sc-component>.kt-record>.fi-section:not(.fi-section-not-contained) {
        border-radius: 0 0 var(--sfk-form-radius) var(--sfk-form-radius);
    }

    /* a card's sections: one grid of two columns (see "the rows" below) */
    .sfk-form .fi-page-content .kt-record>.fi-section:not(.fi-section-not-contained)>.fi-section-content-ctn>.fi-section-content {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        column-gap: var(--sfk-form-column-gap);
        row-gap: 16px;
        align-items: start;
        padding: 14px var(--sfk-form-pad) 22px;
    }

    .sfk-form .fi-page-content .fi-grid-col:first-child>.fi-sc-component>.kt-record>.fi-section:not(.fi-section-not-contained)>.fi-section-content-ctn>.fi-section-content {
        padding-top: 28px;
    }

    .sfk-form .fi-page-content .fi-grid-col:last-child>.fi-sc-component>.kt-record>.fi-section:not(.fi-section-not-contained)>.fi-section-content-ctn>.fi-section-content {
        padding-bottom: 36px;
    }

    /* a form with tabs (01's 基本情報 | 仕入先情報): the tabs are the top of the sheet under its title band */
    .sfk-form .kt-record-tabs {
        padding: 8px var(--sfk-form-pad) 0;
        background: var(--sfk-surface);
        box-shadow: var(--sfk-form-shadow);
    }

    .sfk-form .kt-record-tabbed .kt-record>.fi-section:not(.fi-section-not-contained)>.fi-section-content-ctn>.fi-section-content {
        padding-top: 24px;
    }

    .sfk-form .kt-record .fi-grid {
        column-gap: 20px;
        row-gap: 20px;
    }

    /* ---- the section bands ----------------------------------------------------------------------------------------- */
    .sfk-form .kt-record .fi-sc>.fi-grid-col :is(.kt-record-label, .sfk-order-label),
    .sfk-form .kt-record .sfk-order-bag-head {
        display: flex;
        align-items: center;
        gap: 10px;
        width: 100%;
        margin: 20px 0 4px;
        padding: 12px 16px;
        border: 0;
        border-bottom: 1px solid var(--sfk-form-band-line);
        border-radius: var(--sfk-form-radius) var(--sfk-form-radius) 0 0;
        background: var(--sfk-form-band);
        color: var(--sfk-form-ink);
        font-size: var(--sfk-fs-title);
        font-weight: var(--sfk-fw-semibold);
        line-height: 1.4;
        letter-spacing: .02em;
        scroll-margin-top: 72px;
    }

    .sfk-form .kt-record :is(.kt-record-label, .sfk-order-label)::before {
        display: none;
    }

    /* the first band of a card has the card's padding above it */
    .sfk-form .kt-record .fi-sc>.fi-grid-col:first-child :is(.kt-record-label, .sfk-order-label),
    .sfk-form .kt-record .fi-sc>.fi-grid-col:first-child>.sfk-order-bag-head {
        margin-top: 0;
        padding-top: 12px;
        border-top: 0;
    }

    /* 製 袋・製 本・他 加 工 with its fold button: the band is the pair's */
    .sfk-form .kt-record .sfk-order-bag-head .fi-sc>.fi-grid-col .sfk-order-label {
        width: auto;
        margin: 0;
        padding: 0;
        border: 0;
        border-radius: 0;
        background: none;
    }

    /* a heading straight after another (e.g. two notes): its plain sub-heading */
    .sfk-form .kt-record .fi-sc>.fi-grid-col:has(.kt-record-label)+.fi-grid-col .kt-record-label {
        margin: -8px 0 0;
        padding: 0;
        border: 0;
        border-radius: 0;
        background: none;
        font-size: var(--sfk-fs-label);
    }

    /* headings inside a section (刷版, 原価 of 04): semibold with a hairline to the right */
    .sfk-form .sfk-order-sublabel {
        display: flex;
        align-items: center;
        gap: 12px;
        margin-top: 6px;
        color: var(--sfk-form-ink);
        font-size: var(--sfk-fs-label);
        font-weight: var(--sfk-fw-semibold);
    }

    .sfk-form .sfk-order-sublabel::after {
        content: "";
        flex: 1;
        height: 1px;
        background: var(--sfk-form-band-line);
    }

    /* ---- the rows: 「label ： input」 ---------------------------------------------------------------------------------
       The wrappers of the legacy rows draw nothing, so every field is a cell of the card's two-column grid, read row by
       row in the layout's order (a CSS grid, not columns: a drop-down's panel must never be cut into two columns). A
       field, a table and a panel keep their own insides. */
    .sfk-form .kt-record .fi-section-content :is(.fi-sc, .fi-grid-col, .fi-sc-component, div:has(> .fi-sc)):not(:is(.fi-fo-field, .fi-in-entry, .kt-subtable, .sfk-order-bag-head, .sfk-order-past, .sfk-related, .sfk-related-table, .sfk-data-table-wrap) *, .sfk-order-bag-head) {
        display: contents;
    }

    .sfk-form .kt-record .fi-section-content .kt-spacer {
        display: none;
    }

    /* each legacy row starts in the left column: its first field there, the others after it in the legacy order (user
       2026-12-10: the order of the legacy app); a row's leading SPACER is left out */
    .sfk-form .kt-record .fi-section-content .fi-sc>.fi-grid-col:first-child>.fi-sc-component>:is(.fi-fo-field, .fi-in-entry):not(.kt-subtable *),
    .sfk-form .kt-record .fi-section-content .fi-sc>.fi-grid-col:first-child:has(> .fi-sc-component > .kt-spacer)+.fi-grid-col>.fi-sc-component>:is(.fi-fo-field, .fi-in-entry):not(.kt-subtable *) {
        grid-column-start: 1;
    }

    /* no cell is wider than its column (a wide table scrolls inside its frame) */
    .sfk-form .kt-record .fi-section-content :is(.fi-fo-field, .fi-in-entry, .sfk-order-past, .sfk-related, .sfk-related-table, .sfk-data-table-wrap):not(.kt-subtable *) {
        min-width: 0;
        max-width: 100%;
    }

    /* the bands, sub-headings, tables (サブテーブル) and panels across the sheet */
    .sfk-form .kt-record .fi-section-content :is(.kt-record-label, .sfk-order-label, .sfk-order-sublabel, .sfk-order-bag-head, .sfk-order-past, .sfk-related, .sfk-related-table, .sfk-data-table-wrap),
    .sfk-form .kt-record .fi-section-content :is(.fi-fo-field, .fi-in-entry):has(.kt-subtable) {
        grid-column: 1 / -1;
    }

    /* a field: its label in a column of its own, the colon at the column's end, the input right after it */
    .sfk-form .kt-record .fi-section-content :is(.fi-fo-field, .fi-in-entry):not(.kt-subtable *) {
        display: grid;
        grid-template-columns: var(--sfk-form-label) minmax(0, 1fr);
        column-gap: 12px;
        row-gap: 0;
        align-items: start;
    }

    .sfk-form .kt-record .fi-section-content :is(.fi-fo-field, .fi-in-entry):not(.kt-subtable *)>:is(.fi-fo-field-label-col, .fi-in-entry-label-col) {
        display: flex;
        align-self: start;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        height: auto;
        min-width: 0;
        min-height: var(--sfk-control);
    }

    .sfk-form .kt-record .fi-section-content :is(.fi-fo-field, .fi-in-entry):not(.kt-subtable *)>:is(.fi-fo-field-label-col, .fi-in-entry-label-col)::after {
        content: "：";
        flex: none;
        color: var(--sfk-muted);
        font-size: var(--sfk-fs-label);
        line-height: 1.5;
    }

    .sfk-form .kt-record .fi-section-content :is(.fi-fo-field, .fi-in-entry):not(.kt-subtable *)>:is(.fi-fo-field-content-col, .fi-in-entry-content-col) {
        display: flex;
        flex-direction: column;
        justify-content: center;
        gap: 6px;
        grid-column: 2;
        min-width: 0;
        min-height: var(--sfk-control);
    }

    /* the label (and its ? hint) at the start of its column; a long one wraps */
    .sfk-form .kt-record .fi-section-content :is(.fi-fo-field-label-ctn, .fi-in-entry-label-ctn):not(.kt-subtable *) {
        justify-content: flex-start;
        gap: 4px;
        min-width: 0;
    }

    /* (not the hidden labels of a table's cells) */
    .sfk-form .kt-record .fi-section-content :is(.fi-fo-field-label, .fi-fo-field-label-content, .fi-in-entry-label):not(.kt-subtable *) {
        overflow: visible;
        white-space: normal;
        text-overflow: clip;
        line-height: 1.5;
    }

    /* choices (radio buttons, check boxes): their first line as high as an input, beside the label */
    /* (an option has 4px of its own around it: 3 + 34 + 3 = the 40px of an input) */
    .sfk-form .kt-record .fi-section-content .fi-fo-radio:not(.kt-subtable *) {
        align-items: center;
        row-gap: 4px;
        padding-block: 3px;
    }

    .sfk-form .kt-record .fi-section-content .fi-fo-checkbox-list:not(.kt-subtable *) {
        padding-block: 3px;
    }

    /* a table: its name over it, the table as wide as its columns */
    .sfk-form .kt-record .fi-section-content :is(.fi-fo-field, .fi-in-entry):has(.kt-subtable) {
        display: flex;
        flex-direction: column;
        align-items: stretch;
        gap: 8px;
        margin-block: 12px 4px;
    }

    /* a related list (同注番の仕入履歴 …): its name over it at the left edge, room above it as above a table */
    .sfk-form .kt-record .fi-section-content .sfk-related {
        margin-block: 12px 4px;
    }

    .sfk-form .kt-record .fi-section-content .sfk-related-title {
        margin: 0 0 8px;
        color: var(--kt-label);
        font-size: var(--sfk-fs-label);
        font-weight: var(--sfk-fw-semibold);
        text-align: start;
    }

    .sfk-form .kt-record .fi-section-content :is(.fi-fo-field, .fi-in-entry):has(.kt-subtable)>:is(.fi-fo-field-label-col, .fi-in-entry-label-col) {
        min-height: 0;
    }

    .sfk-form .kt-record .fi-section-content :is(.fi-fo-field, .fi-in-entry):has(.kt-subtable)>:is(.fi-fo-field-label-col, .fi-in-entry-label-col)::after {
        content: none;
    }

    .sfk-form .kt-record .fi-section-content :is(.fi-fo-field, .fi-in-entry):has(.kt-subtable)>:is(.fi-fo-field-content-col, .fi-in-entry-content-col) {
        min-height: 0;
    }

    /* ---- labels and 必須 ------------------------------------------------------------------------------------------ */
    .sfk-form .fi-fo-field-label-content,
    .sfk-form .kt-record .fi-in-entry-label {
        color: var(--kt-label);
        font-size: var(--sfk-fs-label);
        font-weight: var(--sfk-fw-medium);
    }

    .sfk-form .fi-fo-field-label-required-mark {
        position: static;
        display: inline-flex;
        align-items: center;
        height: 18px;
        margin-inline-start: 6px;
        padding: 0 5px;
        border-radius: 3px;
        background: var(--sfk-danger-soft);
        color: var(--sfk-danger);
        font-size: 0;
        line-height: 1;
        vertical-align: 1px;
    }

    .sfk-form .fi-fo-field-label-required-mark::after {
        content: "必須";
        font-size: var(--sfk-fs-badge);
        font-weight: var(--sfk-fw-semibold);
    }

    /* ---- the fields: a clear grey frame, darker on hover, the brand ring on focus ------------------------------------ */
    .sfk-form .fi-input-wrp {
        border-radius: var(--sfk-form-radius) !important;
        box-shadow: 0 0 0 1px var(--sfk-form-field-line) !important;
    }

    .sfk-form .fi-input-wrp:not(.fi-disabled):not(.fi-invalid):hover {
        box-shadow: 0 0 0 1px var(--sfk-form-field-hover) !important;
    }

    .sfk-form .fi-input-wrp:not(.fi-disabled):focus-within,
    .sfk-form .fi-input-wrp:not(.fi-disabled):focus-within:hover {
        box-shadow: 0 0 0 1px var(--sfk-primary), var(--sfk-focus) !important;
    }

    .sfk-form .fi-input-wrp.fi-invalid {
        box-shadow: 0 0 0 1px var(--sfk-danger), 0 0 0 3px var(--sfk-danger-soft) !important;
    }

    .sfk-form .fi-input-wrp.fi-disabled {
        box-shadow: 0 0 0 1px var(--sfk-form-band-line) !important;
    }

    .sfk-form .fi-input {
        color: var(--sfk-form-ink);
    }

    .sfk-form .fi-in-entry-content {
        border-radius: var(--sfk-form-radius) !important;
    }

    /* amounts and quantities with figures of one width; left-aligned like the read-only values beside them */
    .sfk-form .fi-input:is([type="number"], [inputmode="decimal"]),
    .sfk-form .kt-record .fi-in-entry-content {
        font-variant-numeric: tabular-nums;
    }

    /* ---- the footer: キャンセル and 保存 lined up with the sheet ------------------------------------------------------ */
    .sfk-form .fi-sc-form>.fi-sc:has(> .fi-grid-col > .fi-sc-component > .fi-sc-actions > .fi-ac) {
        margin-top: var(--sfk-space-6);
        padding-inline: max(var(--sfk-gutter), calc(var(--sfk-gutter) + (100% - var(--sfk-form-width)) / 2));
    }

    .sfk-form .fi-sc-actions>.fi-ac .fi-btn {
        min-height: 44px;
        border-radius: var(--sfk-form-radius);
    }

    .sfk-form .fi-sc-actions>.fi-ac .fi-btn.fi-color-primary {
        min-width: 160px;
    }

    /* ---- the index of the sections (core::filament.form-index) ------------------------------------------------------ */
    .sfk-form .sfk-form-index {
        position: sticky;
        top: 0;
        z-index: 20;
        display: flex;
        gap: var(--sfk-space-2);
        margin: calc(var(--sfk-gutter) * -1) calc(var(--sfk-gutter) * -1) var(--sfk-space-5);
        padding: 10px max(var(--sfk-gutter), calc(var(--sfk-gutter) + (100% - var(--sfk-form-width)) / 2));
        overflow-x: auto;
        border-bottom: 1px solid var(--sfk-form-band-line);
        background: color-mix(in srgb, var(--sfk-form-ground) 92%, transparent);
        backdrop-filter: blur(6px);
        scrollbar-width: none;
    }

    .sfk-form .sfk-form-index[x-cloak] {
        display: none;
    }

    .sfk-form-index-item {
        flex: none;
        height: 30px;
        padding: 0 var(--sfk-space-3);
        border-radius: 9999px;
        background: var(--sfk-surface);
        box-shadow: 0 0 0 1px var(--sfk-form-band-line);
        color: var(--sfk-text);
        font-size: var(--sfk-fs-small);
        font-weight: var(--sfk-fw-medium);
        white-space: nowrap;
    }

    .sfk-form-index-item:hover {
        box-shadow: 0 0 0 1px var(--sfk-form-field-line);
        color: var(--sfk-ink);
    }

    .sfk-form-index-item.is-active {
        background: var(--sfk-primary);
        box-shadow: none;
        color: #fff;
    }

    .sfk-form-index-item:focus-visible {
        outline: 2px solid var(--sfk-primary);
        outline-offset: 2px;
    }

    /* a narrow screen: one column; a phone: the label over its input */
    @media (max-width: 1199px) {
        .sfk-form .fi-page-content .kt-record>.fi-section:not(.fi-section-not-contained)>.fi-section-content-ctn>.fi-section-content {
            grid-template-columns: minmax(0, 1fr);
        }
    }

    @media (max-width: 767px) {
        .sfk-form {
            --sfk-form-pad: 16px;
        }

        .sfk-form .kt-record .fi-section-content :is(.fi-fo-field, .fi-in-entry):not(.kt-subtable *) {
            grid-template-columns: minmax(0, 1fr);
            row-gap: 6px;
        }

        .sfk-form .kt-record .fi-section-content :is(.fi-fo-field, .fi-in-entry):not(.kt-subtable *)>:is(.fi-fo-field-label-col, .fi-in-entry-label-col) {
            min-height: 0;
        }

        .sfk-form .kt-record .fi-section-content :is(.fi-fo-field, .fi-in-entry):not(.kt-subtable *)>:is(.fi-fo-field-label-col, .fi-in-entry-label-col)::after {
            content: none;
        }

        .sfk-form .kt-record .fi-section-content :is(.fi-fo-field, .fi-in-entry):not(.kt-subtable *)>:is(.fi-fo-field-content-col, .fi-in-entry-content-col) {
            grid-column: 1;
            min-height: 0;
        }

        .sfk-form .sfk-form-head {
            padding-block: 18px;
        }

        .sfk-form-head-title {
            font-size: var(--sfk-fs-title);
        }
    }
</style>

<script>
    /*
     * sfkFormIndex (core::filament.form-index): the chips of the form's section headings; a chip scrolls to its section,
     * the one in view is marked. The headings are read again after each redraw of the form (fields shown or hidden).
     */
    document.addEventListener('livewire:init', () => {
        Livewire.hook('commit', ({ succeed }) => succeed(() => setTimeout(() => window.dispatchEvent(new CustomEvent('sfk-form-redrawn')))))
    })

    document.addEventListener('alpine:init', () => {
        Alpine.data('sfkFormIndex', () => ({
            items: [],
            active: 0,
            ticking: false,
            // the form is clearly taller than the window: only then is an index of use
            long: false,

            init() {
                this.onScroll = () => {
                    if (this.ticking) return
                    this.ticking = true
                    requestAnimationFrame(() => { this.ticking = false; this.mark() })
                }
                this.onRedraw = () => this.read()
                window.addEventListener('scroll', this.onScroll, { passive: true })
                window.addEventListener('sfk-form-redrawn', this.onRedraw)
                this.$nextTick(() => this.read())
            },

            destroy() {
                window.removeEventListener('scroll', this.onScroll)
                window.removeEventListener('sfk-form-redrawn', this.onRedraw)
            },

            headings() {
                const content = this.$root.closest('.fi-page-content')
                if (! content || content.querySelector('.kt-record-tabs')) return []

                return [...content.querySelectorAll('.kt-record-label, .sfk-order-label')]
                    .filter((heading) => heading.offsetParent !== null && heading.textContent.trim() !== '')
            },

            read() {
                if (! this.$root.isConnected) return
                const headings = this.headings()
                this.items = headings.map((heading) => ({ label: heading.textContent.trim().replace(/\s+/g, ' ') }))
                this.nodes = headings
                this.long = document.documentElement.scrollHeight > window.innerHeight * 1.6
                this.mark()
            },

            go(i) {
                // the heading itself: the wrappers of the rows draw no box (display: contents), its band has the margin
                this.nodes?.[i]?.scrollIntoView({ behavior: 'smooth', block: 'start' })
                this.active = i
            },

            mark() {
                const nodes = this.nodes ?? []
                // the section whose heading has passed the upper third of the window
                const line = Math.max(this.$root.getBoundingClientRect().bottom + 24, window.innerHeight * .3)
                let active = 0
                nodes.forEach((node, i) => { if (node.getBoundingClientRect().top <= line) active = i })
                // at the end of the page the last section, also when its heading cannot reach the line
                const end = window.scrollY + window.innerHeight >= document.documentElement.scrollHeight - 4
                this.active = end && window.scrollY > 0 ? Math.max(nodes.length - 1, 0) : active
            },
        }))
    })
</script>
