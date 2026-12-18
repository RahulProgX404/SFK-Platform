{{-- The shell of the account pages (core::components.layouts.account): served in Core AccountAssets' cached stylesheet.
     Keep colours in sync with core::filament.design. --}}
<style>
    :root {
        --sfk-radius: 6px;
        --sfk-radius-lg: 10px;
        --sfk-ink: #111827;
        --sfk-line: #e5e7eb;
        --sfk-shadow: 0 1px 2px rgba(16, 24, 40, .05);
        --kt-blue: #05467E;
        --kt-blue-dark: #033456;
        --kt-blue-soft: #e6eef5;
        --kt-normal: #ffffff;
        --kt-normal-hover: #f3f4f6;
        --kt-disabled: #eef0f3;
        --kt-page: #f6f7f9;
        --kt-surface: #ffffff;
        --kt-header: #f9fafb;
        --kt-border: #e5e7eb;
        --kt-text: #1f2937;
        --kt-muted: #6b7280;
        --kt-red: #e74c3c;
        --kt-green: #91c36c;
        --kt-yellow-soft: #fef9e7;
        --kt-yellow-text: #8a6d0b;
    }
    * { box-sizing: border-box; }
    body {
        display: flex;
        flex-direction: column;
        margin: 0;
        min-height: 100vh;
        background: linear-gradient(180deg, #f7fbff 0%, #eef4fa 100%);
        color: var(--kt-text);
        font-family: "Noto Sans JP", "Hiragino Sans", "Hiragino Kaku Gothic ProN", "Yu Gothic UI", Meiryo, system-ui, sans-serif;
        letter-spacing: .01em;
        -webkit-font-smoothing: antialiased;
        font-size: 14px;
        line-height: 1.6;
    }
    a { color: var(--kt-blue); text-decoration: none; }
    a:hover { text-decoration: underline; }

    /* Global header (white bar with hairline, like the legacy system) */
    .kt-header {
        display: flex; align-items: center; justify-content: space-between; gap: 16px;
        height: 52px; padding: 0 24px; background: var(--kt-surface);
        box-shadow: 0 1px 0 var(--kt-border), 0 4px 14px rgba(16, 24, 40, .04);
    }
    .kt-brand { display: flex; align-items: center; gap: 12px; color: var(--sfk-ink); font-weight: 700; font-size: 17px; }
    .kt-brand:hover { text-decoration: none; }
    .kt-brand-mark {
        display: grid; place-items: center; width: 32px; height: 32px; border-radius: 8px;
        background: linear-gradient(135deg, #2b6aa0, var(--kt-blue-dark)); color: #fff; font-size: 11px; letter-spacing: .02em;
    }
    .kt-header-user { display: flex; align-items: center; gap: 14px; font-size: 13px; color: var(--kt-text); }
    .kt-header-user svg { width: 18px; height: 18px; }
    .kt-user-name { display: inline-flex; align-items: center; gap: 8px; font-weight: 600; }
    .kt-user-name svg { color: #64748b; }
    .kt-header-sep { width: 1px; height: 16px; background: var(--kt-border); }
    .kt-header-user form { margin: 0; }
    .kt-link-button { display: inline-flex; align-items: center; gap: 6px; border: 0; background: none; padding: 0; font: inherit; font-weight: 600; color: var(--kt-blue); cursor: pointer; }
    .kt-link-button:hover { text-decoration: underline; }

    main { flex: 1; width: 100%; max-width: 1080px; margin: 0 auto; padding: 24px 20px 40px; }
    .kt-footer { padding: 12px 20px; border-top: 1px solid #dde7f1; background: linear-gradient(180deg, rgba(255, 255, 255, 0), #e3eef9); text-align: center; font-size: 12px; color: var(--kt-muted); }
    h1 { font-size: 18px; line-height: 1.4; margin: 0 0 16px; font-weight: 700; }

    /* Widget box (legacy portal widget / record box) */
    .kt-box { background: var(--kt-surface); border: 1px solid var(--kt-border); border-radius: var(--sfk-radius-lg); box-shadow: var(--sfk-shadow); overflow: hidden; }
    .kt-box-header {
        display: flex; align-items: center; gap: 8px; padding: 12px 16px;
        background: var(--kt-header); border-bottom: 1px solid var(--kt-border);
        font-weight: 600; font-size: 14px;
    }
    .kt-box-body { padding: 16px; }

    /* Messages: solid bars with white text (success green, danger red), warnings soft yellow */
    .kt-alert { padding: 8px 16px; margin-bottom: 16px; font-size: 14px; line-height: 1.5; border: 1px solid transparent; border-radius: var(--sfk-radius); }
    .kt-alert-success { background: var(--kt-green); color: #fff; }
    .kt-alert-warning { background: var(--kt-yellow-soft); color: var(--kt-yellow-text); border-color: #f7dc6f; }
    .kt-alert-danger { background: var(--kt-red); color: #fff; }

    /* Buttons (legacy vendor UI parts): submit = filled blue, normal = light grey with a blue label */
    .kt-button {
        display: inline-flex; align-items: center; justify-content: center; gap: 8px;
        min-width: 140px; max-width: 100%; height: 38px; padding: 0 18px; border-radius: var(--sfk-radius);
        border: 1px solid transparent; background: var(--kt-blue); color: #fff; box-shadow: var(--sfk-shadow);
        font: inherit; font-size: 14px; font-weight: 600; cursor: pointer;
    }
    .kt-button:hover { background: var(--kt-blue-dark); text-decoration: none; }
    .kt-button:focus-visible { outline: 1px solid var(--kt-blue); outline-offset: 1px; }
    .kt-button:disabled { background: var(--kt-disabled); color: var(--kt-muted); cursor: not-allowed; }
    .kt-button-normal { background: #fff; color: var(--kt-text); border-color: var(--kt-border); }
    .kt-button-normal:hover { background: var(--kt-normal-hover); }

    /* Text inputs: hairline border with a soft inset shadow, blue border on focus */
    .kt-input {
        width: 100%; height: 38px; padding: 0 12px; border-radius: var(--sfk-radius);
        border: 1px solid #dfe3e8; background: #fff; color: var(--sfk-ink); font: inherit; font-size: 14px;
    }
    .kt-input:focus { outline: none; border-color: var(--kt-blue); box-shadow: 0 0 0 4px #e8eff6; }
    .kt-input[aria-invalid="true"] { border-color: var(--kt-red); }
    .kt-input:disabled { background: var(--kt-disabled); color: var(--kt-muted); box-shadow: none; }
    /* Error under a field: red bar with white text */
    .kt-error { margin: 4px 0 0; padding: 0; color: var(--kt-red); font-size: 13px; line-height: 1.5; }

    body.is-bare { min-height: 0; background: var(--kt-surface); }
    body.is-bare main { max-width: none; padding: 0; }

    @media (max-width: 640px) {
        .kt-header { padding: 0 16px; }
        .kt-header-user .kt-user-name { display: none; }
        main { padding: 20px 16px 40px; }
    }
</style>
