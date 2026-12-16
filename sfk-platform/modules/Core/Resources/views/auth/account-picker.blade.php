{{--
    The employee login in two steps (login.md 2026-12-03; simplified the same day: "a very normal user can login in just a
    sec"), on the login page and in アカウントの切り替え:

    1. アカウントを選択 — big name buttons: first the accounts this browser used (its own history,
       core::auth.account-history-script, best first: remembered, then recent / frequent), then 他のアカウント (search by
       氏名, ふりがな / フリガナ, romaji, 社員番号 / 作業員コード or ログインID — GET /login/accounts, Core LoginDirectory:
       debounced, the older request cancelled, 30 at a time). Without a history the search box opens at once, but no
       name is shown — nor asked from the server — until something is typed (user 2026-12-10: a browser that never
       signed in does not see the list of users).
    2. パスワード — the chosen person, the password field (focused) and one big ログイン button; 別のアカウント goes back.
       A browser that remembered exactly one account opens here directly.

    The form is a plain one the browser's password manager knows: ログインID (autocomplete="username", filled by the
    choice; a value the password manager fills chooses that account) and パスワード (current-password). It sends nothing
    else of the selector; 「この端末に記憶する」 is kept by the browser only. Without script the form alone is shown and the
    ログインID is typed. Data from the server is put into the page as text (textContent), never as HTML. Statements end
    with ";" (Blade).
--}}
@php
    // included with: action (form URL), current (ログインID of the signed-in user, left out of the list), currentName
    // (shown under the heading), heading, submit (label), embedded (inside the アカウントの切り替え dialog), cancel,
    // kept (ログインIDs this device keeps signed in: アカウントの切り替え switches to them with one tap, DeviceAccounts)
    $current ??= '';
    $currentName ??= '';
    $heading ??= 'アカウントを選択';
    $submit ??= 'ログイン';
    $embedded ??= false;
    $cancel ??= false;
    $kept ??= [];
    $oldLogin = (string) old('login', '');
    $loginError = $errors->first('login');
    $passwordError = $errors->first('password');
@endphp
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
    .sfk-acct-id input:hover, .sfk-acct-id input:focus { border-color: var(--kt-border); background: #fff; outline: none; color: var(--sfk-ink); }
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
</style>

<div class="sfk-acct" data-sfk-account-picker data-step="{{ $oldLogin !== '' ? 'password' : 'pick' }}"
     data-endpoint="{{ route('login.accounts') }}" data-current="{{ $current }}" data-old="{{ $oldLogin }}" data-kept="{{ implode(',', $kept) }}">
    {{-- 1. アカウントを選択 --}}
    <section class="sfk-acct-pick" data-role="pick" aria-labelledby="sfk-acct-pick-title">
        <h2 class="sfk-acct-title" id="sfk-acct-pick-title">{{ $heading }}</h2>
        @if ($currentName !== '')
            <p class="sfk-acct-current">現在のアカウント：{{ $currentName }}</p>
        @endif

        <div class="sfk-acct-tiles" data-role="tiles" aria-live="polite"></div>
        <button type="button" class="sfk-acct-other" data-role="other" hidden>他のアカウント</button>

        <div class="sfk-acct-browse" data-role="browse">
            <div class="sfk-acct-search">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M9 3.5a5.5 5.5 0 1 0 0 11 5.5 5.5 0 0 0 0-11ZM2 9a7 7 0 1 1 12.452 4.391l3.328 3.329a.75.75 0 1 1-1.06 1.06l-3.329-3.328A7 7 0 0 1 2 9Z" clip-rule="evenodd" /></svg>
                <input class="kt-input" type="search" data-role="search" placeholder="名前・ふりがな・IDで検索" aria-label="アカウントを検索"
                       autocomplete="off" autocapitalize="off" spellcheck="false" enterkeyhint="search" maxlength="64">
            </div>
            <div class="sfk-acct-list" data-role="list" aria-live="polite" aria-busy="true" style="margin-top: 10px">
                <div class="sfk-acct-status">読み込み中…</div>
            </div>
            <div class="sfk-acct-links" style="margin-top: 6px">
                <button type="button" class="sfk-acct-link" data-role="more" hidden>さらに表示</button>
            </div>
        </div>

        <div class="sfk-acct-links">
            <button type="button" class="sfk-acct-link is-quiet" data-role="clear" hidden>この端末の履歴を消去</button>
            @if ($cancel)
                <button type="button" class="sfk-acct-link is-quiet" data-role="cancel">キャンセル</button>
            @endif
        </div>
    </section>

    {{-- 2. パスワード --}}
    <form method="POST" action="{{ $action }}" class="sfk-acct-form" data-role="form" novalidate>
        @csrf
        @if ($embedded)
            <input type="hidden" name="embed" value="1">
        @endif

        <button type="button" class="sfk-acct-back" data-role="back" hidden>
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M11.78 5.22a.75.75 0 0 1 0 1.06L8.06 10l3.72 3.72a.75.75 0 1 1-1.06 1.06l-4.25-4.25a.75.75 0 0 1 0-1.06l4.25-4.25a.75.75 0 0 1 1.06 0Z" clip-rule="evenodd" /></svg>
            別のアカウント
        </button>

        <div class="sfk-acct-who" data-role="who">
            <span class="sfk-acct-avatar" data-role="card-avatar" aria-hidden="true">?</span>
            <span class="sfk-acct-name" data-role="card-name"></span>
            {{-- the user name of the password manager: the chosen account's ログインID --}}
            <label class="sfk-acct-id">
                ログインID
                <input id="sfk-login-id" name="login" type="text" data-role="login" value="{{ $oldLogin }}"
                       autocomplete="username" autocapitalize="off" spellcheck="false" maxlength="64" required
                       @if ($loginError) aria-invalid="true" aria-describedby="sfk-login-error" @endif>
            </label>
        </div>

        <p class="kt-error" id="sfk-login-error" data-role="login-error" role="alert" @if (! $loginError) hidden @endif>{{ $loginError }}</p>

        <div class="sfk-acct-nojs">
            <label for="sfk-login-password" class="sfk-acct-password-label">パスワード</label>
        </div>
        <div class="sfk-acct-password">
            <input class="kt-input" id="sfk-login-password" name="password" type="password" data-role="password"
                   placeholder="パスワード" aria-label="パスワード" autocomplete="current-password" required
                   @if ($passwordError) aria-invalid="true" aria-describedby="sfk-password-error" @endif>
            <button type="button" class="sfk-acct-eye" data-role="eye" aria-label="パスワードを表示" aria-pressed="false" aria-controls="sfk-login-password">
                <svg class="is-hidden" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M10 12.5a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5Z" /><path fill-rule="evenodd" d="M.664 10.59a1.651 1.651 0 0 1 0-1.186A10.004 10.004 0 0 1 10 3c4.257 0 7.893 2.66 9.336 6.41.147.381.146.804 0 1.186A10.004 10.004 0 0 1 10 17c-4.257 0-7.893-2.66-9.336-6.41ZM14 10a4 4 0 1 1-8 0 4 4 0 0 1 8 0Z" clip-rule="evenodd" /></svg>
                <svg class="is-shown" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M3.28 2.22a.75.75 0 0 0-1.06 1.06l14.5 14.5a.75.75 0 1 0 1.06-1.06l-1.745-1.745a10.029 10.029 0 0 0 3.3-4.38 1.651 1.651 0 0 0 0-1.185A10.004 10.004 0 0 0 9.999 3a9.956 9.956 0 0 0-4.744 1.194L3.28 2.22ZM7.752 6.69l1.092 1.092a2.5 2.5 0 0 1 3.374 3.373l1.091 1.092a4 4 0 0 0-5.557-5.557Z" clip-rule="evenodd" /><path d="m10.748 13.93 2.523 2.523a9.987 9.987 0 0 1-3.27.547c-4.258 0-7.894-2.66-9.337-6.41a1.651 1.651 0 0 1 0-1.186A10.007 10.007 0 0 1 2.839 6.02L6.07 9.252a4 4 0 0 0 4.678 4.678Z" /></svg>
            </button>
        </div>
        @if ($passwordError)
            <p class="kt-error" id="sfk-password-error" role="alert">{{ $passwordError }}</p>
        @endif

        <button type="submit" class="kt-button">{{ $submit }}</button>

        <div class="sfk-acct-checks">
            <label class="sfk-acct-check" data-role="remember-label">
                <input type="checkbox" class="sfk-ui-check" data-role="remember" checked>
                この端末に記憶する
            </label>
            <label class="sfk-acct-check">
                <input type="checkbox" class="sfk-ui-check" name="remember" value="1" @checked(old('remember'))>
                ログインしたままにする
            </label>
        </div>

        @if ($cancel)
            <div class="sfk-acct-links">
                <button type="button" class="sfk-acct-link is-quiet" data-role="cancel">キャンセル</button>
            </div>
        @endif
    </form>
</div>

<script>
    (() => {
        const MAX_TILES = 6;
        const DEBOUNCE = 200;

        const hiragana = (text) => text.replace(/[ァ-ヶ]/g, (c) => String.fromCharCode(c.charCodeAt(0) - 0x60));
        const comparable = (text) => hiragana(String(text).toLowerCase());

        /* the text with the searched words marked (<mark>), built as nodes: the data is never read as HTML */
        const highlighted = (text, query) => {
            const fragment = document.createDocumentFragment();
            const words = comparable(query).split(/\s+/).filter(Boolean);
            const folded = comparable(text);
            const marked = new Array(text.length).fill(false);
            if (folded.length === text.length) {
                for (const word of words) {
                    let at = folded.indexOf(word);
                    while (at !== -1) {
                        marked.fill(true, at, at + word.length);
                        at = folded.indexOf(word, at + word.length);
                    }
                }
            }
            let start = 0;
            for (let i = 1; i <= text.length; i++) {
                if (i === text.length || marked[i] !== marked[start]) {
                    const part = text.slice(start, i);
                    if (marked[start]) {
                        const mark = document.createElement('mark');
                        mark.textContent = part;
                        fragment.append(mark);
                    } else {
                        fragment.append(part);
                    }
                    start = i;
                }
            }
            return fragment;
        };

        const initial = (name) => (Array.from(String(name).trim())[0] || '?').toUpperCase();

        /* ふりがな, 社員番号 / 作業員コード, ログインID — each once (the ID of many employees is their 作業員コード) */
        const details = (account, withKana) => [...new Set([withKana ? account.kana : '', account.code, account.id].filter(Boolean))];

        const init = (root) => {
            if (root.dataset.sfkReady === '1') {
                return;
            }
            root.dataset.sfkReady = '1';

            const history = window.sfkAccountHistory || null;
            const role = (name) => root.querySelector('[data-role="' + name + '"]');
            const tiles = role('tiles');
            const other = role('other');
            const browse = role('browse');
            const search = role('search');
            const list = role('list');
            const more = role('more');
            const clear = role('clear');
            const form = role('form');
            const back = role('back');
            const login = role('login');
            const loginError = role('login-error');
            const password = role('password');
            const remember = role('remember');
            const eye = role('eye');
            const current = root.dataset.current || '';
            /* kept signed in on this device (checked by the server): one tap switches, no password */
            const kept = new Set((root.dataset.kept || '').split(',').filter(Boolean));
            const endpoint = root.dataset.endpoint;

            const accounts = new Map();
            const state = { query: '', known: [], results: [], next: null, loaded: false, failed: false, browsing: false, controller: null, timer: null };

            if (!history || !history.available) {
                role('remember-label').hidden = true;
            }

            const historyIds = () => [...new Set([...(history ? history.list().map((entry) => entry.id) : []), ...kept])].filter((id) => id !== current);

            const showError = (message) => {
                loginError.textContent = message;
                loginError.hidden = message === '';
                if (message) {
                    login.setAttribute('aria-invalid', 'true');
                } else {
                    login.removeAttribute('aria-invalid');
                }
            };

            /* step 2 shows the account the ログインID names (chosen, or filled in by the password manager) */
            const renderWho = () => {
                const id = login.value.trim().toLowerCase();
                const account = accounts.get(id);
                role('card-avatar').textContent = account ? initial(account.name) : (id ? initial(id) : '?');
                role('card-name').textContent = account ? account.name : id;
                if (history && history.available) {
                    /* remembered accounts stay remembered; a new one is remembered unless the box is cleared */
                    const entry = history.list().find((candidate) => candidate.id === id);
                    remember.checked = entry ? entry.pinned : true;
                }
            };

            const step = (name, focus) => {
                root.dataset.step = name;
                back.hidden = name !== 'password';
                if (focus) {
                    (name === 'password' ? password : (state.browsing || tiles.childElementCount === 0 ? search : tiles.querySelector('button')) || search)?.focus();
                }
            };

            const select = (account) => {
                login.value = account.id;
                accounts.set(account.id, account);
                showError('');
                password.value = '';
                renderWho();
                if (kept.has(account.id)) {
                    root.classList.add('is-busy');
                    history?.pending(account.id, true);
                    form.submit();
                    return;
                }
                step('password', true);
            };

            const row = (account, removable) => {
                const wrap = document.createElement('div');
                wrap.className = 'sfk-acct-row';

                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'sfk-acct-item';
                const avatar = document.createElement('span');
                avatar.className = 'sfk-acct-avatar';
                avatar.setAttribute('aria-hidden', 'true');
                avatar.textContent = initial(account.name);
                const text = document.createElement('span');
                text.className = 'sfk-acct-text';
                const name = document.createElement('span');
                name.className = 'sfk-acct-name';
                name.append(highlighted(account.name, state.query));
                const sub = document.createElement('span');
                sub.className = 'sfk-acct-sub';
                details(account, true).forEach((part, index) => {
                    if (index > 0) {
                        sub.append(' ・ ');
                    }
                    sub.append(highlighted(part, state.query));
                });
                text.append(name, sub);
                button.append(avatar, text);
                if (kept.has(account.id)) {
                    const badge = document.createElement('span');
                    badge.className = 'sfk-acct-kept';
                    badge.textContent = 'ログイン中';
                    button.append(badge);
                }
                button.addEventListener('click', () => select(account));
                wrap.append(button);

                if (removable) {
                    const remove = document.createElement('button');
                    remove.type = 'button';
                    remove.className = 'sfk-acct-remove';
                    remove.setAttribute('aria-label', account.name + 'を履歴から削除');
                    remove.title = '履歴から削除';
                    remove.textContent = '×';
                    remove.addEventListener('click', () => {
                        history.remove(account.id);
                        render();
                        (tiles.querySelector('button') || search).focus();
                    });
                    wrap.append(remove);
                }

                return wrap;
            };

            const status = (target, text) => {
                const line = document.createElement('div');
                line.className = 'sfk-acct-status';
                line.textContent = text;
                target.append(line);
            };

            /* the accounts this browser used, best first (remembered, recent, frequent — the history's ranking) */
            const usedAccounts = () => {
                const order = new Map(historyIds().map((id, index) => [id, index]));
                return state.known
                    .filter((account) => account.id !== current && order.has(account.id))
                    .sort((a, b) => order.get(a.id) - order.get(b.id));
            };

            const render = () => {
                const used = state.loaded ? usedAccounts() : [];
                const hasHistory = state.loaded ? used.length > 0 : historyIds().length > 0;
                tiles.replaceChildren(...used.slice(0, MAX_TILES).map((account) => row(account, true)));
                if (!state.loaded && hasHistory) {
                    status(tiles, '読み込み中…');
                }
                tiles.hidden = !hasHistory || state.query !== '';
                /* with a history the search waits behind 他のアカウント; without one it is open at once */
                const browsing = state.browsing || !hasHistory || state.query !== '';
                browse.hidden = !browsing;
                other.hidden = browsing || !state.loaded;
                clear.hidden = !(history && history.list().length > 0) || state.query !== '';

                list.replaceChildren();
                list.setAttribute('aria-busy', state.loaded ? 'false' : 'true');
                if (state.failed) {
                    status(list, 'アカウントを読み込めませんでした');
                    browse.hidden = false;
                    return;
                }
                if (!state.loaded) {
                    status(list, '読み込み中…');
                    return;
                }

                /* a browser that never signed in (no history, nothing remembered) sees names only for what is typed */
                if (!hasHistory && state.query === '') {
                    more.hidden = true;
                    return;
                }

                const shown = new Set(state.query ? [] : used.slice(0, MAX_TILES).map((account) => account.id));
                const matches = [...(state.query ? used : used.slice(MAX_TILES)), ...state.results]
                    .filter((account) => account.id !== current && !shown.has(account.id));
                matches.forEach((account) => list.append(row(account, false)));
                if (matches.length === 0) {
                    status(list, state.query ? '「' + state.query + '」に該当するアカウントはありません。氏名・フリガナ・社員番号の一部で検索してください。' : 'このブラウザで使ったアカウントはまだありません。上の欄に氏名・ログインID・社員番号を入力して探してください。');
                }
                more.hidden = state.next === null;
            };

            const load = (append) => {
                state.controller?.abort();
                const controller = new AbortController();
                state.controller = controller;

                const params = new URLSearchParams({ q: state.query, offset: String(append ? state.next : 0) });
                /* the account of a failed attempt first (it stays chosen), then this browser's history */
                const old = login.value.trim().toLowerCase();
                const known = [...(old ? [old] : []), ...historyIds().filter((id) => id !== old)].slice(0, 10);
                if (known.length) {
                    params.set('known', known.join(','));
                }
                /* nothing typed and no history: there is nothing to show, so nothing is asked */
                if (state.query === '' && known.length === 0) {
                    Object.assign(state, { known: [], results: [], next: null, loaded: true, failed: false });
                    render();
                    return;
                }

                fetch(endpoint + '?' + params.toString(), {
                    headers: { Accept: 'application/json' },
                    credentials: 'same-origin',
                    signal: controller.signal,
                })
                    .then((response) => (response.ok ? response.json() : Promise.reject(new Error(String(response.status)))))
                    .then((data) => {
                        [...data.known, ...data.results].forEach((account) => accounts.set(account.id, account));
                        if (!append) {
                            state.known = data.known;
                            state.results = data.results;
                            if (state.query === '' && history) {
                                /* accounts that can no longer sign in leave this browser's history */
                                history.retain([...data.known.map((account) => account.id), current]);
                                /* the account opened directly is gone: back to the choice */
                                const id = login.value.trim().toLowerCase();
                                if (root.dataset.step === 'password' && id && !accounts.has(id) && !root.dataset.old) {
                                    login.value = '';
                                    step('pick', true);
                                }
                            }
                        } else {
                            state.results = state.results.concat(data.results);
                        }
                        const first = !state.loaded;
                        state.next = data.next;
                        state.loaded = true;
                        state.failed = false;
                        render();
                        renderWho();
                        /* the names arrived: the first one takes the keyboard (as the search did before) */
                        if (first && root.dataset.step === 'pick' && root.offsetParent !== null && !root.contains(document.activeElement) && window.matchMedia('(pointer: fine)').matches) {
                            step('pick', true);
                        }
                    })
                    .catch((error) => {
                        if (error.name !== 'AbortError') {
                            state.failed = true;
                            render();
                        }
                    });
            };

            const searchNow = () => {
                clearTimeout(state.timer);
                const query = search.value.trim().slice(0, 64);
                if (query !== state.query) {
                    state.query = query;
                    load(false);
                    return true;
                }
                return false;
            };

            search.addEventListener('input', () => {
                clearTimeout(state.timer);
                state.timer = setTimeout(searchNow, DEBOUNCE);
            });

            /* keyboard: ↓ / ↑ through the names, Enter picks, Esc clears the search */
            const items = () => Array.from(root.querySelectorAll('.sfk-acct-pick .sfk-acct-item')).filter((item) => item.offsetParent !== null);
            search.addEventListener('keydown', (event) => {
                if (event.key === 'ArrowDown') {
                    event.preventDefault();
                    items().find((item) => list.contains(item))?.focus();
                } else if (event.key === 'Enter') {
                    event.preventDefault();
                    if (!searchNow()) {
                        list.querySelector('.sfk-acct-item')?.click();
                    }
                } else if (event.key === 'Escape' && search.value !== '') {
                    event.preventDefault();
                    search.value = '';
                    searchNow();
                }
            });
            role('pick').addEventListener('keydown', (event) => {
                const all = items();
                const at = all.indexOf(document.activeElement);
                if (at === -1 || !['ArrowDown', 'ArrowUp'].includes(event.key)) {
                    return;
                }
                event.preventDefault();
                if (event.key === 'ArrowDown') {
                    all[Math.min(all.length - 1, at + 1)].focus();
                } else if (at > 0) {
                    all[at - 1].focus();
                } else if (!browse.hidden) {
                    search.focus();
                }
            });

            other.addEventListener('click', () => {
                state.browsing = true;
                render();
                search.focus();
            });
            more.addEventListener('click', () => load(true));
            clear.addEventListener('click', () => {
                history?.clear();
                state.browsing = true;
                render();
                search.focus();
            });
            back.addEventListener('click', () => {
                showError('');
                password.value = '';
                delete root.dataset.old;
                step('pick', true);
            });

            /* a ログインID the password manager filled in (or typed without the list) */
            ['input', 'change'].forEach((type) => login.addEventListener(type, () => {
                showError('');
                renderWho();
            }));

            eye.addEventListener('click', () => {
                const shown = password.type === 'text';
                password.type = shown ? 'password' : 'text';
                eye.setAttribute('aria-pressed', shown ? 'false' : 'true');
                eye.setAttribute('aria-label', shown ? 'パスワードを表示' : 'パスワードを隠す');
                password.focus();
            });

            form.addEventListener('submit', (event) => {
                const id = login.value.trim();
                if (id === '') {
                    event.preventDefault();
                    showError('アカウントを選択してください。');
                    step('pick', true);
                    return;
                }
                if (password.value === '') {
                    event.preventDefault();
                    password.focus();
                    return;
                }
                password.type = 'password';
                /* counted in the history only when the server says it succeeded (account-history-script) */
                history?.pending(id, remember.checked);
            });

            root.querySelectorAll('[data-role="cancel"]').forEach((button) => button.addEventListener('click', () => {
                window.parent.postMessage({ type: 'sfk-account-switch-close' }, location.origin);
            }));

            /*
             * Where to start: after a failed attempt at the password of that account; when this browser remembered exactly
             * one account (and it is not the signed-in one), straight at its password; else at the choice.
             */
            const remembered = history ? history.list().filter((entry) => entry.pinned && entry.id !== current) : [];
            if (!root.dataset.old && remembered.length === 1 && history.list().filter((entry) => entry.id !== current).length === 1) {
                login.value = remembered[0].id;
            }

            root.classList.add('is-ready');
            renderWho();
            render();
            step(login.value ? 'password' : 'pick', window.matchMedia('(pointer: fine)').matches || login.value !== '');
            load(false);
        };

        document.querySelectorAll('[data-sfk-account-picker]').forEach(init);
    })();
</script>
