/**
 * Keyboard shortcuts for the admin app and the Media Library sidebar.
 * Platform-aware (Cmd on Mac, Ctrl elsewhere).
 *
 * Usage:
 *   import { ShortcutManager, isMac, formatShortcut } from '@shared/keyboardShortcuts.js';
 *
 *   const shortcuts = new ShortcutManager();
 *   shortcuts.register({ key: 'k', meta: true, action: openQuickSwitch, description: 'Quick Switch' });
 *   shortcuts.attach();       // binds to document
 *   shortcuts.detach();       // unbinds
 */

import { $t } from './i18n.js';

export const isMac = navigator.platform.toUpperCase().indexOf('MAC') >= 0;

/**
 * Format a shortcut for display (e.g., "⌘K" on Mac, "Ctrl+K" on Windows).
 */
export function formatShortcut(shortcut) {
    const parts = [];
    if (shortcut.meta) parts.push(isMac ? '\u2318' : 'Ctrl');
    if (shortcut.shift) parts.push(isMac ? '\u21E7' : 'Shift');
    if (shortcut.alt) parts.push(isMac ? '\u2325' : 'Alt');

    let keyLabel = shortcut.key;
    const keyMap = {
        Backspace: '\u232B',
        Delete: 'Del',
        Escape: 'Esc',
        ArrowUp: '\u2191',
        ArrowDown: '\u2193',
        ArrowLeft: '\u2190',
        ArrowRight: '\u2192',
        ' ': 'Space',
    };
    if (keyMap[keyLabel]) {
        keyLabel = keyMap[keyLabel];
    } else if (keyLabel.length === 1) {
        keyLabel = keyLabel.toUpperCase();
    }
    parts.push(keyLabel);

    return isMac ? parts.join('') : parts.join('+');
}

/**
 * Build a unique string key for matching events to registered shortcuts.
 */
function buildCombo(key, meta, shift, alt) {
    const k = key.toLowerCase();
    return `${meta ? 'm' : ''}${shift ? 's' : ''}${alt ? 'a' : ''}_${k}`;
}

export class ShortcutManager {
    /**
     * @param {object}   [options]
     * @param {string|Element|Function} [options.scope]
     *        Selector, element or function returning one. Non-global shortcuts
     *        fire only while focus is inside it, not when nothing is focused,
     *        so the host page's arrows and Backspace keep working.
     * @param {Function} [options.blocked]
     *        Returns true while shortcuts should not fire at all (a modal is
     *        open). Escape still goes through, so the owner can close things.
     */
    constructor(options = {}) {
        /** @type {Map<string, {action: Function, description: string, shortcut: object, global: boolean, group: string}>} */
        this._shortcuts = new Map();
        this._handler = this._onKeyDown.bind(this);
        this._scope = options.scope || null;
        this._blocked = typeof options.blocked === 'function' ? options.blocked : null;
    }

    /**
     * Register a keyboard shortcut.
     *
     * @param {object} opts
     * @param {string} opts.key - The key (e.g., 'k', 'n', 'F2', 'Delete')
     * @param {boolean} [opts.meta=false] - Cmd (Mac) / Ctrl (Win)
     * @param {boolean} [opts.shift=false]
     * @param {boolean} [opts.alt=false]
     * @param {Function} opts.action - Callback, receives the KeyboardEvent. Return
     *        `false` when the key was not handled; the event then keeps its
     *        default and propagation.
     * @param {string} opts.description - Human-readable label
     * @param {boolean} [opts.global=false] - If true, fires even when focus is in an input/textarea
     * @param {string} [opts.id] - Optional unique ID (defaults to combo string)
     * @param {string} [opts.group='General'] - Group label for help display
     */
    register(opts) {
        const combo = buildCombo(opts.key, opts.meta, opts.shift, opts.alt);
        const id = opts.id || combo;
        this._shortcuts.set(combo, {
            action: opts.action,
            description: opts.description,
            shortcut: { key: opts.key, meta: !!opts.meta, shift: !!opts.shift, alt: !!opts.alt },
            global: !!opts.global,
            group: opts.group || $t('General'),
            id,
        });
        return this;
    }

    /** For help display. */
    getAll() {
        const result = [];
        for (const [, entry] of this._shortcuts) {
            result.push({
                id: entry.id,
                description: entry.description,
                label: formatShortcut(entry.shortcut),
                shortcut: entry.shortcut,
                group: entry.group,
            });
        }
        return result;
    }

    attach() {
        document.addEventListener('keydown', this._handler);
        return this;
    }

    detach() {
        document.removeEventListener('keydown', this._handler);
        return this;
    }

    /**
     * @private
     */
    _onKeyDown(e) {
        if (this._blocked && e.key !== 'Escape' && this._blocked()) return;

        const meta = e.ctrlKey || e.metaKey;
        const combo = buildCombo(e.key, meta, e.shiftKey, e.altKey);
        const entry = this._shortcuts.get(combo);

        if (!entry) return;

        if (!entry.global) {
            const tag = e.target.tagName;
            if (tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT' || e.target.isContentEditable) {
                if (e.key !== 'Escape') return;
            }

            if (!this._inScope(e.target)) return;
        }

        if (entry.action(e) === false) return;

        e.preventDefault();
        e.stopPropagation();
    }

    /**
     * @private
     */
    _inScope(target) {
        if (!this._scope) return true;
        if (!target || target === document.body || target === document.documentElement) return false;

        const scope = typeof this._scope === 'function' ? this._scope() : this._scope;
        const el = typeof scope === 'string' ? document.querySelector(scope) : scope;

        return !el || el.contains(target);
    }
}
