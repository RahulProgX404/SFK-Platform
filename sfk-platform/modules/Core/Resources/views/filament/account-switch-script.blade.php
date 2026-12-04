{{--
    アカウントの切り替え in the dashboards (login.md, 2026-12-03): the user menu's item opens the account selector over
    the page at once — /account/switch?embed=1 in a dialog (Core AccountSwitchController) — instead of leaving the
    screen; a success there moves the whole window to the new account's portal, キャンセル / × / Esc / a click beside
    the dialog close it. Without this script the item is a plain link to the same page. Part of theme.js (ThemeAssets):
    one delegated listener, set once, so it survives the in-place page swaps. Statements end with ";" (Blade).
--}}
<style>
    .sfk-switch-overlay { position: fixed; inset: 0; z-index: 60; display: grid; place-items: center; padding: var(--sfk-space-4, 16px); background: rgba(17, 24, 39, .45); }
    .sfk-switch-dialog { position: relative; width: min(470px, 100%); height: min(640px, calc(100dvh - 32px)); border-radius: var(--sfk-radius-lg, 10px); background: #fff; box-shadow: 0 20px 50px rgba(16, 24, 40, .25); overflow: clip; }
    .sfk-switch-dialog iframe { display: block; width: 100%; height: 100%; border: 0; }
    .sfk-switch-close { position: absolute; top: 12px; right: 12px; z-index: 1; width: 32px; height: 32px; display: grid; place-items: center; border: 0; border-radius: var(--sfk-radius, 6px); background: none; color: var(--sfk-muted, #6b7280); font-size: 20px; line-height: 1; cursor: pointer; }
    .sfk-switch-close:hover, .sfk-switch-close:focus-visible { background: var(--sfk-hover, #f3f4f6); color: var(--sfk-ink, #111827); outline: none; }
</style>
<script>
    (() => {
        if (window.sfkAccountSwitch) {
            return;
        }

        let overlay = null;
        let returnFocus = null;

        const close = () => {
            if (!overlay) {
                return;
            }
            overlay.remove();
            overlay = null;
            document.removeEventListener('keydown', onKey, true);
            if (returnFocus && returnFocus.isConnected) {
                returnFocus.focus();
            }
        };

        const onKey = (event) => {
            if (event.key === 'Escape') {
                event.preventDefault();
                close();
            }
        };

        const open = (href) => {
            if (overlay && overlay.isConnected) {
                return;
            }
            returnFocus = document.activeElement;

            const url = new URL(href, location.href);
            url.searchParams.set('embed', '1');

            overlay = document.createElement('div');
            overlay.className = 'sfk-switch-overlay';
            const dialog = document.createElement('div');
            dialog.className = 'sfk-switch-dialog';
            dialog.setAttribute('role', 'dialog');
            dialog.setAttribute('aria-modal', 'true');
            dialog.setAttribute('aria-label', 'アカウントの切り替え');
            const frame = document.createElement('iframe');
            frame.title = 'アカウントの切り替え';
            frame.src = url.toString();
            const closeButton = document.createElement('button');
            closeButton.type = 'button';
            closeButton.className = 'sfk-switch-close';
            closeButton.setAttribute('aria-label', '閉じる');
            closeButton.textContent = '×';
            closeButton.addEventListener('click', close);
            dialog.append(closeButton, frame);
            overlay.append(dialog);
            overlay.addEventListener('click', (event) => {
                if (event.target === overlay) {
                    close();
                }
            });
            document.body.append(overlay);
            document.addEventListener('keydown', onKey, true);
            frame.addEventListener('load', () => {
                try {
                    frame.contentWindow.document.addEventListener('keydown', onKey, true);
                } catch (error) {
                    /* another origin (never): the dialog still closes with × */
                }
                frame.focus();
            });
        };

        document.addEventListener('click', (event) => {
            const link = event.target instanceof Element ? event.target.closest('a[data-sfk-account-switch], a[href$="/account/switch"]') : null;
            if (!link || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
                return;
            }
            /* the link only (/account/* is outside the in-place page swaps); the menu still closes as on any item */
            event.preventDefault();
            /* the user menu (Filament's drop-down panel, x-float) closes as after any other item */
            link.closest('.fi-dropdown-panel')?.close?.();
            open(link.href);
        }, true);

        window.addEventListener('message', (event) => {
            if (event.origin === location.origin && event.data && event.data.type === 'sfk-account-switch-close') {
                close();
            }
        });

        window.sfkAccountSwitch = { open, close };
    })();
</script>
