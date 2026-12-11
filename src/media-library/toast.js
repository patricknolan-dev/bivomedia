/**
 * Body-level toast with optional Undo, shared by the sidebar app and the
 * media-modal sidebar. A new toast replaces the previous one.
 */
import { TIMING } from './constants.js';
import { $t } from '../shared/i18n.js';

let current = null;
let timer = null;

/**
 * Announce to screen readers via wp.a11y, else our own persistent region.
 * A region created already holding its text is often not announced.
 */
function announce(text, assertive) {
    if (typeof window.wp?.a11y?.speak === 'function') {
        window.wp.a11y.speak(text, assertive ? 'assertive' : 'polite');
        return;
    }

    let region = document.getElementById('bivomedia-ml-announcer');

    if (!region) {
        region = document.createElement('div');
        region.id = 'bivomedia-ml-announcer';
        region.className = 'screen-reader-text';
        region.setAttribute('aria-live', 'polite');
        region.setAttribute('aria-atomic', 'true');
        document.body.appendChild(region);
    }

    region.setAttribute('aria-live', assertive ? 'assertive' : 'polite');
    region.textContent = '';
    setTimeout(() => { region.textContent = text; }, TIMING.LIVE_REGION_REFILL_DELAY);
}

export function dismissToast() {
    clearTimeout(timer);
    timer = null;
    if (current && current.parentNode) {
        current.parentNode.removeChild(current);
    }
    current = null;
}

/**
 * @param {string}   message
 * @param {Object}   [options]
 * @param {'success'|'error'} [options.type]
 * @param {string}   [options.title]  Defaults by type.
 * @param {Function} [options.undo]   Shown as an Undo button; the toast stays longer.
 */
export function showToast(message, { type = 'success', title = '', undo = null } = {}) {
    dismissToast();

    const toast = document.createElement('div');
    toast.className = 'bivomedia-ml-toast bivomedia-ml-toast--' + type;

    const close = document.createElement('button');
    close.type = 'button';
    close.className = 'bivomedia-ml-toast-close';
    close.setAttribute('aria-label', $t('Dismiss'));
    close.innerHTML = '<span class="dashicons dashicons-no-alt"></span>';
    close.addEventListener('click', dismissToast);
    toast.appendChild(close);

    const titleEl = document.createElement('div');
    titleEl.className = 'bivomedia-ml-toast-title';
    titleEl.textContent = title || (type === 'error' ? $t('Action failed') : $t('Action performed successfully'));
    toast.appendChild(titleEl);

    const messageEl = document.createElement('div');
    messageEl.className = 'bivomedia-ml-toast-message';
    messageEl.textContent = message;
    toast.appendChild(messageEl);

    if (typeof undo === 'function') {
        const actions = document.createElement('div');
        actions.className = 'bivomedia-ml-toast-actions';
        actions.innerHTML = $t('Click the <strong>Undo</strong> button to reverse the action') + ' ';

        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'bivomedia-ml-toast-undo';
        button.textContent = $t('Undo');
        button.addEventListener('click', () => {
            dismissToast();
            undo();
        });
        actions.appendChild(button);
        toast.appendChild(actions);
    }

    document.body.appendChild(toast);
    current = toast;
    announce(titleEl.textContent + '. ' + message, type === 'error');
    timer = setTimeout(dismissToast, undo ? TIMING.TOAST_UNDO_DURATION : TIMING.TOAST_DURATION);

    return toast;
}
