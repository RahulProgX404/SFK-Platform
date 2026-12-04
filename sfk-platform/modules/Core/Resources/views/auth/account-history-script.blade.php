{{--
    The browser's own account history of the employee login (login.md, 2026-12-03): which accounts were signed in to on
    this browser, how often and when, and which ones the user chose to remember (このアカウントをこの端末に記憶する). It
    orders the account selector (core::auth.account-picker: 記憶したアカウント / よく使うアカウント / 最近使ったアカウント)
    and is never sent as a right — the server checks the password of whatever account is chosen.

    localStorage 「sfk.accounts」, schema version 1:
        { "v": 1, "accounts": [ { "id": "<ログインID>", "last": <ms of the last sign-in>, "count": <sign-ins>, "pinned": <bool> } ] }
    at most 10 accounts (remembered first, then the latest). Never a password, a session id or a token. A sign-in is
    counted only after it succeeded: the form leaves 「sfk.login.pending」 in sessionStorage (ログインID + the remember
    choice), the server answers a success with the short cookie 「sfk_login」 (Core LoginHint), and the next page — the
    portal, a dashboard (part of theme.js) or the password change — reads and deletes it here. Without storage (private
    mode, blocked) the selector simply lists the accounts. Statements end with ";" (Blade).
--}}
<script>
    (() => {
        if (window.sfkAccountHistory) {
            window.sfkAccountHistory.commit();
            return;
        }

        const KEY = 'sfk.accounts';
        const PENDING = 'sfk.login.pending';
        const COOKIE = 'sfk_login';
        const VERSION = 1;
        const MAX = 10;
        const DAY = 86400000;

        const storage = (() => {
            try {
                const store = window.localStorage;
                store.setItem('sfk.probe', '1');
                store.removeItem('sfk.probe');
                return store;
            } catch (error) {
                return null;
            }
        })();

        const validId = (id) => typeof id === 'string' && id !== '' && id.length <= 64 && !/[@\s]/.test(id);

        /* what is stored, checked: a hand-edited entry is dropped or clamped, never trusted */
        const read = () => {
            if (!storage) {
                return [];
            }
            try {
                const data = JSON.parse(storage.getItem(KEY) || 'null');
                if (!data || data.v !== VERSION || !Array.isArray(data.accounts)) {
                    return [];
                }
                const seen = new Set();
                return data.accounts
                    .filter((entry) => entry && validId(entry.id) && !seen.has(entry.id) && seen.add(entry.id))
                    .map((entry) => ({
                        id: entry.id,
                        last: Math.max(0, Math.min(Date.now(), Number(entry.last) || 0)),
                        count: Math.max(0, Math.min(100000, Math.floor(Number(entry.count) || 0))),
                        pinned: entry.pinned === true,
                    }));
            } catch (error) {
                return [];
            }
        };

        const write = (accounts) => {
            if (!storage) {
                return;
            }
            accounts.sort((a, b) => (Number(b.pinned) - Number(a.pinned)) || (b.last - a.last));
            try {
                storage.setItem(KEY, JSON.stringify({ v: VERSION, accounts: accounts.slice(0, MAX) }));
            } catch (error) {
                /* full or blocked: the history is only a convenience */
            }
        };

        /*
         * The ranking (deterministic): remembered +100; signed in within 24 hours +40, 7 days +25, 30 days +10; +5 per
         * sign-in up to +25. Ties: the latest sign-in, then the ログインID.
         */
        const score = (entry, now) => {
            const age = now - entry.last;
            return (entry.pinned ? 100 : 0)
                + (age < DAY ? 40 : age < 7 * DAY ? 25 : age < 30 * DAY ? 10 : 0)
                + Math.min(25, entry.count * 5);
        };

        const api = {
            available: storage !== null,
            list() {
                const now = Date.now();
                return read()
                    .map((entry) => ({ ...entry, score: score(entry, now) }))
                    .sort((a, b) => (b.score - a.score) || (b.last - a.last) || (a.id < b.id ? -1 : a.id > b.id ? 1 : 0));
            },
            isPinned(id) {
                return read().some((entry) => entry.id === id && entry.pinned);
            },
            remove(id) {
                write(read().filter((entry) => entry.id !== id));
            },
            /* keeps only the accounts that may still sign in (the server's answer) */
            retain(ids) {
                const keep = new Set(ids);
                const accounts = read();
                if (accounts.some((entry) => !keep.has(entry.id))) {
                    write(accounts.filter((entry) => keep.has(entry.id)));
                }
            },
            clear() {
                try {
                    storage?.removeItem(KEY);
                } catch (error) {
                    /* blocked */
                }
            },
            /* the form is being sent: what to count if the server says it succeeded */
            pending(id, remember) {
                try {
                    window.sessionStorage.setItem(PENDING, JSON.stringify({ id: String(id).toLowerCase(), remember: remember === true }));
                } catch (error) {
                    /* blocked */
                }
            },
            /* a sign-in that succeeded (the server's cookie): count it once */
            commit() {
                const match = document.cookie.match(/(?:^|;\s*)sfk_login=([^;]*)/);
                if (!match) {
                    return;
                }
                document.cookie = COOKIE + '=; Max-Age=0; path=/; SameSite=Lax' + (location.protocol === 'https:' ? '; Secure' : '');

                let id = '';
                try {
                    id = decodeURIComponent(match[1]).toLowerCase();
                } catch (error) {
                    return;
                }
                let pending = null;
                try {
                    pending = JSON.parse(window.sessionStorage.getItem(PENDING) || 'null');
                    window.sessionStorage.removeItem(PENDING);
                } catch (error) {
                    /* blocked */
                }
                if (!validId(id)) {
                    return;
                }

                const accounts = read();
                let entry = accounts.find((candidate) => candidate.id === id);
                if (!entry) {
                    entry = { id, last: 0, count: 0, pinned: false };
                    accounts.push(entry);
                }
                entry.last = Date.now();
                entry.count += 1;
                if (pending && pending.id === id) {
                    entry.pinned = pending.remember === true;
                }
                write(accounts);
            },
        };

        window.sfkAccountHistory = api;
        api.commit();
    })();
</script>
