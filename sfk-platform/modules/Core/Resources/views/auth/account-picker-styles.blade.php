{{-- The account selector's look (core::auth.account-picker), in Core AccountAssets' cached stylesheet. --}}
<style>
    .sfk-acct [hidden] { display: none !important; }
    /* without script: only the form (ログインID typed); with it, one step at a time */
    .sfk-acct-pick { display: none; }
    .sfk-acct.is-ready[data-step="pick"] .sfk-acct-pick { display: grid; }
    .sfk-acct.is-ready[data-step="pick"] .sfk-acct-form { display: none; }
    .sfk-acct.is-ready .sfk-acct-nojs { display: none; }
    .sfk-acct-pick, .sfk-acct-form { gap: 14px; }
    .sfk-acct-form { display: grid; }
    .sfk-acct-title { margin: 0; font-size: 18px; font-weight: 700; text-align: center; color: var(--sfk-ink); }
    .sfk-acct-current { margin: -8px 0 0; font-size: 13px; text-align: center; color: var(--kt-muted); }

    /* big name buttons */
    .sfk-acct-tiles, .sfk-acct-list { display: grid; gap: 8px; }
    .sfk-acct-list { max-height: 312px; overflow-y: auto; padding: 2px; overscroll-behavior: contain; }
    .sfk-acct-row { position: relative; }
    .sfk-acct-item { width: 100%; min-height: 56px; display: flex; align-items: center; gap: 12px; padding: 8px 44px 8px 12px; border: 1px solid var(--kt-border); border-radius: var(--sfk-radius-lg); background: #fff; font: inherit; color: inherit; text-align: left; cursor: pointer; transition: border-color .12s, background-color .12s; }
    .sfk-acct-item:hover { border-color: var(--kt-blue); background: var(--kt-blue-soft); }
    .sfk-acct-item:focus-visible { outline: 2px solid var(--kt-blue); outline-offset: 1px; }
    .sfk-acct-avatar { flex: none; display: grid; place-items: center; width: 38px; height: 38px; border-radius: 50%; background: var(--kt-blue); color: #fff; font-size: 15px; font-weight: 600; }
    .sfk-acct-text { min-width: 0; display: grid; }
    .sfk-acct-name { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-size: 16px; font-weight: 600; color: var(--sfk-ink); }
    .sfk-acct-kept { flex: none; margin-left: auto; padding: 2px 8px; border-radius: 999px; background: var(--sfk-success-soft, #e8f5ee); color: var(--sfk-success, #1a7f4b); font-size: 12px; font-weight: 600; white-space: nowrap; }
    .sfk-acct.is-busy { pointer-events: none; opacity: .6; }
    .sfk-acct-sub { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-size: 12px; color: var(--kt-muted); font-variant-numeric: tabular-nums; }
    .sfk-acct mark { background: #fff2b3; color: inherit; border-radius: 2px; }
    .sfk-acct-remove { position: absolute; top: 50%; right: 8px; width: 28px; height: 28px; margin-top: -14px; border: 0; border-radius: 50%; background: none; color: var(--kt-muted); font-size: 16px; line-height: 1; cursor: pointer; opacity: .55; }
    .sfk-acct-row:hover .sfk-acct-remove, .sfk-acct-remove:focus-visible { opacity: 1; }
    .sfk-acct-remove:hover, .sfk-acct-remove:focus-visible { background: var(--kt-normal-hover); color: var(--sfk-ink); outline: none; }
    .sfk-acct-status { padding: 14px 12px; text-align: center; font-size: 14px; color: var(--kt-muted); }

    .sfk-acct-search { position: relative; }
    .sfk-acct-search svg { position: absolute; left: 14px; top: 50%; width: 18px; height: 18px; margin-top: -9px; color: var(--kt-muted); pointer-events: none; }
    .sfk-acct .kt-input { height: 46px; font-size: 16px; }
    .sfk-acct-search .kt-input { padding-left: 42px; }
    .sfk-acct-links { display: flex; justify-content: center; flex-wrap: wrap; gap: 6px 20px; }
    .sfk-acct-link { border: 0; background: none; padding: 4px 0; font: inherit; font-size: 14px; color: var(--kt-blue); cursor: pointer; }
    .sfk-acct-link:hover { text-decoration: underline; }
    .sfk-acct-link.is-quiet { font-size: 13px; color: var(--kt-muted); }
    .sfk-acct-other { width: 100%; height: 46px; border: 1px dashed var(--kt-border); border-radius: var(--sfk-radius-lg); background: none; font: inherit; font-size: 15px; color: var(--kt-blue); cursor: pointer; }
    .sfk-acct-other:hover { border-color: var(--kt-blue); background: var(--kt-blue-soft); }

    /* step 2: who, password, ログイン */
    .sfk-acct-back { justify-self: start; display: inline-flex; align-items: center; gap: 4px; border: 0; background: none; padding: 4px 0; font: inherit; font-size: 14px; color: var(--kt-blue); cursor: pointer; }
    .sfk-acct-back:hover { text-decoration: underline; }
    .sfk-acct-back svg { width: 16px; height: 16px; }
    .sfk-acct-who { display: grid; justify-items: center; gap: 6px; text-align: center; }
    .sfk-acct-who .sfk-acct-avatar { width: 64px; height: 64px; font-size: 26px; }
    .sfk-acct-who .sfk-acct-name { font-size: 20px; white-space: normal; }
    .sfk-acct-id { display: inline-flex; align-items: center; gap: 6px; font-size: 13px; color: var(--kt-muted); }
    .sfk-acct-id { gap: 2px; }
    .sfk-acct-id input { width: 10em; field-sizing: content; min-width: 3em; max-width: 16em; height: 26px !important; padding: 0 4px; border: 1px solid transparent; border-radius: var(--sfk-radius); background: transparent; font: inherit; font-size: 13px !important; color: var(--kt-muted); }
    .sfk-acct-id input:not([readonly]):hover, .sfk-acct-id input:not([readonly]):focus { border-color: var(--kt-border); background: #fff; outline: none; color: var(--sfk-ink); }
    .sfk-acct-id input[readonly] { cursor: default; outline: none; }
    .sfk-acct-nojs { display: grid; gap: 6px; }
    .sfk-acct-nojs label, .sfk-acct-password-label { font-size: 14px; }
    .sfk-acct-password { position: relative; }
    .sfk-acct-password .kt-input { padding-right: 48px; }
    .sfk-acct-eye { position: absolute; right: 6px; top: 50%; width: 34px; height: 34px; margin-top: -17px; display: grid; place-items: center; border: 0; border-radius: var(--sfk-radius); background: none; color: var(--kt-muted); cursor: pointer; }
    .sfk-acct-eye:hover, .sfk-acct-eye:focus-visible { background: var(--kt-normal-hover); color: var(--sfk-ink); outline: none; }
    .sfk-acct-eye svg { width: 20px; height: 20px; }
    .sfk-acct-eye .is-shown, .sfk-acct-eye[aria-pressed="true"] .is-hidden { display: none; }
    .sfk-acct-eye[aria-pressed="true"] .is-shown { display: block; }
    .sfk-acct .kt-button { width: 100%; height: 48px; font-size: 16px; }
    .sfk-acct .kt-error { text-align: center; }
    .sfk-acct-checks { display: flex; justify-content: center; flex-wrap: wrap; gap: 6px 18px; }
    .sfk-acct-check { display: inline-flex; align-items: center; gap: 6px; font-size: 13px; color: var(--kt-text); cursor: pointer; }
    /* the script (AccountAssets, defer) starts after the page is parsed: until it is ready the selector is not shown, so the
       form without script never flashes (sfk-js: set in <head> when scripts run); should it never start, the form after 2 s */
    .sfk-js .sfk-acct:not(.is-ready) { visibility: hidden; animation: sfk-acct-reveal 0s 2s forwards; }
    @keyframes sfk-acct-reveal { to { visibility: visible; } }
</style>
