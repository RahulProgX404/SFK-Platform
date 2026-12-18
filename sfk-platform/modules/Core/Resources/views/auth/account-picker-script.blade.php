{{-- The account selector's behaviour (core::auth.account-picker), in Core AccountAssets' cached script (run after the
     page is parsed: defer). Statements end with ";" (Blade). --}}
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

            /*
             * The ログインID is the chosen account's and is not changed here (user 2026-12-18): 「別のアカウント」 chooses
             * another one. Without script the form alone is shown and the ログインID is typed.
             */
            login.readOnly = true;
            login.tabIndex = -1;

            /* a ログインID the password manager filled in */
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
