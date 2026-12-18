/*
 * Motion of every screen (user 2026-12-18, ui-flow prompt.md): the dashboards, the login pages and the 取引先ポータル
 * load it with states.js (Core StateAssets). ALL timings and sizes are in MOTION below; motion.css reads the ones it
 * needs as --sfk-motion-* (set here before the page is drawn). No animation library: the browser's Web Animations
 * (element.animate) and the SortableJS that Filament already ships.
 *
 * 1. Button press — sink, then spring: 95 % at once on press, back to 100 % with a slight overshoot on release.
 * 3. Rolling number — roll, don't jump: on live pages each changed digit rolls to its new value, 100 ms after the one
 *    before it; fixed-width digits, unchanged ones stay still.
 * 4. Drag to reorder — lift, then make room: every Filament `x-sortable` list (一覧, 帳票の出力設定, アプリの並び, …):
 *    the held item lifts to 105 % with a soft shadow and follows the pointer exactly, the others slide aside in
 *    200 ms, the item settles into the gap on drop.
 * 6. Success — draw the win: the ✓ of a success toast (sent only after the server saved, Core `Done`) is drawn: the
 *    circle in 300 ms, then the tick in 170 ms.
 * 7. Side panel — in from the right, out to the right (user 2026-12-18, 売上分析 → 売上先別 明細): the panel slides in
 *    while its backdrop fades in; on close both go back the same way, and only then does the server drop the panel
 *    (sfkMotion.openPanel / closePanel, called by the page).
 * Not built (no natural place): 2. pull to refresh (lists and dashboards refresh themselves through the page pulse,
 * the phone browser's own pull reloads the page) and 5. card expand (no card opens into a larger view; dialogs and
 * panels open from buttons).
 *
 * Every animation starts from where the element is now, so new input takes over mid-way. Only transforms (scale,
 * translate) and opacity move — and the stroke of the ✓. With 「視差効果を減らす」 (prefers-reduced-motion) each is a
 * quick fade instead. Nothing here changes what a control does: clicks, keys and screen readers work as before.
 */
(() => {
    if (window.sfkMotion) {
        return;
    }

    const MOTION = {
        /** reduced motion: every animation below becomes this fade */
        fade: 150,
        press: { scale: 0.95, down: 60, release: 420, spring: 'cubic-bezier(0.34, 1.56, 0.64, 1)' },
        roll: { stagger: 100, duration: 600, easing: 'cubic-bezier(0.2, 0.7, 0.2, 1)' },
        reorder: {
            lift: 1.05, liftDuration: 150, gap: 200, settle: 200, easing: 'cubic-bezier(0.2, 0.8, 0.2, 1)',
            shadow: '0 12px 28px rgb(15 23 42 / 0.16), 0 3px 8px rgb(15 23 42 / 0.10)',
        },
        success: { circle: 300, tick: 170, easing: 'cubic-bezier(0.65, 0, 0.35, 1)' },
        panel: { open: 280, close: 220, easing: 'cubic-bezier(0.2, 0.8, 0.2, 1)', closeEasing: 'cubic-bezier(0.4, 0, 1, 1)' },
    };

    const root = document.documentElement.style;
    root.setProperty('--sfk-motion-fade', MOTION.fade + 'ms');
    root.setProperty('--sfk-motion-lift', String(MOTION.reorder.lift));
    root.setProperty('--sfk-motion-lift-duration', MOTION.reorder.liftDuration + 'ms');
    root.setProperty('--sfk-motion-lift-shadow', MOTION.reorder.shadow);

    const reduced = window.matchMedia('(prefers-reduced-motion: reduce)');
    const fadeIn = (el) => el.animate([{ opacity: 0 }, { opacity: 1 }], { duration: MOTION.fade, easing: 'ease-out' });

    /* ------------------------------------------------------------------------- 1. button press: sink, spring ---- */

    const PRESSABLE = 'button, [role="button"], a.fi-btn, input[type="submit"], input[type="button"], .pp-home-tile';
    // menu entries, tabs and options are rows of a list, not buttons; drag handles lift instead
    const NOT_PRESSABLE = '[role="menuitem"], [role="tab"], [role="option"], .fi-dropdown-list-item, [x-sortable-handle], '
        + '[data-sfk-no-press], :disabled, [aria-disabled="true"]';
    // large tappable areas (whole rows) do not shrink; the portal's big home buttons do
    const ALWAYS_PRESS = '.pp-home-tile';
    const pressing = new WeakMap();
    let held = null;

    const scaleOf = (el) => {
        const value = getComputedStyle(el).scale;
        return value === 'none' ? 1 : (Number.parseFloat(value) || 1);
    };

    const pressTo = (el, down) => {
        const from = scaleOf(el);
        pressing.get(el)?.cancel();
        const animation = reduced.matches
            ? el.animate([{ opacity: getComputedStyle(el).opacity }, { opacity: down ? 0.7 : 1 }], { duration: MOTION.fade, fill: 'forwards' })
            : el.animate([{ scale: String(from) }, { scale: String(down ? MOTION.press.scale : 1) }], down
                ? { duration: MOTION.press.down, easing: 'ease-out', fill: 'forwards' }
                : { duration: MOTION.press.release, easing: MOTION.press.spring, fill: 'forwards' });
        pressing.set(el, animation);
        if (!down) {
            animation.finished.then(() => {
                if (pressing.get(el) === animation) {
                    animation.cancel();
                    pressing.delete(el);
                }
            }).catch(() => {});
        }
    };

    const pressable = (target) => {
        const el = target instanceof Element ? target.closest(PRESSABLE) : null;
        if (!el || el.matches(NOT_PRESSABLE)) {
            return null;
        }
        const box = el.getBoundingClientRect();
        return el.matches(ALWAYS_PRESS) || (box.width <= 360 && box.height <= 96) ? el : null;
    };

    const release = () => {
        if (held) {
            pressTo(held, false);
            held = null;
        }
    };

    document.addEventListener('pointerdown', (event) => {
        if (event.button !== 0) {
            return;
        }
        release();
        held = pressable(event.target);
        if (held) {
            pressTo(held, true);
        }
    }, true);
    ['pointerup', 'pointercancel', 'dragstart'].forEach((type) => window.addEventListener(type, release, true));
    // the keyboard presses too (Space / Enter on a focused button); the button does what it always did
    document.addEventListener('keydown', (event) => {
        if ((event.key === ' ' || event.key === 'Enter') && !event.repeat && held === null) {
            held = pressable(event.target);
            if (held) {
                pressTo(held, true);
            }
        }
    }, true);
    document.addEventListener('keyup', (event) => {
        if (event.key === ' ' || event.key === 'Enter') {
            release();
        }
    }, true);
    window.addEventListener('blur', release);

    /* ------------------------------------------------------------------------------- 3. rolling numbers ---- */
    /*
     * When a live page (a Livewire component with a core::filament.live-data marker — dashboard cards, 売上分析 /
     * 日報分析, 行先掲示板 …) is drawn again and a figure has another value, its digits roll from the old value to the
     * new one: each changed digit turns through the digits between (up when the value grows, down when it shrinks),
     * the changed digits one after the other, MOTION.roll.stagger apart, left to right; ¥ , . % units and unchanged
     * digits stay still. Figures only: a text node whose whole content is a number (¥1,234 / 12.5% / 3件 /
     * 12<small>件</small>), never dates, times, inputs or charts (SVG); `data-sfk-no-roll` opts out. Changes the user
     * started show their data as bars and then the answer (states.js, `.sfk-fr-on`): no roll there. The roll takes the
     * text node's place and gives the plain text back when it ends, so Livewire's next update compares as before; an
     * update during a roll starts the new one from the digits on screen. Screen readers read the new value only.
     */
    const NUMBER = /^[+\-−±▲▼]?\s?[¥￥$]?\s?[+\-−]?[0-9][0-9,]*(\.[0-9]+)?\s?(%|％|件|円|日|人|個|枚|台|本|回|箱|h|時間|日間|ヶ月|か月)?$/u;
    const NO_ROLL = 'svg, input, textarea, select, option, [contenteditable], [data-sfk-no-roll], .sfk-fr-on, .sfk-busy';

    const isFigure = (text) => text.length <= 32 && NUMBER.test(text.trim());
    const valueOf = (text) => Number.parseFloat(text.replace(/[−–]/g, '-').replace(/[^0-9.\-]/g, ''));
    const isDigit = (char) => char >= '0' && char <= '9';
    const span = (className, text) => {
        const node = document.createElement('span');
        if (className) {
            node.className = className;
        }
        if (text !== undefined) {
            node.textContent = text;
        }
        return node;
    };

    /** The digits a column passes, top to bottom, from one digit (or none) to another in the roll's direction. */
    const steps = (from, to, up) => {
        if (from === null) {
            return up ? [' ', to] : [to, ' '];
        }
        const list = [from];
        for (let digit = from; digit !== to;) {
            digit = (digit + (up ? 1 : 9)) % 10;
            list.push(digit);
        }
        return up ? list : list.reverse();
    };

    /** What a running roll shows now: each column's digit at its current place. */
    const shownText = (host) => {
        const state = host._sfkRoll;
        const wrapper = host.querySelector(':scope > .sfk-roll');
        if (!state || !wrapper) {
            return state ? state.text : host.textContent;
        }
        let text = '';
        wrapper.childNodes.forEach((part) => {
            if (part.nodeType === 3) {
                text += part.nodeValue;
                return;
            }
            const strip = part.querySelector('.sfk-roll-strip');
            const cell = strip?.firstElementChild;
            const height = cell ? cell.getBoundingClientRect().height : 0;
            const offset = strip ? new DOMMatrixReadOnly(getComputedStyle(strip).transform).m42 : 0;
            const index = height > 0 ? Math.min(strip.children.length - 1, Math.max(0, Math.round(-offset / height))) : strip.children.length - 1;
            text += (strip?.children[index]?.textContent ?? '').trim();
        });
        return state.lead + text + state.trail;
    };

    /** Ends a roll: its place gets back the plain text (returned), as Livewire drew it. */
    const finish = (host) => {
        const state = host._sfkRoll;
        if (!state) {
            return null;
        }
        window.clearTimeout(state.timer);
        state.animations.forEach((animation) => animation.cancel());
        delete host._sfkRoll;
        const text = document.createTextNode(state.text);
        if (host.isConnected) {
            host.replaceWith(text);
        }
        return text;
    };

    const roll = (node, before, after) => {
        const oldText = before.trim();
        const newText = after.trim();
        const lead = after.slice(0, after.indexOf(newText));
        const trail = after.slice(lead.length + newText.length);
        const host = span('sfk-roll-host');
        let animations;
        let length;

        if (reduced.matches) {
            host.textContent = after;
            node.replaceWith(host);
            animations = [fadeIn(host)];
            length = MOTION.fade;
        } else {
            const up = !(valueOf(newText) < valueOf(oldText));
            const wrapper = span('sfk-roll');
            wrapper.setAttribute('aria-hidden', 'true');
            const moving = [];
            // digits compared by their place from the right (ones with ones, tens with tens)
            const shift = newText.length - oldText.length;
            [...newText].forEach((char, index) => {
                const old = oldText[index - shift];
                const from = old !== undefined && isDigit(old) ? Number(old) : null;
                if (!isDigit(char) || from === Number(char)) {
                    wrapper.append(char);
                    return;
                }
                const column = span('sfk-roll-col');
                const strip = span('sfk-roll-strip');
                const cells = steps(from, Number(char), up);
                cells.forEach((cell) => strip.append(span('', String(cell))));
                column.append(span('sfk-roll-ghost', char), strip);
                wrapper.append(column);
                moving.push([strip, cells.length - 1]);
            });
            if (moving.length === 0) {
                return;
            }
            host.append(lead, span('sfk-roll-sr', newText), wrapper, trail);
            node.replaceWith(host);
            animations = moving.map(([strip, distance], order) => {
                const top = 'translateY(calc(' + -distance + ' * 1lh))';
                return strip.animate(
                    up ? [{ transform: 'translateY(0)' }, { transform: top }] : [{ transform: top }, { transform: 'translateY(0)' }],
                    { duration: MOTION.roll.duration, delay: order * MOTION.roll.stagger, easing: MOTION.roll.easing, fill: 'both' },
                );
            });
            length = MOTION.roll.duration + (moving.length - 1) * MOTION.roll.stagger;
        }
        host._sfkRoll = { text: after, lead, trail, animations, timer: window.setTimeout(() => finish(host), length + 50) };
    };

    document.addEventListener('livewire:init', () => {
        const live = new WeakMap();
        const queued = new Map();

        // only the components of live pages (they carry a core::filament.live-data marker)
        window.Livewire.hook('morph', ({ el, component }) => {
            live.set(component, el instanceof Element && (el.matches('[data-sfk-live]') || el.querySelector('[data-sfk-live]') !== null));
        });

        // an element about to be drawn again: its text nodes that are figures and change
        window.Livewire.hook('morph.updating', ({ el, toEl, component }) => {
            if (!live.get(component) || el.firstChild === null) {
                return;
            }
            // a roll still running hands over the digits it shows now; Livewire compares the plain text
            const shown = new Map();
            for (const child of [...el.children]) {
                if (child._sfkRoll) {
                    const now = shownText(child);
                    shown.set(finish(child), now);
                }
            }
            const from = el.childNodes;
            const to = toEl.childNodes;
            if (from.length !== to.length || document.visibilityState !== 'visible' || el.closest(NO_ROLL)) {
                return;
            }
            for (let index = 0; index < from.length; index++) {
                const node = from[index];
                const next = to[index];
                if (node.nodeType !== 3 || next.nodeType !== 3) {
                    continue;
                }
                const before = shown.get(node) ?? node.nodeValue;
                if (before !== next.nodeValue && isFigure(before) && isFigure(next.nodeValue)) {
                    queued.set(node, [before, next.nodeValue]);
                }
            }
        });

        // after the whole component is drawn (its texts are patched after the elements themselves)
        window.Livewire.hook('morphed', () => {
            queued.forEach(([before, after], node) => {
                if (node.isConnected && node.nodeValue === after && !node.parentElement?.closest(NO_ROLL)) {
                    roll(node, before, after);
                }
            });
            queued.clear();
        });
    });

    /* ----------------------------------------------------------------------- 4. drag to reorder: lift ---- */
    /*
     * Filament's `x-sortable` (SortableJS) is set up once for every list: the pointer drags a copy of the item
     * (forceFallback, styled .sortable-fallback in motion.css: 105 %, soft shadow) that follows it exactly — on touch
     * screens too —, the others make room in MOTION.reorder.gap, and the item settles from the copy's last place into
     * the gap. The list's own end handler (saving the order) runs unchanged.
     */
    let lastLift = null;
    const trackLift = () => {
        const copy = document.querySelector('.sortable-fallback');
        if (!copy) {
            return;
        }
        lastLift = copy.getBoundingClientRect();
        // a table row outside its table keeps its cells' widths
        if (copy.tagName === 'TR' && !copy.dataset.sfkSized) {
            const source = document.querySelector('tr.sortable-chosen');
            copy.dataset.sfkSized = '1';
            copy.style.display = 'table';
            copy.style.tableLayout = 'fixed';
            [...(source?.cells ?? [])].forEach((cell, index) => {
                if (copy.cells[index]) {
                    copy.cells[index].style.width = cell.getBoundingClientRect().width + 'px';
                }
            });
        }
    };
    const TRACK = ['pointermove', 'mousemove', 'touchmove'];
    const tracking = (on) => TRACK.forEach((type) => (on ? window.addEventListener : window.removeEventListener)(type, trackLift, { passive: true, capture: true }));
    // the copy is removed before SortableJS reports the drop: its place is read first
    ['pointerup', 'mouseup', 'touchend'].forEach((type) => window.addEventListener(type, trackLift, true));

    const settle = (item) => {
        const from = lastLift;
        lastLift = null;
        if (!(item instanceof Element) || !item.isConnected) {
            return;
        }
        item.getAnimations().forEach((animation) => animation.cancel());
        if (reduced.matches || from === null) {
            fadeIn(item);
            return;
        }
        const to = item.getBoundingClientRect();
        const dx = from.left + from.width / 2 - (to.left + to.width / 2);
        const dy = from.top + from.height / 2 - (to.top + to.height / 2);
        item.animate(
            [{ translate: dx + 'px ' + dy + 'px', scale: String(MOTION.reorder.lift) }, { translate: '0px 0px', scale: '1' }],
            { duration: MOTION.reorder.settle, easing: MOTION.reorder.easing },
        );
    };

    const setUpSortable = () => {
        const Sortable = window.Sortable;
        if (!Sortable || Sortable.sfkMotion) {
            return;
        }
        const create = Sortable.create;
        Sortable.create = function (el, options = {}) {
            return create.call(this, el, {
                ...options,
                animation: reduced.matches ? 0 : MOTION.reorder.gap,
                easing: MOTION.reorder.easing,
                forceFallback: true,
                fallbackOnBody: true,
                fallbackTolerance: 3,
                onStart(event) {
                    lastLift = null;
                    tracking(true);
                    options.onStart?.call(this, event);
                },
                onEnd(event) {
                    tracking(false);
                    options.onEnd?.call(this, event);
                    settle(event.item);
                },
            });
        };
        Sortable.sfkMotion = true;
    };
    // Filament's script defines window.Sortable; its lists are set up when Alpine starts
    document.addEventListener('alpine:init', setUpSortable);
    document.addEventListener('livewire:init', setUpSortable);

    /* ------------------------------------------------------------------------- 6. success: draw the win ---- */
    /*
     * A success toast appears only once the server has done the work (Core Done, Filament's ->success()->send()).
     * Its ✓ (the solid check circle) is drawn: the disc sweeps round in MOTION.success.circle, then the tick is cut
     * out of it in MOTION.success.tick; then the original icon is put back (the same picture). Toasts only — not the
     * 通知 list (`.fi-inline`).
     */
    let wins = 0;
    const SVG = 'http://www.w3.org/2000/svg';
    const svgNode = (name, attributes) => {
        const node = document.createElementNS(SVG, name);
        Object.entries(attributes).forEach(([key, value]) => node.setAttribute(key, value));
        return node;
    };

    const drawWin = (toast) => {
        const icon = toast.querySelector('svg.fi-no-notification-icon');
        if (!icon || icon.dataset.sfkDrawn) {
            return;
        }
        icon.dataset.sfkDrawn = '1';
        if (reduced.matches) {
            fadeIn(icon);
            return;
        }
        const original = [...icon.childNodes];
        const id = 'sfk-win-' + (++wins);
        const mask = svgNode('mask', { id });
        const tick = svgNode('path', {
            d: 'M9 12.75 11.25 15 15 9.75', pathLength: '1', fill: 'none', stroke: '#000',
            'stroke-width': '1.5', 'stroke-linecap': 'round', 'stroke-linejoin': 'round', 'stroke-dasharray': '1', 'stroke-dashoffset': '1',
        });
        mask.append(svgNode('rect', { width: '24', height: '24', fill: '#fff' }), tick);
        // a ring as wide as the disc's radius: drawn round, it fills the disc
        const disc = svgNode('circle', {
            cx: '12', cy: '12', r: '4.875', fill: 'none', stroke: 'currentColor', 'stroke-width': '9.75', pathLength: '1',
            'stroke-dasharray': '1', 'stroke-dashoffset': '1', transform: 'rotate(-90 12 12)', mask: 'url(#' + id + ')',
        });
        icon.replaceChildren(svgNode('defs', {}), disc);
        icon.firstChild.append(mask);
        disc.animate([{ strokeDashoffset: 1 }, { strokeDashoffset: 0 }], { duration: MOTION.success.circle, easing: MOTION.success.easing, fill: 'forwards' });
        tick.animate([{ strokeDashoffset: 1 }, { strokeDashoffset: 0 }], {
            duration: MOTION.success.tick, delay: MOTION.success.circle, easing: 'ease-out', fill: 'forwards',
        }).finished.then(() => icon.isConnected && icon.replaceChildren(...original)).catch(() => {});
    };

    const TOAST = '.fi-no-notification.fi-status-success:not(.fi-inline)';
    const watchToasts = () => {
        document.querySelectorAll(TOAST).forEach(drawWin);
        observeToasts();
    };
    const observeToasts = () => new MutationObserver((records) => {
        for (const record of records) {
            for (const node of record.addedNodes) {
                if (node.nodeType !== 1) {
                    continue;
                }
                if (node.matches(TOAST)) {
                    drawWin(node);
                } else if (node.classList.contains('fi-no')) {
                    node.querySelectorAll(TOAST).forEach(drawWin);
                }
            }
        }
    }).observe(document.body, { childList: true, subtree: true });
    if (document.body) {
        watchToasts();
    } else {
        document.addEventListener('DOMContentLoaded', watchToasts, { once: true });
    }

    /* ----------------------------------------------------------------- 7. side panel: in and out at the right ---- */
    /*
     * openPanel(panel, backdrop) when the panel is drawn; closePanel(panel, backdrop) resolves when it is out of sight
     * (the page then tells the server to drop it). Each starts from where the panel is now. Reduced motion: a fade.
     */
    const openPanel = (panel, backdrop) => {
        if (!(panel instanceof Element)) return;
        if (reduced.matches) {
            fadeIn(panel);
            backdrop && fadeIn(backdrop);
            return;
        }
        panel.animate([{ transform: 'translateX(100%)' }, { transform: 'translateX(0)' }], { duration: MOTION.panel.open, easing: MOTION.panel.easing });
        backdrop?.animate([{ opacity: 0 }, { opacity: 1 }], { duration: MOTION.panel.open, easing: 'ease-out' });
    };
    const closePanel = (panel, backdrop) => {
        if (!(panel instanceof Element)) return Promise.resolve();
        if (backdrop) backdrop.style.pointerEvents = 'none';
        const from = getComputedStyle(panel).transform;
        const out = reduced.matches
            ? panel.animate([{ opacity: 1 }, { opacity: 0 }], { duration: MOTION.fade, easing: 'ease-in', fill: 'forwards' })
            : panel.animate([{ transform: from === 'none' ? 'translateX(0)' : from }, { transform: 'translateX(100%)' }], {
                duration: MOTION.panel.close, easing: MOTION.panel.closeEasing, fill: 'forwards',
            });
        backdrop?.animate([{ opacity: getComputedStyle(backdrop).opacity }, { opacity: 0 }], {
            duration: reduced.matches ? MOTION.fade : MOTION.panel.close, easing: 'ease-in', fill: 'forwards',
        });
        // the panel leaves the page with the server's answer; a cancelled animation still closes it
        return out.finished.then(() => undefined, () => undefined);
    };

    window.sfkMotion = { MOTION, roll, finish, settle, drawWin, openPanel, closePanel };
})();
