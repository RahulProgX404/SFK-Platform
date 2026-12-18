{{--
    「このレコードは更新されました」 (user 2026-12-18, Core RecordPulse / Concerns\Records\RecordWatch): a record page or edit
    page carries a marker of its record (core::filament.app-header: data-sfk-record-watch, the version it was opened with,
    its user, its kind and the list's address). The page pulse (core::filament.notification-pulse-script) sends the
    marked records along and gets their stamps back (pulse.x.r). When another user saved or deleted the record after the
    page opened, a warning stays on the screen until closed: who, when, and 再読み込み (a deleted record: 一覧に戻る); on the
    edit page it also says that saving would overwrite that change. Once per opened page; the user's own saves say
    nothing (their page draws itself with them). With a live WebSocket the pulse is asked only every minute, so a page
    with a marker asks it every few seconds while in view. Part of theme.js (ThemeAssets): runs once, survives the page
    swaps. Statements end with ";" (Blade).
--}}
<script>
    (() => {
        if (window.sfkRecordWatch) {
            return;
        }

        const INTERVAL = 4000;
        const announced = new Set();
        const escape = (text) => String(text ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);

        const announce = (marker, stamp) => {
            if (typeof window.FilamentNotification !== 'function') {
                return;
            }
            const who = stamp.n ? escape(stamp.n) + 'さんが' : '';
            const when = stamp.t ? escape(stamp.t) + 'に' : '';
            const notice = new window.FilamentNotification().warning().persistent();
            const actions = [];
            if (stamp.d === true) {
                notice.title('このレコードは削除されました')
                    .body(who + when + '削除しました。' + (marker.dataset.kind === 'edit' ? '保存はできません。' : ''));
                if (marker.dataset.list && typeof window.FilamentNotificationAction === 'function') {
                    actions.push(new window.FilamentNotificationAction('list').label('一覧に戻る').url(marker.dataset.list).button());
                }
            } else {
                notice.title('このレコードは更新されました')
                    .body(who + when + '保存しました。'
                        + (marker.dataset.kind === 'edit' ? 'このまま保存すると、その変更を上書きします。' : '')
                        + '最新の内容を表示するには再読み込みしてください。');
                if (typeof window.FilamentNotificationAction === 'function') {
                    actions.push(new window.FilamentNotificationAction('reload').label('再読み込み').url(location.href).button());
                }
            }
            if (actions.length > 0) {
                notice.actions(actions);
            }
            notice.send();
        };

        const check = (stamps) => {
            document.querySelectorAll('[data-sfk-record-watch]').forEach((marker) => {
                const record = (marker.dataset.sfkRecordWatch || '').split(':').slice(0, 2).join(':');
                const stamp = stamps[record];
                if (!stamp || typeof stamp.v !== 'string' || stamp.v === marker.dataset.version) {
                    return;
                }
                /* the user's own save (in this tab or another): nothing to tell them */
                if (stamp.by !== null && String(stamp.by) === marker.dataset.user) {
                    return;
                }
                const once = record + '@' + marker.dataset.version + '@' + location.pathname;
                if (announced.has(once)) {
                    return;
                }
                announced.add(once);
                announce(marker, stamp);
            });
        };

        window.addEventListener('sfk:pulse', (event) => {
            const r = event.detail?.x?.r;
            if (r && typeof r === 'object') {
                check(r);
            }
        });

        window.setInterval(() => {
            if (window.sfkRealtime?.connected === true && document.visibilityState === 'visible' && document.querySelector('[data-sfk-record-watch]')) {
                window.sfkNotificationPulse?.check(true);
            }
        }, INTERVAL);

        window.sfkRecordWatch = { check };
    })();
</script>
