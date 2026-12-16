/*
 * 取引先ポータル (/partner): rows that open their record, the pulse (new 通知 and messages without reloading — one cache
 * read every few seconds while the page is in view, PortalPulse) and the message chat. No library; text from the
 * server is always set with textContent.
 */
(() => {
    'use strict';

    const body = document.body;
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';

    /* rows of the lists open their record (links inside keep their own click) */
    document.addEventListener('click', (event) => {
        const row = event.target instanceof Element ? event.target.closest('tr[data-href]') : null;
        if (!row || event.target.closest('a, button, input, label')) return;
        if (event.ctrlKey || event.metaKey) {
            window.open(row.dataset.href, '_blank');
        } else {
            window.location.assign(row.dataset.href);
        }
    });

    /* the user menu closes on a click outside it */
    document.addEventListener('click', (event) => {
        document.querySelectorAll('details.pp-user[open]').forEach((menu) => {
            if (!(event.target instanceof Node) || !menu.contains(event.target)) menu.removeAttribute('open');
        });
    });

    /* 印刷 */
    document.querySelectorAll('[data-print]').forEach((button) => {
        button.addEventListener('click', () => window.print());
    });

    /* a month filter applies at once (forms without the live search below) */
    document.querySelectorAll('[data-autosubmit]').forEach((input) => {
        if (input.form && input.form.matches('[data-live-search]')) return;
        input.addEventListener('change', () => input.form && input.form.requestSubmit());
    });

    /*
     * Live search (user 2026-12-09): the lists search while the words are typed — no Enter. A short pause after the last
     * key (or the month changing) fetches the same page and swaps only its [data-live-part] elements (results, pager,
     * クリア, tabs), so the box keeps its focus and caret; the address follows (replaceState). Words still being
     * converted by the Japanese input method wait for the conversion to end. Without this script the form submits as before.
     */
    document.querySelectorAll('form[data-live-search]').forEach((form) => {
        let timer = null;
        let controller = null;
        let last = null;

        const target = () => {
            const params = new URLSearchParams();
            new FormData(form).forEach((value, key) => {
                if (typeof value === 'string' && value.trim() !== '') params.append(key, value.trim());
            });
            const query = params.toString();

            return form.action + (query === '' ? '' : '?' + query);
        };

        last = target();

        const run = () => {
            clearTimeout(timer);
            const url = target();
            if (url === last) return;
            last = url;
            if (controller) controller.abort();
            controller = new AbortController();
            form.setAttribute('aria-busy', 'true');

            fetch(url, { headers: { Accept: 'text/html' }, credentials: 'same-origin', signal: controller.signal })
                .then((response) => {
                    // signed out or anything unexpected: let the browser go there itself
                    if (!response.ok || response.redirected) {
                        window.location.assign(response.redirected ? response.url : url);
                        return null;
                    }
                    return response.text();
                })
                .then((html) => {
                    if (html === null || url !== last) return;
                    const page = new DOMParser().parseFromString(html, 'text/html');
                    document.querySelectorAll('[data-live-part]').forEach((part) => {
                        const fresh = page.querySelector('[data-live-part="' + part.dataset.livePart + '"]');
                        if (fresh) part.replaceWith(document.importNode(fresh, true));
                    });
                    window.history.replaceState(window.history.state, '', url);
                    form.removeAttribute('aria-busy');
                })
                .catch((error) => {
                    if (error && error.name === 'AbortError') return;
                    form.removeAttribute('aria-busy');
                    last = null;
                });
        };

        const later = () => {
            clearTimeout(timer);
            timer = setTimeout(run, 300);
        };

        form.addEventListener('input', (event) => {
            if (event.isComposing) return;
            if (event.target instanceof HTMLInputElement && event.target.type === 'month') return;
            later();
        });
        form.addEventListener('compositionend', later);
        form.addEventListener('change', (event) => {
            if (event.target instanceof HTMLInputElement && event.target.type === 'month') run();
        });
        // Enter searches at once instead of reloading the page
        form.addEventListener('submit', (event) => {
            event.preventDefault();
            run();
        });
    });

    /* ---- pulse: badges of the header, and the chat's new messages ---- */
    const pulseUrl = body.dataset.pulse;
    const badgesUrl = body.dataset.badges;
    const every = Math.max(4, Number(body.dataset.pulseSeconds) || 8) * 1000;
    let version = null;

    const news = {};
    const drawBadge = (key, count) => {
        document.querySelectorAll('[data-badge="' + key + '"]').forEach((badge) => {
            badge.textContent = count > 99 ? '99+' : String(count);
            badge.hidden = count <= 0;
        });
        // what moves while there is news (the bell, a ホーム button, the megaphone): an attribute, never :has()
        document.querySelectorAll('[data-news-for="' + key + '"]').forEach((host) => {
            host.dataset.news = count > 0 ? '1' : '0';
        });
        // ホーム's hand on the newest お知らせ (nothing was new) leaves once a message or 通知 comes in (user 2026-12-15)
        news[key] = count;
        const otherNews = (news.messages || 0) + (news.notifications || 0) > 0;
        document.querySelectorAll('[data-hand-fallback]').forEach((hand) => { hand.hidden = otherNews; });
    };

    const badges = async () => {
        if (!badgesUrl) return;
        try {
            const response = await fetch(badgesUrl, { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' } });
            if (!response.ok) return;
            const data = await response.json();
            drawBadge('notifications', Number(data.notifications) || 0);
            drawBadge('messages', Number(data.messages) || 0);
            drawBadge('notices', Number(data.notices) || 0);
            drawBadge('delivery-notes', Number(data.delivery_notes) || 0);
            drawBadge('invoices', Number(data.invoices) || 0);
        } catch (error) {
            /* offline: the next change tries again */
        }
    };

    const pulse = async () => {
        if (!pulseUrl || document.visibilityState !== 'visible') return;
        try {
            const response = await fetch(pulseUrl, { credentials: 'omit', cache: 'no-store', headers: { Accept: 'application/json' } });
            if (!response.ok) return;
            const data = await response.json();
            const next = String(data.v || '');
            if (version !== null && next !== version) {
                badges();
                document.dispatchEvent(new CustomEvent('pp:pulse'));
            }
            version = next;
        } catch (error) {
            /* offline */
        }
    };

    if (pulseUrl) {
        pulse();
        setInterval(pulse, every);
        document.addEventListener('visibilitychange', () => {
            if (document.visibilityState === 'visible') { pulse(); badges(); }
        });
    }

    /* ---- the chat ---- */
    const chat = document.querySelector('[data-chat]');
    if (!chat) return;

    const log = chat.querySelector('[data-chat-log]');
    const form = chat.querySelector('[data-chat-form]');
    const input = form.querySelector('textarea');
    const fileInput = form.querySelector('input[type=file]');
    const fileLabel = form.querySelector('[data-chat-file]');
    const errorBox = form.querySelector('[data-chat-error]');
    const sendButton = form.querySelector('button[type=submit]');
    const feedUrl = chat.dataset.feed;
    const maxBytes = (Number(chat.dataset.maxKb) || 20480) * 1024;
    let lastId = Number(chat.dataset.lastId) || 0;
    let busy = false;

    const atBottom = () => log.scrollHeight - log.scrollTop - log.clientHeight < 80;
    const toBottom = () => { log.scrollTop = log.scrollHeight; };

    const icon = '<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.6" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m18.375 12.739-7.693 7.693a4.5 4.5 0 0 1-6.364-6.364l10.94-10.94A3 3 0 1 1 19.5 7.372L8.552 18.32m.009-.01-.01.01m5.699-9.941-7.81 7.81a1.5 1.5 0 0 0 2.112 2.13" /></svg>';

    /* 未読 (user 2026-12-15, as in a messenger): 「ここから未読」 before the first new message of the company, its count */
    let arriving = false;
    const unreadLine = () => {
        let line = log.querySelector('[data-unread-line]');
        if (!line) {
            line = document.createElement('div');
            line.className = 'pp-unread-line';
            line.dataset.unreadLine = '';
            line.innerHTML = '<span>ここから未読メッセージ（<b data-unread-count>0</b>件）</span>';
            log.appendChild(line);
        }
        const count = line.querySelector('[data-unread-count]');
        count.textContent = String((Number(count.textContent) || 0) + 1);
    };
    /* 既読 under the 取引先's own messages the company has read */
    const markRead = (readAt) => {
        if (!readAt) return;
        const upTo = Date.parse(readAt);
        log.querySelectorAll('.pp-msg.is-mine').forEach((item) => {
            const flag = item.querySelector('[data-read]');
            if (flag && Date.parse(item.dataset.at || '') <= upTo) flag.hidden = false;
        });
    };

    const draw = (message) => {
        if (log.querySelector('[data-message-id="' + message.id + '"]')) return;
        const empty = log.querySelector('[data-chat-empty]');
        if (empty) empty.remove();

        const item = document.createElement('div');
        item.className = 'pp-msg' + (message.mine ? ' is-mine' : '');
        item.dataset.messageId = String(message.id);
        item.dataset.at = message.at || '';
        // the company's messages that arrive while the chat is open are new to the reader: marked, after the line
        if (arriving && !message.mine) {
            item.classList.add('is-unread');
            unreadLine();
        }

        const author = document.createElement('p');
        author.className = 'pp-msg-author';
        author.textContent = message.author;
        item.appendChild(author);

        if (message.body) {
            const bubble = document.createElement('div');
            bubble.className = 'pp-msg-bubble';
            bubble.textContent = message.body;
            item.appendChild(bubble);
        }
        if (message.file) {
            if (message.file.image) {
                const link = document.createElement('a');
                link.href = message.file.url;
                link.target = '_blank';
                link.rel = 'noopener';
                const image = document.createElement('img');
                image.className = 'pp-msg-image';
                image.src = message.file.url;
                image.alt = message.file.name;
                image.loading = 'lazy';
                link.appendChild(image);
                item.appendChild(link);
            } else {
                const link = document.createElement('a');
                link.className = 'pp-msg-file';
                link.href = message.file.url;
                link.target = '_blank';
                link.rel = 'noopener';
                link.innerHTML = icon;
                const name = document.createElement('span');
                name.textContent = message.file.name + ' ';
                const size = document.createElement('small');
                size.textContent = message.file.size;
                name.appendChild(size);
                link.appendChild(name);
                item.appendChild(link);
            }
        }

        const meta = document.createElement('p');
        meta.className = 'pp-msg-meta';
        if (message.mine) {
            const read = document.createElement('span');
            read.className = 'pp-msg-read';
            read.dataset.read = '';
            read.textContent = '既読';
            read.hidden = !message.read;
            meta.append(read, ' ');
        }
        meta.append(message.time);
        if (message.to) {
            const to = document.createElement('span');
            to.className = 'pp-msg-to';
            to.textContent = '宛先：' + message.to;
            meta.append(' ', to);
        }
        item.appendChild(meta);

        log.appendChild(item);
        lastId = Math.max(lastId, Number(message.id) || 0);
    };

    const fetchNew = async () => {
        try {
            const keep = atBottom();
            const response = await fetch(feedUrl + '?after=' + lastId, { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' } });
            if (!response.ok) return;
            const data = await response.json();
            arriving = true;
            (data.messages || []).forEach(draw);
            arriving = false;
            markRead(data.staff_read_at);
            if (keep && (data.messages || []).length) toBottom();
        } catch (error) {
            /* offline */
        }
    };

    document.addEventListener('pp:pulse', fetchNew);
    // open at the unread part when there is one, else at the end
    const firstLine = log.querySelector('[data-unread-line]');
    if (firstLine) {
        log.scrollTop += firstLine.getBoundingClientRect().top - log.getBoundingClientRect().top - 12;
    } else {
        toBottom();
    }

    const showError = (text) => {
        errorBox.textContent = text || '';
        errorBox.hidden = !text;
    };

    fileInput.addEventListener('change', () => {
        const file = fileInput.files && fileInput.files[0];
        if (file && file.size > maxBytes) {
            showError('ファイルが大きすぎます（' + Math.round(maxBytes / 1048576) + ' MBまで）。');
            fileInput.value = '';
        } else {
            showError('');
        }
        const chosen = fileInput.files && fileInput.files[0];
        fileLabel.hidden = !chosen;
        fileLabel.querySelector('span').textContent = chosen ? chosen.name : '';
    });
    fileLabel.querySelector('button').addEventListener('click', () => {
        fileInput.value = '';
        fileLabel.hidden = true;
    });

    /* Ctrl / ⌘ + Enter sends; Enter alone makes a new line (Japanese input confirms with Enter) */
    input.addEventListener('keydown', (event) => {
        if (event.key === 'Enter' && (event.ctrlKey || event.metaKey) && !event.isComposing) {
            event.preventDefault();
            form.requestSubmit();
        }
    });

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (busy) return;
        if (!input.value.trim() && !(fileInput.files && fileInput.files.length)) {
            showError('メッセージを入力するか、ファイルを添付してください。');
            return;
        }
        busy = true;
        sendButton.disabled = true;
        showError('');
        try {
            const response = await fetch(form.action, {
                method: 'POST',
                body: new FormData(form),
                credentials: 'same-origin',
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
            });
            const data = await response.json().catch(() => ({}));
            if (!response.ok) {
                const errors = data.errors ? Object.values(data.errors).flat() : [];
                showError(errors[0] || data.message || '送信できませんでした。もう一度お試しください。');
                return;
            }
            (data.messages || []).forEach(draw);
            input.value = '';
            fileInput.value = '';
            fileLabel.hidden = true;
            toBottom();
        } catch (error) {
            showError('送信できませんでした。通信環境をご確認ください。');
        } finally {
            busy = false;
            sendButton.disabled = false;
            input.focus();
        }
    });
})();
