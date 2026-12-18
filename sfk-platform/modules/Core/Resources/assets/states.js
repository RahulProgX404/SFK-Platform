/*
 * The states of every screen (user 2026-12-16, "the 10 states"), one script for the dashboards, the login pages and the
 * 取引先ポータル (served by Core StateAssets, configured by <meta name="sfk-states">):
 *
 * - error box: a failed request says what failed, whose fault, what to do, 再試行 (the same calls again — the form keeps
 *   its input) and the 参照番号 (texts from the server's FailureKind; never Laravel's HTML or a stack trace);
 * - offline: the screen stays as it is with the time it was last brought up to date and what still works; a 保存 pressed
 *   offline is held and sent again only when the user presses もう一度送信 (user decision); moving to another screen waits;
 *   reads (redraws, polls) are dropped and come back with the pulse after reconnecting; a reload offline gets the
 *   offline page of the service worker (/sfk-sw.js);
 * - slow network: after 5 s, the real steps of the request (送信 → サーバーで処理中 n秒 → 受信) and a lighter path —
 *   中止する for reads (表示件数を20件にする on lists), バックグラウンドで続ける for saves;
 * - loading: a skeleton of the screen being opened (list / record / form / dashboard), and the pressed button itself
 *   says 保存中… (user decision: no full-screen dots);
 * - session: a warning 5 minutes before the session ends with ログインを延長する; when it ends (or the server says 419) the
 *   unsaved form input is kept in this browser and put back on the same screen after the next sign-in (user decision);
 * - validation: the first field with an error gets the focus, errors are tied to their inputs for screen readers;
 * - permission: a 403 offers 権限を依頼する (a 通知 to the administrators) and a way back.
 *
 * Runs once per document (SPA navigation keeps it); elements it adds to the body are made again when a swap removed them.
 */
(() => {
    'use strict';
    if (window.sfkStates) {
        return;
    }

    const SLOW_MS = 5000;
    // loading (user 2026-12-16: "the UI at once, only the data after the response"): a screen's frame — titles, tabs,
    // buttons, table headers, rows and columns, labels — is drawn on the click; its data (numbers, names, dates, values)
    // shows as soft bars until the server answers. See "loading: the frame at once" below.
    const FRAME_KEEP = 40;
    const FRAME_ROWS = 30;
    const FRAME_STORE = 'sfk-frame:';
    const FRAME_STORE_MAX = 400000;
    const USER_ACTION_MS = 1500;
    const BUSY_MS = 250;
    const WARN_BEFORE_MS = 5 * 60 * 1000;
    const DRAFT_PREFIX = 'sfk-draft:';
    const DRAFT_MAX_AGE_MS = 7 * 24 * 60 * 60 * 1000;
    const CONTACT_KEY = 'sfk-session-contact';
    // Livewire calls that only read (or change what is shown): offline they are dropped, slow they may be stopped
    const READS = /^(\$refresh|\$set|\$sync|__dispatch|gotoPage|gotoAppPage|nextPage|nextAppPage|previousPage|previousAppPage|setPage|sortTable|useDefaultSort|setSearchColumn|setPageSize|loadTable|resetTable|mountAction|mountTableAction|unmountAction|unmountTableAction|mountFormComponentAction|toggleTableReordering|applyAppFilter|openAppFilter|refreshLive|poll)$/;

    /* ---------------------------------------------------------------------------------------------- helpers ---- */

    const config = () => {
        const meta = document.querySelector('meta[name="sfk-states"]');
        try {
            return meta ? JSON.parse(meta.getAttribute('content') || '{}') : {};
        } catch (e) {
            return {};
        }
    };
    const csrf = () => document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const pad = (n) => String(n).padStart(2, '0');
    const clock = (date) => pad(date.getHours()) + ':' + pad(date.getMinutes());
    const dayClock = (date) => (date.getMonth() + 1) + '/' + date.getDate() + ' ' + clock(date);

    /** A small element builder; text only (never HTML from the server). */
    const el = (tag, attrs = {}, children = []) => {
        const node = document.createElement(tag);
        for (const [key, value] of Object.entries(attrs)) {
            if (value === null || value === undefined || value === false) continue;
            if (key === 'class') node.className = value;
            else if (key === 'text') node.textContent = value;
            else if (key.startsWith('on')) node.addEventListener(key.slice(2), value);
            else node.setAttribute(key, value === true ? '' : value);
        }
        for (const child of [].concat(children)) {
            if (child === null || child === undefined || child === false) continue;
            node.append(child instanceof Node ? child : document.createTextNode(String(child)));
        }
        return node;
    };
    const button = (label, onclick, primary = false) => el('button', { type: 'button', class: 'sfk-st-btn' + (primary ? ' is-primary' : ''), onclick, text: label });

    /** One polite live region for screen readers. */
    let liveRegion = null;
    const announce = (text) => {
        if (liveRegion === null || !liveRegion.isConnected) {
            liveRegion = el('div', { class: 'sfk-st-sr', role: 'status', 'aria-live': 'polite' });
            document.body.append(liveRegion);
        }
        liveRegion.textContent = '';
        setTimeout(() => { liveRegion.textContent = text; }, 30);
    };

    /* ------------------------------------------------------------------------------------------ last contact ---- */

    let lastSync = new Date();
    let lastContact = Date.now();
    const contact = () => {
        lastSync = new Date();
        lastContact = Date.now();
        try { localStorage.setItem(CONTACT_KEY, String(lastContact)); } catch (e) { /* private mode */ }
        session.reset();
    };
    window.addEventListener('storage', (event) => {
        // another tab of the same browser used the session: it is renewed for this one too
        if (event.key === CONTACT_KEY && Number(event.newValue) > lastContact) {
            lastContact = Number(event.newValue);
            session.reset();
        }
    });

    /* ------------------------------------------------------------------------------------------------ dialog ---- */

    let dialog = null;
    let dialogReturn = null;
    const closeDialog = () => {
        if (dialog !== null) {
            dialog.remove();
            dialog = null;
            document.removeEventListener('keydown', dialogKeys, true);
            if (dialogReturn && dialogReturn.isConnected) dialogReturn.focus();
        }
    };
    const dialogKeys = (event) => {
        if (dialog === null) return;
        if (event.key === 'Escape' && dialog.dataset.closable === '1') {
            event.preventDefault();
            closeDialog();
        } else if (event.key === 'Tab') {
            const focusable = [...dialog.querySelectorAll('button, a[href], textarea, input')].filter((n) => !n.disabled);
            if (focusable.length === 0) return;
            const first = focusable[0];
            const last = focusable[focusable.length - 1];
            if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
            else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
        }
    };
    /**
     * The one dialog of the states (error, session): tag (whose fault), title, text, 対処方法, buttons, 参照番号.
     * @param {{tag?: string, tone?: string, title: string, cause?: string, fix?: string, actions?: Node[], ref?: string, closable?: boolean, extra?: Node}} spec
     */
    const showDialog = (spec) => {
        closeDialog();
        dialogReturn = document.activeElement instanceof HTMLElement ? document.activeElement : null;
        const titleId = 'sfk-st-title-' + Date.now();
        const panel = el('div', { class: 'sfk-st-panel' }, [
            spec.tag ? el('span', { class: 'sfk-st-tag is-' + (spec.tone || 'info'), text: '原因: ' + spec.tag }) : null,
            el('h2', { class: 'sfk-st-title', id: titleId, text: spec.title }),
            spec.cause ? el('p', { class: 'sfk-st-text', text: spec.cause }) : null,
            spec.fix ? el('div', { class: 'sfk-st-fix' }, [el('strong', { text: '対処方法' }), spec.fix]) : null,
            spec.extra || null,
            el('div', { class: 'sfk-st-actions' }, spec.actions || []),
            spec.ref ? el('div', { class: 'sfk-st-ref' }, [
                '参照番号 ', el('code', { text: spec.ref }), ' ',
                el('button', { type: 'button', class: 'sfk-st-link', text: 'コピー', onclick: (e) => {
                    navigator.clipboard?.writeText(spec.ref).then(() => { e.target.textContent = 'コピーしました'; });
                } }),
                el('span', { text: '（管理者への連絡時にお伝えください）' }),
            ]) : null,
        ]);
        dialog = el('div', { class: 'sfk-st-dialog', role: 'alertdialog', 'aria-modal': 'true', 'aria-labelledby': titleId }, [panel]);
        dialog.dataset.closable = spec.closable === false ? '0' : '1';
        document.body.append(dialog);
        document.addEventListener('keydown', dialogKeys, true);
        (panel.querySelector('.sfk-st-btn.is-primary') || panel.querySelector('button'))?.focus();
        return dialog;
    };

    /* --------------------------------------------------------------------------------------- the bottom bar ---- */

    let bar = null;
    const showBar = (tone, title, text, actions = []) => {
        if (bar === null || !bar.isConnected) {
            bar = el('div', { class: 'sfk-st-bar', role: 'status', 'aria-live': 'polite' });
            document.body.append(bar);
        }
        bar.className = 'sfk-st-bar is-' + tone + ' is-open';
        bar.replaceChildren(
            el('div', { class: 'sfk-st-bar-text' }, [el('strong', { text: title }), text ? el('span', { text }) : null]),
            el('div', { class: 'sfk-st-bar-actions' }, actions),
        );
    };
    const hideBar = () => bar?.classList.remove('is-open');

    /* -------------------------------------------------------------------------------------------- failures ---- */

    const KINDS = {
        network: { kind: 'network', title: 'サーバーに接続できませんでした', whose: '通信環境', cause: 'インターネット接続が切れているか、不安定です。', fix: '接続を確認してから「再試行」を押してください。入力した内容はそのまま残っています。', retry: true },
        ours: { kind: 'ours', title: 'システムで問題が発生しました', whose: 'システム側', cause: 'システム側の問題です。あなたの操作に誤りはありません。', fix: '入力した内容はそのまま残っています。もう一度お試しください。続く場合は、参照番号を添えて管理者に連絡してください。', retry: true },
    };
    const TONES = { input: 'danger', permission: 'danger', session: 'info', 'not-found': 'info', 'too-many': 'warning', ours: 'warning', 'third-party': 'warning', maintenance: 'warning', network: 'warning' };

    /** The failure the server described (Core Failures::json) or, without one, what the status says. */
    const failureOf = (status, body, response) => {
        let parsed = null;
        try { parsed = JSON.parse(body || '')?.sfkError || null; } catch (e) { /* an HTML page */ }
        if (parsed) {
            if (parsed.debug) console.warn('[sfk]', parsed.debug);
            return parsed;
        }
        const ref = response?.headers?.get?.('X-Sfk-Ref') || '';
        const byStatus = {
            401: 'session', 419: 'session', 403: 'permission', 404: 'not-found', 429: 'too-many', 503: 'maintenance',
        };
        const kind = byStatus[status] || (status >= 400 && status < 500 ? 'input' : 'ours');
        return { ...(KINDS[kind] || KINDS.ours), kind, ref, status };
    };

    /**
     * Shows a failure. retry: sends the same calls again; the input on the screen was never lost.
     * @param {object} failure
     * @param {(() => void)|null} retry
     */
    const showFailure = (failure, retry) => {
        if (failure.kind === 'session') {
            session.expired();
            return;
        }
        const actions = [];
        if (failure.retry && retry) {
            actions.push(button('再試行', () => { closeDialog(); retry(); }, true));
        }
        if (failure.kind === 'permission' && config().accessRequest) {
            actions.push(button('権限を依頼する', () => askAccess(), true));
        }
        if (failure.kind === 'not-found' || failure.kind === 'permission') {
            actions.push(button('前の画面に戻る', () => { closeDialog(); history.length > 1 ? history.back() : (location.href = config().home || '/'); }));
        }
        actions.push(button('閉じる', closeDialog, actions.length === 0));
        showDialog({ tag: failure.whose, tone: TONES[failure.kind] || 'warning', title: failure.title, cause: failure.cause, fix: failure.fix, actions, ref: failure.ref });
        announce(failure.title);
    };

    const askAccess = () => {
        const reason = el('textarea', { id: 'sfk-st-reason', maxlength: '500', rows: '3', placeholder: '例: 月末の請求処理で、この画面を使う必要があります' });
        const status = el('p', { class: 'sfk-st-text', role: 'status' });
        const send = button('依頼を送る', async () => {
            send.disabled = true;
            try {
                const response = await fetch(config().accessRequest, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf() },
                    body: JSON.stringify({ url: location.href, reason: reason.value }),
                });
                if (!response.ok) throw new Error(String(response.status));
                status.textContent = (await response.json()).message;
                send.remove();
                announce(status.textContent);
            } catch (e) {
                send.disabled = false;
                status.textContent = '送れませんでした。接続を確認して、もう一度押してください。';
            }
        }, true);
        showDialog({
            tag: 'アクセス権', tone: 'danger', title: '管理者に権限を依頼する',
            cause: '開けなかった画面と理由が、管理者に通知されます。設定されるまで、ほかの画面で作業を続けられます。',
            extra: el('div', { class: 'sfk-st-field' }, [el('label', { for: 'sfk-st-reason', text: '理由（任意）' }), reason, status]),
            actions: [send, button('閉じる', closeDialog)],
        });
        reason.focus();
    };

    /* ------------------------------------------------------------------------------------------------ offline ---- */

    /** Calls a 保存 offline left unsent: sent again only by もう一度送信 (user decision). */
    let held = [];
    const offlineText = () => '表示中の内容は ' + clock(lastSync) + ' 時点のものです。画面の閲覧と入力は続けられます。保存と画面の移動は、接続が戻ってから行えます。';
    const showOffline = () => {
        const actions = held.length > 0 ? [el('span', { class: 'sfk-st-held', text: '未送信の操作 ' + held.length + '件' })] : [];
        showBar('offline', 'インターネットに接続されていません', offlineText(), actions);
        document.documentElement.classList.add('sfk-offline');
    };
    const showHeld = () => {
        showBar('warning', '送信されていない操作があります', 'オフラインの間に押された操作（' + held.length + '件）は送信していません。入力内容はそのまま残っています。', [
            button('もう一度送信', resendHeld, true),
            button('送信しない', () => { held = []; hideBar(); announce('未送信の操作を取り消しました'); }),
        ]);
    };
    const resendHeld = () => {
        const calls = held;
        held = [];
        hideBar();
        for (const call of calls) {
            call.component?.$wire?.$call?.(call.name, ...call.params);
        }
    };
    const goOnline = () => {
        document.documentElement.classList.remove('sfk-offline');
        if (held.length > 0) {
            showHeld();
        } else {
            showBar('success', '接続が戻りました', '最新の内容に更新しています。');
            setTimeout(hideBar, 4000);
        }
        // reads skipped while offline: the screen's live parts redraw themselves (pulse wakes on 'online' as well)
        window.Livewire?.all?.().forEach((component) => {
            if (component.el?.querySelector?.('[data-sfk-live]') || component.el?.hasAttribute?.('data-sfk-live')) {
                component.$wire?.$refresh?.();
            }
        });
        contact();
    };
    window.addEventListener('offline', showOffline);
    window.addEventListener('online', goOnline);

    // moving away while offline would end on the browser's error page: stay, and say why
    const refuseOffline = () => {
        showOffline();
        announce('オフラインのため、画面を移動できません');
        bar?.classList.add('is-shake');
        setTimeout(() => bar?.classList.remove('is-shake'), 600);
    };
    document.addEventListener('alpine:navigate', (event) => {
        if (!navigator.onLine) {
            event.preventDefault();
            refuseOffline();
        }
    });
    document.addEventListener('click', (event) => {
        const link = event.target instanceof Element ? event.target.closest('a[href]') : null;
        if (!link || navigator.onLine || link.target === '_blank' || link.hasAttribute('download') || event.defaultPrevented) return;
        const url = new URL(link.href, location.href);
        if (url.origin === location.origin && !(url.pathname === location.pathname && url.hash)) {
            event.preventDefault();
            refuseOffline();
        }
    }, true);
    document.addEventListener('submit', (event) => {
        if (!navigator.onLine && !event.defaultPrevented && !(event.target instanceof HTMLFormElement && event.target.hasAttribute('wire:submit'))) {
            event.preventDefault();
            refuseOffline();
        }
    }, true);

    /* -------------------------------------------------------------------------------- loading: busy buttons ---- */

    let lastPressed = null;
    let lastPressedAt = 0;
    const remember = (event) => {
        const target = event.target instanceof Element ? event.target.closest('button, [role="button"], a.fi-btn, input[type="submit"]') : null;
        if (target) {
            lastPressed = target;
            lastPressedAt = Date.now();
        }
    };
    document.addEventListener('pointerdown', remember, true);
    let lastTypedAt = 0;
    document.addEventListener('input', (event) => {
        if (event.target instanceof Element && event.target.closest('.fi-ta-search-field, input[type="search"], .sfk-search, .fi-pagination select, .fi-ta select')) lastTypedAt = Date.now();
    }, true);
    document.addEventListener('keydown', (event) => { if (event.key === 'Enter' || event.key === ' ') remember(event); }, true);
    document.addEventListener('submit', (event) => {
        const submitter = event.submitter || event.target.querySelector?.('[type="submit"]');
        if (submitter) { lastPressed = submitter; lastPressedAt = Date.now(); }
    }, true);

    const busyLabel = (text) => {
        const label = (text || '').trim().replace(/する$/, '');
        for (const verb of ['保存', '登録', '送信', '削除', '申請', '承認', '更新', '作成', '出力', '書き込', '適用', '読込', '取込']) {
            if (label.startsWith(verb) || label.endsWith(verb)) return label.replace(/(を|に)?$/, '') + '中…';
        }
        return '処理中…';
    };
    const markBusy = (node) => {
        if (!node || !node.isConnected || node.classList.contains('sfk-busy')) return null;
        const style = getComputedStyle(node);
        node.style.setProperty('--sfk-busy-color', style.color);
        node.dataset.sfkBusy = busyLabel(node.textContent);
        node.classList.add('sfk-busy');
        node.setAttribute('aria-busy', 'true');
        announce(node.dataset.sfkBusy);
        return node;
    };
    const unmarkBusy = (node) => {
        if (!node) return;
        node.classList.remove('sfk-busy');
        node.removeAttribute('aria-busy');
        delete node.dataset.sfkBusy;
    };

    /* -------------------------------------------------------------------------------- loading: skeletons ---- */

    /** The shape of the screen a URL opens: a list, a record, a form or a dashboard. */
    const shapeOf = (url) => {
        const path = url.pathname.replace(/\/+$/, '');
        if (/\/(create|edit)$/.test(path) || url.searchParams.has('new')) return 'form';
        if (/\/\d+$/.test(path)) return 'record';
        if (/^\/(erp|settings|portal|partner)?$/.test(path) || /\/(dashboard|analysis|activity|schedule)/.test(path)) return 'dashboard';
        return 'list';
    };

    /*
     * Skeletons drawn like the screens of this system (not grey blocks): the app header (breadcrumb + buttons), then
     * - list: 一覧 tabs, the toolbar (search box, 絞り込む), a white table card with a soft header row and rows of cells
     *   of steady widths per column;
     * - record: the 詳細 card — title, a group heading, 「label ： value」 rows in two columns;
     * - form: the sheet form — title band, a lavender section band, labels with empty 40px inputs, the footer;
     * - dashboard: the title row and the cards in their widths (4 / 5 / 3, then 6 / 3 / 3).
     * Pieces are .sfk-sk-b (a soft bar), .sfk-sk-o (an outlined control); one shimmer runs across all of them.
     */
    const skBar = (width, extra = '') => el('span', { class: 'sfk-sk-b ' + extra, style: 'width:' + width });
    const skBox = (width, extra = '') => el('span', { class: 'sfk-sk-o ' + extra, style: 'width:' + width });
    const head = (shape) => el('div', { class: 'sfk-sk-head' }, [
        el('span', { class: 'sfk-sk-crumb' }, [skBar('18px', 'is-square'), skBar(shape === 'dashboard' ? '120px' : '150px', 'is-title'),
            shape === 'record' || shape === 'form' ? skBar('84px', 'is-faint') : null]),
        el('span', { class: 'sfk-sk-buttons' }, shape === 'record'
            ? [skBox('84px'), skBox('64px'), skBox('120px'), skBox('36px')]
            : shape === 'form' ? [] : [skBox('150px'), skBox('72px', 'is-primary')]),
    ]);
    const WIDTHS = ['72%', '48%', '84%', '36%', '64%', '56%'];
    // the summary cards above a list are shown to users who see everyone's money: drawn when this screen has them too
    const summaryCards = () => {
        const count = Math.min(document.querySelector('.sfk-app-summary')?.children.length || 0, 10);
        return count === 0 ? null : el('div', { class: 'sfk-sk-summary', style: '--count:' + count },
            Array.from({ length: count }, () => el('div', { class: 'sfk-sk-stat' }, [skBar('28px', 'is-faint'), skBar('60%', 'is-faint'), skBar('48%', 'is-value')])));
    };
    const skeletonOf = (shape) => {
        const parts = {
            list: () => [
                summaryCards(),
                el('div', { class: 'sfk-sk-tabs' }, ['112px', '64px', '64px', '72px', '64px'].map((w, i) => skBar(w, i === 0 ? 'is-current' : 'is-faint'))),
                el('div', { class: 'sfk-sk-tools' }, [skBox('240px'), skBox('36px'), skBox('92px'), el('span', { class: 'sfk-sk-spacer' }), skBox('120px')]),
                el('div', { class: 'sfk-sk-table' }, [
                    el('div', { class: 'sfk-sk-tr is-head' }, WIDTHS.map(() => el('span', { class: 'sfk-sk-td' }, [skBar('46%', 'is-faint')]))),
                    ...Array.from({ length: 12 }, (_, row) => el('div', { class: 'sfk-sk-tr' },
                        WIDTHS.map((w, col) => el('span', { class: 'sfk-sk-td' }, [skBar((col + row) % 4 === 3 ? '30%' : w)])))),
                ]),
            ],
            record: () => {
                const group = (rows) => [skBar('96px', 'is-group'), el('div', { class: 'sfk-sk-pairs' }, Array.from({ length: rows }, (_, i) => el('span', { class: 'sfk-sk-pair' }, [
                    skBar('88px', 'is-faint'), el('span', { class: 'sfk-sk-colon' }), skBar(['62%', '40%', '74%', '30%', '52%'][i % 5], 'is-value')])))];
                return [el('div', { class: 'sfk-sk-record' }, [
                    el('div', { class: 'sfk-sk-sheet' }, [skBar('180px', 'is-heading'), ...group(16), el('div', { class: 'sfk-sk-rule' }), ...group(8)]),
                    el('div', { class: 'sfk-sk-rail' }, [skBox('32px'), skBox('32px')]),
                ])];
            },
            form: () => [el('div', { class: 'sfk-sk-form' }, [
                el('div', { class: 'sfk-sk-band' }, [skBar('120px', 'is-heading'), skBar('40px', 'is-faint')]),
                el('div', { class: 'sfk-sk-formbody' }, [
                    el('div', { class: 'sfk-sk-section' }, [skBar('88px')]),
                    el('div', { class: 'sfk-sk-pairs' }, Array.from({ length: 10 }, () => el('span', { class: 'sfk-sk-pair' }, [
                        skBar('88px', 'is-faint'), el('span', { class: 'sfk-sk-colon' }), skBox('100%', 'is-input')]))),
                ]),
                el('div', { class: 'sfk-sk-footer' }, [skBox('100px'), skBox('140px', 'is-primary')]),
            ])],
            dashboard: () => [el('div', { class: 'sfk-sk-cards' }, [4, 5, 3, 6, 3, 3].map((span) => el('div', { class: 'sfk-sk-cardbox', style: '--span:' + span }, [
                skBar('40%', 'is-heading'), skBar('28%', 'is-faint'), skBar('56%', 'is-figure'), skBar('84%'), skBar('64%'),
            ])))],
        };
        return el('div', { class: 'sfk-sk is-' + shape, 'aria-hidden': 'true' }, [head(shape), ...(parts[shape] || parts.list)()]);
    };

    /* ------------------------------------------------------- loading: the frame at once, the data after ---- */

    /*
     * One rule for every screen (user 2026-12-16): what does not depend on the server shows on the click, the data
     * fills in when it arrives.
     * - Page change: the frame of the next screen at once — the screen as it looked at the last visit in this tab
     *   (another record of the same app counts: /erp/orders/12 and /erp/orders/34 share their frame), every data text
     *   a soft bar; the first time, the drawn skeleton of its kind (skeletonOf). Kept in memory and in sessionStorage
     *   per user (key of StateAssets), at most FRAME_KEEP screens, FRAME_ROWS rows per table.
     * - Inside a screen (並び替え, paging, 一覧 tabs, search, 絞り込む 適用, 全体 / 個人 …, started by the user): the same
     *   screen with its data as bars until the answer is drawn — background refreshes (live data) never blank it.
     * - A dialog of the server (Filament actions): its window at once, its content when it arrives.
     * Data text = text in table bodies, record values (.fi-in-entry-content), inputs and the record title, and any
     * text that is a figure (amounts, counts, dates, times); headings, labels, buttons, tabs and table headers stay.
     */
    const contentArea = () => document.querySelector('.fi-main-ctn, .pp-main, main') || document.body;
    const DATA_IN = 'tbody, .fi-in-entry-content, .fi-input-wrp, .sfk-record-head-title, .sfk-dash-ranking, .fi-ta-empty-state, .sfk-empty-state, [data-sfk-data]';
    const FRAME_ONLY = 'thead, th, label, legend, h1, h2, h3, h4, .fi-tabs, .fi-breadcrumbs, .fi-pagination, .fi-ta-actions, .sfk-app-tabs, .sfk-app-tab, .fi-fo-field-label, .fi-in-entry-label, .fi-btn, .fi-ac-btn, .fi-dropdown-trigger, .sfk-list-tool, .sfk-dash-tag, [data-sfk-frame]';
    const FIGURE = /^[\s¥$＄+\-−–▲▼±(（]*[0-9０-９][0-9０-９,，.．:：/／%％\s年月日時分秒件個枚円人回本台箱¥\-−–~〜（）()]*$/;
    // calls that do not change what the screen shows (dialogs, data of a dialog, saves): the data stays readable
    const QUIET_CALLS = /^(mountAction|unmountAction|callMountedAction|mountFormComponentAction|filterDialog|viewEditor|save|create|submit|toggle|remember)/;
    const isDataText = (node) => {
        const text = node.nodeValue || '';
        if (text.trim() === '') return false;
        const parent = node.parentElement;
        if (!parent || parent.closest('.sfk-busy, .sfk-st-bar, .sfk-st-slow')) return false;
        if (parent.closest(DATA_IN)) return !parent.closest('thead, th, .fi-ta-actions, .fi-pagination, .fi-input-wrp-label, .fi-input-wrp-prefix, .fi-input-wrp-suffix');
        if (parent.closest(FRAME_ONLY)) return false;
        return FIGURE.test(text.trim());
    };
    const dataTexts = (root) => {
        const found = [];
        const walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT);
        for (let node = walker.nextNode(); node !== null; node = walker.nextNode()) {
            if (isDataText(node)) found.push(node);
        }
        return found;
    };

    // ---- a screen's frame, taken from the screen itself (when the browser is idle) ----
    const frames = new Map();
    const frameKey = (url) => {
        const user = config().user;
        if (!user) return null;
        const target = url instanceof URL ? url : new URL(String(url), location.href);
        const path = target.pathname.replace(/\/\d+(?=\/|$)/g, '/#').replace(/\/+$/, '') || '/';
        const view = target.searchParams.get('view');
        return user + ':' + path + (view ? '?view=' + view : '');
    };
    const STRIP = /^(wire:|x-|@|:|id$|name$|for$|href$|action$|autofocus$|tabindex$|data-sfk-busy|aria-busy|aria-describedby|aria-controls|aria-labelledby)/;
    /*
     * The stylesheets of this page (paths, without versions). A frame is drawn only on a page that has all those of the
     * page it was taken on: a dashboard's frame drawn on /portal (no panel styles) showed its icons huge and unstyled
     * (user 2026-12-18); there the drawn skeleton (states.css, on every page) shows instead.
     */
    const pageStyles = () => [...document.querySelectorAll('link[rel="stylesheet"][href]')]
        .map((link) => new URL(link.href, location.href).pathname);
    const takeFrame = () => {
        const area = contentArea();
        const key = frameKey(location.href);
        if (!key || area === document.body || navigation !== null || document.querySelector('.sfk-fr-page, .sfk-fr-on')) return;
        // pictures (charts) keep their size as a block: the copy cannot be measured
        const pictures = [...area.querySelectorAll('svg, canvas, img')].map((node) => node.getBoundingClientRect());
        const copy = area.cloneNode(true);
        [...copy.querySelectorAll('svg, canvas, img')].forEach((node, index) => {
            const rect = pictures[index];
            if (rect && rect.width > 96 && rect.height > 48) {
                node.replaceWith(el('div', { class: 'sfk-fr-picture', style: 'width:' + Math.round(rect.width) + 'px;height:' + Math.round(rect.height) + 'px' }));
            }
        });
        copy.querySelectorAll('script, template, style, iframe, noscript, [x-cloak], .fi-modal, [role="dialog"], .sfk-fr-page, .sfk-search-fix').forEach((node) => node.remove());
        copy.querySelectorAll('tbody').forEach((body) => [...body.rows].slice(FRAME_ROWS).forEach((row) => row.remove()));
        for (const node of dataTexts(copy)) {
            const bar = document.createElement('span');
            bar.className = 'sfk-fr-d';
            node.replaceWith(bar);
            bar.append(node);
        }
        copy.querySelectorAll('input, textarea, select').forEach((field) => {
            field.removeAttribute('value');
            field.removeAttribute('placeholder');
            field.removeAttribute('checked');
            if (field instanceof HTMLTextAreaElement) field.textContent = '';
            field.classList.add('sfk-fr-field');
        });
        for (const node of [copy, ...copy.querySelectorAll('*')]) {
            for (const attribute of [...node.attributes]) {
                if (STRIP.test(attribute.name)) node.removeAttribute(attribute.name);
            }
        }
        const html = copy.outerHTML;
        const entry = JSON.stringify({ styles: pageStyles(), html });
        frames.delete(key);
        frames.set(key, entry);
        while (frames.size > FRAME_KEEP) frames.delete(frames.keys().next().value);
        try {
            if (html.length <= FRAME_STORE_MAX) sessionStorage.setItem(FRAME_STORE + key, entry);
        } catch (e) {
            // storage full: the memory copy is enough for this tab
        }
    };
    const frameOf = (url) => {
        const key = frameKey(url);
        if (!key) return null;
        let entry = frames.get(key) ?? null;
        try {
            entry ??= sessionStorage.getItem(FRAME_STORE + key);
            const frame = entry === null ? null : JSON.parse(entry);
            const here = new Set(pageStyles());
            return frame && typeof frame.html === 'string' && Array.isArray(frame.styles) && frame.styles.every((path) => here.has(path)) ? frame.html : null;
        } catch (e) {
            return null; // storage blocked, or a frame stored before 2026-12-18 (plain HTML): the skeleton instead
        }
    };
    let frameTimer = null;
    const scheduleFrame = (delay = 900) => {
        clearTimeout(frameTimer);
        frameTimer = setTimeout(() => {
            const run = () => { try { takeFrame(); } catch (e) { /* a frame is only a help */ } };
            if ('requestIdleCallback' in window) window.requestIdleCallback(run, { timeout: 2500 }); else run();
        }, delay);
    };

    // ---- page change: the frame of the next screen over the content (the sidebar and top bar stay) ----
    let framePage = null;
    let navLine = null;
    const showNavLine = () => {
        if (navLine?.isConnected) return;
        navLine = el('div', { class: 'sfk-nav-line', role: 'progressbar', 'aria-label': '画面を読み込み中' });
        document.body.append(navLine);
    };
    const showPageFrame = (url) => {
        hidePageFrame(false);
        showNavLine();
        const area = contentArea();
        const rect = area.getBoundingClientRect();
        const html = frameOf(url);
        const page = el('div', { class: 'sfk-fr-page' + (html ? '' : ' is-drawn'), 'aria-hidden': 'true' });
        page.inert = true;
        if (html) page.innerHTML = html; else page.append(skeletonOf(shapeOf(url)));
        page.style.left = Math.max(0, rect.left) + 'px';
        page.style.top = Math.max(0, rect.top) + 'px';
        page.style.width = (rect.width || window.innerWidth) + 'px';
        document.body.append(page);
        framePage = page;
    };
    const hidePageFrame = (all = true) => {
        framePage?.remove();
        framePage = null;
        document.querySelectorAll('.sfk-fr-page').forEach((node) => node.remove());
        if (all) {
            navLine?.remove();
            navLine = null;
        }
    };

    // ---- inside a screen: its data as bars until the answer is drawn ----
    let blanked = [];
    const blankData = (root) => {
        if (!(root instanceof Element) || root.closest('.fi-modal')) return;
        const height = window.innerHeight;
        const marked = new Set();
        for (const node of dataTexts(root)) {
            const parent = node.parentElement;
            if (!parent || marked.has(parent) || parent.closest('.sfk-fr-on')) continue;
            const box = parent.getBoundingClientRect();
            if (box.bottom < -200 || box.top > height + 200 || box.width === 0) continue;
            marked.add(parent);
            if (getComputedStyle(parent).display === 'inline') {
                parent.classList.add('sfk-fr-on');
                continue;
            }
            // a block (a cell, a figure): the bar where its text is
            const range = document.createRange();
            range.selectNodeContents(node);
            const text = range.getBoundingClientRect();
            parent.style.setProperty('--sfk-fr-x', Math.max(0, Math.round(text.left - box.left)) + 'px');
            parent.style.setProperty('--sfk-fr-w', Math.max(12, Math.round(text.width)) + 'px');
            parent.classList.add('sfk-fr-on', 'is-block');
        }
        blanked.push(...marked);
        if (marked.size > 0) root.setAttribute('aria-busy', 'true');
    };
    const unblankData = () => {
        for (const node of blanked) {
            node.classList.remove('sfk-fr-on', 'is-block');
            node.style.removeProperty('--sfk-fr-x');
            node.style.removeProperty('--sfk-fr-w');
        }
        blanked = [];
        document.querySelectorAll('[wire\\:id][aria-busy="true"]').forEach((node) => node.removeAttribute('aria-busy'));
    };

    // ---- a dialog of the server: its window at once, its content when it arrives ----
    let modalFrame = null;
    let handoff = null;
    const showModalFrame = (title) => {
        hideModalFrame();
        // the real dialog opens without its own fade, so the two never blink
        clearTimeout(handoff);
        document.documentElement.classList.add('sfk-modal-handoff');
        modalFrame = el('div', { class: 'sfk-fr-modal', 'aria-hidden': 'true' }, [
            el('div', { class: 'sfk-fr-modal-window' }, [
                el('div', { class: 'sfk-fr-modal-head', text: title }),
                el('div', { class: 'sfk-fr-modal-body' }, [skBar('86%'), skBar('64%'), skBar('72%')]),
                el('div', { class: 'sfk-fr-modal-foot' }, [skBox('96px'), skBox('96px', 'is-primary')]),
            ]),
        ]);
        document.body.append(modalFrame);
    };
    const hideModalFrame = () => {
        if (!modalFrame) return;
        const frame = modalFrame;
        modalFrame = null;
        requestAnimationFrame(() => requestAnimationFrame(() => frame.remove()));
        handoff = setTimeout(() => document.documentElement.classList.remove('sfk-modal-handoff'), 400);
    };

    /* ---------------------------------------------------------------------------------------- slow network ---- */

    let slow = null;
    /**
     * The panel of a request taking long: its real steps and seconds, and the lighter path.
     * @param {{steps: string[], step: () => number, since: number, actions: Node[], note?: string}} spec
     */
    const showSlow = (spec) => {
        hideSlow();
        const list = el('ol', { class: 'sfk-st-steps' });
        const seconds = el('span', { class: 'sfk-st-seconds' });
        const panel = el('div', { class: 'sfk-st-slow', role: 'status', 'aria-live': 'polite' }, [
            el('strong', { text: '通信に時間がかかっています' }),
            list,
            spec.note ? el('p', { class: 'sfk-st-text', text: spec.note }) : null,
            el('div', { class: 'sfk-st-actions' }, spec.actions),
        ]);
        const draw = () => {
            const current = spec.step();
            list.replaceChildren(...spec.steps.map((label, index) => el('li', { class: index < current ? 'is-done' : (index === current ? 'is-now' : '') }, [
                label, index === current ? seconds : null,
            ])));
            seconds.textContent = '（' + Math.round((Date.now() - spec.since) / 1000) + '秒）';
        };
        draw();
        const timer = setInterval(draw, 1000);
        document.body.append(panel);
        slow = { panel, timer };
        announce('通信に時間がかかっています');
    };
    const hideSlow = () => {
        if (slow !== null) {
            clearInterval(slow.timer);
            slow.panel.remove();
            slow = null;
        }
    };

    /* --------------------------------------------------------------------------------------- navigation ---- */

    let navigation = null;
    document.addEventListener('alpine:navigate', (event) => {
        if (event.defaultPrevented) return;
        const url = event.detail?.url instanceof URL ? event.detail.url : new URL(String(event.detail?.url || location.href), location.href);
        const started = Date.now();
        const state = { step: 0 };
        clearTimeout(navigation?.skeleton);
        clearTimeout(navigation?.slow);
        showPageFrame(url);
        navigation = {
            slow: setTimeout(() => showSlow({
                steps: ['移動を開始しました', 'サーバーで画面を作成中', '画面を表示'],
                step: () => state.step = Math.max(state.step, 1),
                since: started,
                actions: [button('移動を中止する', () => {
                    // a same-page fragment navigation cancels the one running (Livewire has no other way)
                    const here = location.pathname + location.search + '#';
                    window.Alpine?.navigate?.(here);
                    history.replaceState(history.state, '', location.pathname + location.search);
                    endNavigation();
                }, true)],
            }), SLOW_MS),
        };
    });
    const endNavigation = () => {
        if (navigation) {
            clearTimeout(navigation.slow);
            navigation = null;
        }
        hidePageFrame();
        hideSlow();
    };
    document.addEventListener('alpine:navigated', () => { endNavigation(); contact(); validation.tieAll(); drafts.restoreAll(); scheduleFrame(); });
    window.addEventListener('pageshow', endNavigation);

    // ordinary links (no SPA): the skeleton of the next screen while the browser loads it
    document.addEventListener('click', (event) => {
        const link = event.target instanceof Element ? event.target.closest('a[href]') : null;
        if (!link || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || link.target === '_blank'
            || link.hasAttribute('download') || link.hasAttribute('wire:navigate') || link.hasAttribute('wire:navigate.hover') || link.hasAttribute('data-sfk-navigate')) return;
        const url = new URL(link.href, location.href);
        if (url.origin !== location.origin || (url.pathname === location.pathname && url.search === location.search)) return;
        if (/\.(pdf|csv|zip|xlsx?)$/i.test(url.pathname) || url.pathname.startsWith('/documents/')) return;
        // the frame of the next screen at once, while the browser loads it (a download leaves the page: removed again)
        showPageFrame(url);
        setTimeout(() => hidePageFrame(), 15000);
    });

    /* ----------------------------------------------------------------------------------------- validation ---- */

    const validation = {
        /** Ties each error message to its input (aria-invalid, aria-describedby). */
        tieAll(root = document) {
            root.querySelectorAll('[data-validation-error]').forEach((message, index) => {
                const wrapper = message.closest('.fi-fo-field, .fi-fo-field-wrp, [data-field-wrapper]') || message.parentElement;
                const input = wrapper?.querySelector('input:not([type="hidden"]), select, textarea, [contenteditable="true"], button[role="combobox"], [aria-haspopup="listbox"]');
                if (!input) return;
                message.id ||= 'sfk-err-' + Date.now() + '-' + index;
                input.setAttribute('aria-invalid', 'true');
                const ids = new Set((input.getAttribute('aria-describedby') || '').split(/\s+/).filter(Boolean));
                ids.add(message.id);
                input.setAttribute('aria-describedby', [...ids].join(' '));
            });
        },
        /** After a save with errors: the first wrong field gets the focus, and screen readers hear how many. */
        focusFirst(root) {
            const messages = [...root.querySelectorAll('[data-validation-error]')].filter((node) => node.offsetParent !== null);
            if (messages.length === 0) return;
            this.tieAll(root);
            const first = messages[0];
            const wrapper = first.closest('.fi-fo-field, .fi-fo-field-wrp, [data-field-wrapper]') || first.parentElement;
            const input = wrapper?.querySelector('[aria-invalid="true"]');
            first.scrollIntoView({ block: 'center', behavior: 'smooth' });
            if (input instanceof HTMLElement) setTimeout(() => input.focus({ preventScroll: true }), 250);
            announce('入力内容を確認してください（' + messages.length + '件）。' + (first.textContent || '').trim());
        },
    };

    /* --------------------------------------------------------------------------------------------- drafts ---- */

    const draftKey = (user) => DRAFT_PREFIX + user + ':' + location.pathname + location.search;
    const drafts = {
        initial: new WeakMap(),
        /** What of a component is the person's unsaved input: a form's data (and where a quick entry stood). */
        pick(component) {
            const data = component?.ephemeral || component?.$wire?.$data || null;
            if (!data || typeof data !== 'object' || !('data' in data)) return null;
            const picked = { data: data.data };
            if ('open' in data) { picked.open = data.open; picked.screen = data.screen; }
            return picked;
        },
        remember(component) {
            const picked = this.pick(component);
            if (picked) this.initial.set(component, JSON.stringify(picked));
        },
        /** Keeps the input that differs from how the screen opened; true when something was kept. */
        saveAll() {
            const user = config().user;
            if (!user || !window.Livewire) return false;
            const forms = [];
            for (const component of window.Livewire.all()) {
                const picked = this.pick(component);
                if (!picked) continue;
                const now = JSON.stringify(picked);
                if (now !== this.initial.get(component) && !(picked.open === false)) {
                    forms.push({ name: component.name, state: picked });
                }
            }
            // plain forms (取引先ポータル): fields of forms marked data-sfk-draft
            const fields = {};
            document.querySelectorAll('form[data-sfk-draft] textarea[name], form[data-sfk-draft] input[name]:not([type=password]):not([type=hidden]):not([type=file])').forEach((input) => {
                if (input.value !== input.defaultValue) fields[input.name] = input.value;
            });
            if (forms.length === 0 && Object.keys(fields).length === 0) return false;
            try {
                localStorage.setItem(draftKey(user), JSON.stringify({ at: Date.now(), forms, fields }));
                return true;
            } catch (e) {
                return false;
            }
        },
        /** After the next sign-in, on the same screen: the kept input comes back (元に戻さない undoes it). */
        restoreAll() {
            const user = config().user;
            if (!user) return;
            let draft = null;
            try { draft = JSON.parse(localStorage.getItem(draftKey(user)) || 'null'); } catch (e) { draft = null; }
            if (!draft) return;
            localStorage.removeItem(draftKey(user));
            if (Date.now() - draft.at > DRAFT_MAX_AGE_MS) return;
            const undo = [];
            for (const form of draft.forms || []) {
                const component = window.Livewire?.all?.().find((c) => c.name === form.name);
                if (!component) continue;
                const before = this.pick(component);
                component.$wire.$set('data', form.state.data);
                if (form.state.open) {
                    component.$wire.$set('screen', form.state.screen);
                    component.$wire.$set('open', true);
                }
                undo.push(() => { component.$wire.$set('data', before.data); if (form.state.open) component.$wire.$set('open', before.open); });
            }
            for (const [name, value] of Object.entries(draft.fields || {})) {
                const input = document.querySelector('form[data-sfk-draft] [name="' + CSS.escape(name) + '"]');
                if (input) {
                    const before = input.value;
                    input.value = value;
                    input.dispatchEvent(new Event('input', { bubbles: true }));
                    undo.push(() => { input.value = before; input.dispatchEvent(new Event('input', { bubbles: true })); });
                }
            }
            if (undo.length === 0) return;
            showBar('success', '保存されていなかった入力を元に戻しました', dayClock(new Date(draft.at)) + ' 時点の内容です。確認してから保存してください。', [
                button('元に戻さない', () => { undo.forEach((fn) => fn()); hideBar(); announce('入力を元に戻す前の状態にしました'); }),
                button('閉じる', hideBar, true),
            ]);
            announce('保存されていなかった入力を元に戻しました');
        },
        /** ログアウト: nothing of the person stays in the browser. */
        clearAll() {
            try {
                Object.keys(localStorage).filter((key) => key.startsWith(DRAFT_PREFIX)).forEach((key) => localStorage.removeItem(key));
            } catch (e) { /* private mode */ }
        },
    };
    document.addEventListener('submit', (event) => {
        const action = event.target instanceof HTMLFormElement ? event.target.getAttribute('action') || '' : '';
        if (/\/logout$/.test(action)) drafts.clearAll();
    }, true);

    /* -------------------------------------------------------------------------------------------- session ---- */

    const session = {
        timer: null,
        warned: false,
        done: false,
        reset() {
            this.warned = false;
            clearTimeout(this.timer);
            const minutes = Number(config().lifetime || 0);
            if (!minutes || this.done) return;
            const left = lastContact + minutes * 60000 - Date.now();
            this.timer = setTimeout(() => this.tick(), Math.max(1000, Math.min(left - WARN_BEFORE_MS, 60000)));
            if (dialog?.dataset.session === 'warn') closeDialog();
        },
        tick() {
            const minutes = Number(config().lifetime || 0);
            const left = lastContact + minutes * 60000 - Date.now();
            if (left <= 0) {
                this.expired();
                return;
            }
            if (left <= WARN_BEFORE_MS && !this.warned) {
                this.warned = true;
                this.warn();
            }
            this.timer = setTimeout(() => this.tick(), Math.min(Math.max(left - WARN_BEFORE_MS, 1000), 30000));
        },
        warn() {
            const minutes = Number(config().lifetime || 0);
            const text = el('p', { class: 'sfk-st-text' });
            const draw = () => {
                const left = Math.max(0, Math.ceil((lastContact + minutes * 60000 - Date.now()) / 60000));
                text.textContent = '操作がないため、あと約' + left + '分でログインが切れます。延長すると、入力中の内容もそのまま続けられます。';
            };
            draw();
            const interval = setInterval(() => { if (!text.isConnected) clearInterval(interval); else draw(); }, 15000);
            const extend = button('ログインを延長する', async () => {
                extend.disabled = true;
                try {
                    const response = await fetch(config().keepAlive, { method: 'POST', headers: { 'X-CSRF-TOKEN': csrf(), Accept: 'application/json' }, credentials: 'same-origin' });
                    if (response.status === 419 || response.status === 401) {
                        this.expired();
                        return;
                    }
                    if (!response.ok) throw new Error(String(response.status));
                    contact();
                    closeDialog();
                    showBar('success', 'ログインを延長しました', 'このまま作業を続けられます。');
                    setTimeout(hideBar, 3000);
                } catch (e) {
                    extend.disabled = false;
                    text.textContent = '延長できませんでした。接続を確認して、もう一度押してください。';
                }
            }, true);
            const opened = showDialog({ tag: 'ログイン', tone: 'info', title: 'まもなくログインが切れます', extra: text, actions: [extend, button('閉じる', closeDialog)] });
            opened.dataset.session = 'warn';
            announce('まもなくログインが切れます');
        },
        /** The session is gone: keep the input, then sign in again on the same screen. */
        expired() {
            if (this.done) return;
            this.done = true;
            clearTimeout(this.timer);
            const kept = drafts.saveAll();
            const opened = showDialog({
                tag: 'ログイン', tone: 'info', title: 'ログインの有効期限が切れました',
                cause: '一定時間操作がなかったため、安全のためにログインが切れました。',
                fix: kept
                    ? '入力中の内容はこのブラウザに保存しました。ログインし直すと、この画面に戻って入力内容が元に戻ります。'
                    : 'ログインし直すと、この画面に戻ります。',
                actions: [button('ログインし直す', () => location.reload(), true)],
                closable: false,
            });
            opened.dataset.session = 'expired';
            announce('ログインの有効期限が切れました');
        },
    };

    /* ------------------------------------------------------------------------------------------- Livewire ---- */

    const callsOf = (request) => [...(request.messages || [])].flatMap((message) => (message.getActions?.() || []).map((action) => ({
        component: message.component, name: action.name, params: action.params || [], origin: action.origin?.el || null,
    })));
    const isRead = (calls) => calls.every((call) => READS.test(call.name));

    document.addEventListener('livewire:init', () => {
        const Livewire = window.Livewire;
        Livewire.hook('component.init', ({ component }) => drafts.remember(component));

        // the frame at once, the data after (see "loading: the frame at once"): only for what the user started
        let pending = 0;
        let settle = null;
        Livewire.interceptMessage(({ message, onFinish }) => {
            if (!navigator.onLine) return;
            const names = (message.getActions?.() || []).map((action) => action.name);
            const pressed = Date.now() - lastPressedAt < USER_ACTION_MS ? lastPressed : null;
            const typed = Date.now() - lastTypedAt < USER_ACTION_MS;
            const root = message.component?.el;
            if (pressed === null && !typed) return;
            if (names.includes('mountAction') && pressed !== null && !pressed.closest('.fi-modal, [data-sfk-direct]')) {
                const title = (pressed.getAttribute('aria-label') || pressed.textContent || '').replace(/\s+/g, ' ').trim();
                showModalFrame(title.length > 0 && title.length <= 40 ? title : '読み込み中');
            } else if (!names.some((name) => QUIET_CALLS.test(name))
                && (typed || pressed.closest('.fi-ta-header-toolbar, .fi-ta-header-cell, thead, .fi-pagination, .sfk-app-tabs, .sfk-list-tools, .sfk-filter-dialog, .sfk-search-fix, .fi-dropdown-panel, .sfk-dash-header, .fi-tabs, [data-sfk-refreshes]'))
                && !pressed?.closest('.fi-modal')) {
                clearTimeout(settle);
                blankData(root);
                showNavLine();
            }
            pending++;
            onFinish(() => {
                pending = Math.max(0, pending - 1);
                clearTimeout(settle);
                // the answer may bring more requests (cards that follow a filter): wait until all are drawn
                settle = setTimeout(() => {
                    if (pending > 0) return;
                    unblankData();
                    hideModalFrame();
                    if (navigation === null) hidePageFrame();
                }, 40);
            });
        });
        Livewire.hook('request', ({ succeed }) => succeed(() => scheduleFrame(1500)));

        // offline: a read is dropped (it comes back with the pulse), a write is held for もう一度送信
        Livewire.interceptMessage(({ message, cancel }) => {
            if (navigator.onLine) return;
            const calls = (message.getActions?.() || []).map((action) => ({ component: message.component, name: action.name, params: action.params || [] }));
            const writes = calls.filter((call) => !READS.test(call.name));
            if (writes.length > 0) {
                held.push(...writes);
                showOffline();
                announce('オフラインのため送信していません。接続が戻ったら、もう一度送信できます');
            }
            cancel();
        });

        Livewire.interceptRequest(({ request, onSend, onResponse, onError, onFailure, onSuccess, onFinish }) => {
            const calls = callsOf(request);
            const read = isRead(calls);
            const started = Date.now();
            const state = { step: 0, busy: null, timers: [] };
            const pressed = Date.now() - lastPressedAt < 1500 ? lastPressed : null;
            const origin = calls.find((call) => call.origin)?.origin || pressed;

            onSend(() => {
                state.timers.push(setTimeout(() => {
                    // lists show their skeleton rows themselves (core::filament.app-filter-script)
                    if (!read || (origin && !origin.closest('.fi-ta'))) state.busy = markBusy(origin);
                }, BUSY_MS));
                state.timers.push(setTimeout(() => {
                    const list = calls.find((call) => typeof call.component?.$wire?.setPageSize === 'function');
                    const actions = read
                        ? [button('中止する', () => { request.cancel(); hideSlow(); announce('中止しました'); }, true),
                            list ? button('表示件数を20件にして軽くする', () => { request.cancel(); hideSlow(); list.component.$wire.$call('setPageSize', 20); }) : null].filter(Boolean)
                        : [button('バックグラウンドで続ける', () => { hideSlow(); unmarkBusy(state.busy); announce('処理は続いています。終わるとお知らせします'); state.background = true; }, true)];
                    showSlow({
                        steps: ['送信しました', 'サーバーで処理中', '結果を受信'],
                        step: () => state.step = Math.max(state.step, 1),
                        since: started,
                        note: read ? null : '処理はサーバーで続いています。中止すると、保存されたかどうか分からなくなるため、このままお待ちください。',
                        actions,
                    });
                }, SLOW_MS));
            });
            onResponse(() => { state.step = 2; });
            onSuccess(() => {
                contact();
                if (state.background) {
                    showBar('success', 'バックグラウンドの処理が終わりました', '結果は画面に反映されています。');
                    setTimeout(hideBar, 4000);
                }
            });
            onError(({ response, body, preventDefault }) => {
                preventDefault();
                if (response.status === 419 || response.status === 401) {
                    session.expired();
                    return;
                }
                const writes = calls.filter((call) => !READS.test(call.name));
                showFailure(failureOf(response.status, body, response), () => {
                    for (const call of (writes.length > 0 ? writes : calls)) call.component?.$wire?.$call?.(call.name, ...call.params);
                });
            });
            onFailure(() => {
                const writes = calls.filter((call) => !READS.test(call.name));
                if (!navigator.onLine) {
                    held.push(...writes);
                    showOffline();
                    return;
                }
                if (writes.length === 0 && !pressed) return;
                showFailure(KINDS.network, () => {
                    for (const call of (writes.length > 0 ? writes : calls)) call.component?.$wire?.$call?.(call.name, ...call.params);
                });
            });
            onFinish(() => {
                state.timers.forEach(clearTimeout);
                unmarkBusy(state.busy);
                if (!state.background) hideSlow();
                if (!read) {
                    requestAnimationFrame(() => {
                        for (const call of calls) {
                            if (call.component?.el) validation.focusFirst(call.component.el);
                        }
                    });
                }
            });
        });
    });

    /* ---------------------------------------------------------------- plain pages (取引先ポータル, login) ---- */

    /**
     * fetch() of the pages without Livewire: the same offline, slow, session and error handling.
     * Resolves with the Response when it is ok; otherwise shows the state and rejects.
     */
    const request = async (url, options = {}, { label = null, retry = null } = {}) => {
        if (!navigator.onLine) {
            refuseOffline();
            throw new Error('offline');
        }
        const started = Date.now();
        const controller = new AbortController();
        const state = { step: 0 };
        const write = (options.method || 'GET').toUpperCase() !== 'GET';
        const slowTimer = setTimeout(() => showSlow({
            steps: ['送信しました', 'サーバーで処理中', '結果を受信'],
            step: () => state.step = Math.max(state.step, 1),
            since: started,
            note: write ? '処理はサーバーで続いています。このままお待ちください。' : null,
            actions: write ? [button('バックグラウンドで続ける', hideSlow, true)] : [button('中止する', () => { controller.abort(); hideSlow(); }, true)],
        }), SLOW_MS);
        try {
            const response = await fetch(url, { credentials: 'same-origin', ...options, signal: controller.signal });
            state.step = 2;
            if (response.status === 419 || response.status === 401) {
                session.expired();
                throw new Error('session');
            }
            if (!response.ok) {
                showFailure(failureOf(response.status, await response.clone().text(), response), retry);
                throw new Error(String(response.status));
            }
            contact();
            return response;
        } catch (error) {
            if (error?.name === 'TypeError') {
                if (!navigator.onLine) showOffline();
                else showFailure(KINDS.network, retry);
            }
            throw error;
        } finally {
            clearTimeout(slowTimer);
            hideSlow();
            void label;
        }
    };

    /* --------------------------------------------------------------------------- no results: the typo fix ---- */

    /**
     * The closest piece of one of the values to what was typed (the browser side of Core SearchCorrection): case,
     * 全角 / 半角 and ひらがな / カタカナ ignored, at most about a quarter of the characters different; '' when none.
     */
    const comparable = (text) => [...String(text).toLowerCase()].map((ch) => {
        const code = ch.charCodeAt(0);
        if (code >= 0xff01 && code <= 0xff5e) return String.fromCharCode(code - 0xfee0).toLowerCase();
        if (code >= 0x3041 && code <= 0x3096) return String.fromCharCode(code + 0x60);
        return ch;
    });
    const correct = (typed, values) => {
        const needle = comparable(String(typed).trim());
        const m = needle.length;
        if (m < 2) return '';
        const limit = Math.max(1, Math.floor(m / 4));
        let best = null;
        for (const value of values) {
            const original = [...String(value)];
            const text = comparable(value);
            let distance = Array.from({ length: m + 1 }, (_, i) => i);
            let starts = new Array(m + 1).fill(0);
            for (let j = 1; j <= text.length; j++) {
                const nextDistance = [0];
                const nextStarts = [j];
                for (let i = 1; i <= m; i++) {
                    const substitute = distance[i - 1] + (needle[i - 1] === text[j - 1] ? 0 : 1);
                    const remove = distance[i] + 1;
                    const insert = nextDistance[i - 1] + 1;
                    if (substitute <= remove && substitute <= insert) { nextDistance[i] = substitute; nextStarts[i] = starts[i - 1]; }
                    else if (remove <= insert) { nextDistance[i] = remove; nextStarts[i] = starts[i]; }
                    else { nextDistance[i] = insert; nextStarts[i] = nextStarts[i - 1]; }
                }
                distance = nextDistance;
                starts = nextStarts;
                const length = j - starts[m];
                const better = best === null || distance[m] < best.d || (distance[m] === best.d
                    && (Math.abs(length - m) !== Math.abs(best.length - m) ? Math.abs(length - m) < Math.abs(best.length - m) : length > best.length));
                const edges = text[j - 1].trim() !== '' && (text[starts[m]] ?? '').trim() !== '';
                if (distance[m] > 0 && distance[m] <= limit && edges && better) {
                    best = { d: distance[m], length, text: original.slice(starts[m], j).join('').trim() };
                }
            }
        }
        return best ? best.text : '';
    };

    /* ------------------------------------------------------------------------------------------------ start ---- */

    window.addEventListener('load', () => scheduleFrame(1200));
    const start = () => {
        if (!navigator.onLine) showOffline();
        session.reset();
        validation.tieAll();
        // plain pages restore at once; Livewire pages once their components exist
        if (window.Livewire && document.querySelector('[wire\\:id]')) {
            document.addEventListener('livewire:initialized', () => setTimeout(() => drafts.restoreAll(), 50), { once: true });
        } else {
            drafts.restoreAll();
        }
        // the offline page for a reload without a connection (no data is kept by it)
        if ('serviceWorker' in navigator && window.isSecureContext && config().serviceWorker) {
            navigator.serviceWorker.register(config().serviceWorker, { scope: '/' }).catch(() => { /* not essential */ });
        }
    };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start, { once: true });
    else start();

    window.sfkStates = { request, showFailure, failureOf, announce, showBar, hideBar, drafts, session, validation, markBusy, unmarkBusy, skeletonOf, correct, askAccess };
})();
