{{--
    The look of 共通管理 (user 2026-12-10: like 白石封筒): the home (SettingsDashboard: PlatformStatsWidget,
    SettingsMenuWidget) and the spacing of its screens of their own (Concerns\HasCommonChrome, kind `page`). Part of the
    cached theme stylesheet (ThemeAssets::extend, SettingsServiceProvider), never of the widgets. The card frame
    (sfk-dash-*) is core::filament.portal-styles, the frame of lists and records the app screens' (core::filament.design).
--}}
<style>
    /* a screen of its own (アプリ設定, 会社カレンダー, ユーザーの登録 / 編集): the app screens' gutter under the breadcrumb */
    .sfk-common-page.sfk-app-page-page .fi-page-content {
        padding: 0 var(--sfk-gutter) var(--sfk-gutter);
    }

    /* a list with header widgets (ユーザー管理's figures): the widgets keep their own height and the table takes the rest
       of the screen — the app list frame stretches every part of the page content, which left a gap of half a screen */
    .sfk-common-page.sfk-app-page-list .fi-page-content>.fi-sc:has(.fi-wi-widget) {
        flex: none;
    }

    .sfk-common-page.sfk-app-page-list .fi-page-content {
        row-gap: var(--sfk-space-4);
    }

    /* 共通管理's lists are plain lists without the app lists' own footer (core::filament.app-pager): keep the table's
       pages (件数, page numbers), which the app frame hides, so every user can be reached */
    .sfk-common-page.sfk-app-page-list .fi-ta-ctn .fi-pagination {
        display: grid;
    }

    /* …and 「…件中…」 starts right of the floating sidebar button while it is shown (sidebar closed; the button carries
       lg:fi-hidden while the sidebar is open on computers, always shown on smaller screens) */
    .fi-layout-sidebar-toggle-btn-ctn:not(.lg\:fi-hidden)~.fi-layout .sfk-common-page.sfk-app-page-list .fi-pagination {
        padding-left: 72px;
    }

    @media (max-width: 1023px) {
        .sfk-common-page.sfk-app-page-list .fi-pagination {
            padding-left: 72px;
        }
    }

    .sfk-common-stats {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: var(--sfk-space-5);
        width: 100%;
        margin: 0;
    }

    .sfk-common-stat {
        gap: var(--sfk-space-3);
    }

    .sfk-common-stat-label {
        display: flex;
        align-items: center;
        gap: var(--sfk-space-2);
        color: var(--sfk-text);
        font-size: var(--sfk-fs-label);
        font-weight: var(--sfk-fw-semibold);
    }

    .sfk-common-stat-icon {
        display: grid;
        place-items: center;
        width: 32px;
        height: 32px;
        flex: none;
        border-radius: var(--sfk-radius);
        background: var(--sfk-head);
        color: var(--sfk-primary);
    }

    .sfk-common-stat-icon svg {
        width: 18px;
        height: 18px;
    }

    .sfk-common-stat.is-success .sfk-common-stat-icon {
        background: var(--sfk-success-soft);
        color: var(--sfk-success);
    }

    .sfk-common-stat.is-warning .sfk-common-stat-icon {
        background: var(--sfk-warning-soft);
        color: var(--sfk-warning);
    }

    .sfk-common-stat-value {
        margin: 0;
        color: var(--sfk-ink);
        font-size: 22px;
        font-weight: var(--sfk-fw-bold);
        font-variant-numeric: tabular-nums;
    }

    .sfk-common-stat-unit {
        margin-left: var(--sfk-space-1);
        color: var(--sfk-muted);
        font-size: var(--sfk-fs-small);
        font-weight: var(--sfk-fw-regular);
    }

    .sfk-common-menu {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(260px, 1fr));
        gap: var(--sfk-space-3);
    }

    .sfk-common-tile {
        display: flex;
        align-items: center;
        gap: var(--sfk-space-3);
        padding: var(--sfk-space-3) var(--sfk-space-4);
        border-radius: var(--sfk-radius-lg);
        box-shadow: 0 0 0 1px var(--sfk-line);
        color: var(--sfk-ink);
    }

    .sfk-common-tile:hover {
        background: var(--sfk-hover);
        box-shadow: 0 0 0 1px var(--sfk-primary);
    }

    .sfk-common-tile:focus-visible {
        outline: 2px solid var(--sfk-primary);
        outline-offset: 2px;
    }

    .sfk-common-tile-icon {
        display: grid;
        place-items: center;
        width: 40px;
        height: 40px;
        flex: none;
        border-radius: var(--sfk-radius);
        background: var(--sfk-primary);
        color: #fff;
    }

    .sfk-common-tile-icon svg {
        width: 22px;
        height: 22px;
    }

    .sfk-common-tile-text {
        display: flex;
        flex: 1;
        flex-direction: column;
        min-width: 0;
    }

    .sfk-common-tile-title {
        font-size: var(--sfk-fs-body);
        font-weight: var(--sfk-fw-bold);
    }

    .sfk-common-tile-metric {
        color: var(--sfk-muted);
        font-size: var(--sfk-fs-small);
    }

    .sfk-common-tile-chevron {
        width: 16px;
        height: 16px;
        flex: none;
        color: var(--sfk-subtle);
    }

    @media (max-width: 1023px) {
        .sfk-common-stats {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
    }

    @media (max-width: 767px) {
        .sfk-common-stats {
            grid-template-columns: minmax(0, 1fr);
            gap: var(--sfk-space-3);
        }
    }
</style>
