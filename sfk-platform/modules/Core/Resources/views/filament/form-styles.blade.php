{{--
    The entry forms of the apps (create / edit pages, HasAppChrome::isEntryForm(): page class `sfk-form`; user 2026-12-10:
    simple, clear, easy to fill — the legacy placement of the fields kept, not a step-by-step entry like 18). The look
    of a sheet form (user 2026-12-10, after the KYC form they showed): in the cached theme (ThemeAssets), scoped to
    `.sfk-form` (the sheet, its bands and tokens shared with the record pages, `.sfk-detail`, core::filament.detail-styles):
    - the form is one white sheet in the middle of a soft lavender ground, as wide as the legacy rows need
      (--sfk-form-width), its top a title band (core::filament.form-index: 受注入力 · 新規 / 編集); the cards of a form
      with several (04's) join into the one sheet;
    - each section heading is a lavender band inside the sheet (基本情報, 金額, …); a heading straight after another is its
      plain sub-heading;
    - labels above the fields, 40px fields with a clear grey frame and a soft ring on focus;
    - 必須 in a red tag after the label of a required field, in place of *;
    - amounts and quantities with tabular figures;
    - キャンセル / 保存 in the footer bar, lined up with the sheet;
    - the index of the sections (core::filament.form-index, sfkFormIndex), which stays at the top while the form scrolls.
--}}
<style>
    :is(.sfk-form, .sfk-detail) {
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
    }

    .sfk-form {
        --sfk-control: 40px;
    }

    /* ---- the ground and the sheet --------------------------------------------------------------------------------- */
    /* the ground starts right under the breadcrumb */
    :is(.sfk-form, .sfk-detail) .fi-page-header-main-ctn {
        row-gap: 0;
    }

    :is(.sfk-form, .sfk-detail) .fi-page-main {
        margin-top: 0;
    }

    :is(.sfk-form, .sfk-detail) .fi-page-content {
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
    :is(.sfk-form, .sfk-detail) .fi-page-content :is(.fi-sc, .kt-record-tabbed):has(> .fi-grid-col > .fi-sc-component > .kt-record, > .fi-grid-col > .kt-record) {
        row-gap: 0;
    }

    :is(.sfk-form, .sfk-detail) .fi-page-content .kt-record>.fi-section:not(.fi-section-not-contained) {
        border-radius: 0;
        background: var(--sfk-surface);
        box-shadow: var(--sfk-form-shadow) !important;
    }

    :is(.sfk-form, .sfk-detail) .fi-page-content .fi-grid-col:last-child>.fi-sc-component>.kt-record>.fi-section:not(.fi-section-not-contained) {
        border-radius: 0 0 var(--sfk-form-radius) var(--sfk-form-radius);
    }

    :is(.sfk-form, .sfk-detail) .fi-page-content .kt-record>.fi-section:not(.fi-section-not-contained)>.fi-section-content-ctn>.fi-section-content {
        row-gap: 22px;
        padding: 14px var(--sfk-form-pad) 22px;
    }

    :is(.sfk-form, .sfk-detail) .fi-page-content .fi-grid-col:first-child>.fi-sc-component>.kt-record>.fi-section:not(.fi-section-not-contained)>.fi-section-content-ctn>.fi-section-content {
        padding-top: 28px;
    }

    :is(.sfk-form, .sfk-detail) .fi-page-content .fi-grid-col:last-child>.fi-sc-component>.kt-record>.fi-section:not(.fi-section-not-contained)>.fi-section-content-ctn>.fi-section-content {
        padding-bottom: 36px;
    }

    /* a form with tabs (01's 基本情報 | 仕入先情報): the tabs are the top of the sheet under its title band */
    :is(.sfk-form, .sfk-detail) .kt-record-tabs {
        padding: 8px var(--sfk-form-pad) 0;
        background: var(--sfk-surface);
        box-shadow: var(--sfk-form-shadow);
    }

    :is(.sfk-form, .sfk-detail) .kt-record-tabbed .kt-record>.fi-section:not(.fi-section-not-contained)>.fi-section-content-ctn>.fi-section-content {
        padding-top: 24px;
    }

    :is(.sfk-form, .sfk-detail) .kt-record .fi-grid {
        column-gap: 20px;
        row-gap: 20px;
    }

    /* ---- the section bands ----------------------------------------------------------------------------------------- */
    :is(.sfk-form, .sfk-detail) .kt-record .fi-sc>.fi-grid-col :is(.kt-record-label, .sfk-order-label),
    :is(.sfk-form, .sfk-detail) .kt-record .sfk-order-bag-head {
        display: flex;
        align-items: center;
        gap: 10px;
        width: 100%;
        margin: 14px 0 0;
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

    :is(.sfk-form, .sfk-detail) .kt-record :is(.kt-record-label, .sfk-order-label)::before {
        display: none;
    }

    /* the first band of a card has the card's padding above it */
    :is(.sfk-form, .sfk-detail) .kt-record .fi-sc>.fi-grid-col:first-child :is(.kt-record-label, .sfk-order-label),
    :is(.sfk-form, .sfk-detail) .kt-record .fi-sc>.fi-grid-col:first-child>.sfk-order-bag-head {
        margin-top: 0;
        padding-top: 12px;
        border-top: 0;
    }

    /* 製 袋・製 本・他 加 工 with its fold button: the band is the pair's */
    :is(.sfk-form, .sfk-detail) .kt-record .sfk-order-bag-head .sfk-order-label {
        width: auto;
        margin: 0;
        padding: 0;
        border: 0;
        border-radius: 0;
        background: none;
    }

    /* a heading straight after another (e.g. two notes): its plain sub-heading */
    :is(.sfk-form, .sfk-detail) .kt-record .fi-sc>.fi-grid-col:has(.kt-record-label)+.fi-grid-col .kt-record-label {
        margin: -8px 0 0;
        padding: 0;
        border: 0;
        border-radius: 0;
        background: none;
        font-size: var(--sfk-fs-label);
    }

    /* headings inside a section (刷版, 原価 of 04): semibold with a hairline to the right */
    :is(.sfk-form, .sfk-detail) .sfk-order-sublabel {
        display: flex;
        align-items: center;
        gap: 12px;
        margin-top: 6px;
        color: var(--sfk-form-ink);
        font-size: var(--sfk-fs-label);
        font-weight: var(--sfk-fw-semibold);
    }

    :is(.sfk-form, .sfk-detail) .sfk-order-sublabel::after {
        content: "";
        flex: 1;
        height: 1px;
        background: var(--sfk-form-band-line);
    }

    /* ---- labels and 必須 ------------------------------------------------------------------------------------------ */
    .sfk-form .kt-record .fi-fo-field {
        row-gap: 8px;
    }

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

    @media (max-width: 767px) {
        :is(.sfk-form, .sfk-detail) {
            --sfk-form-pad: 16px;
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
                const target = this.nodes?.[i]?.closest('.fi-grid-col') ?? this.nodes?.[i]
                target?.scrollIntoView({ behavior: 'smooth', block: 'start' })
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
