import { $t } from './i18n.js';

/**
 * fetch(), but a request that never reached the server (offline, DNS, a
 * blocked or reset connection) rejects with a message people can act on
 * instead of the browser's own "Failed to fetch". An aborted request is
 * rethrown as is, so callers can still tell it apart by its name.
 *
 * @param {string} url
 * @param {Object} [options] fetch() options.
 * @returns {Promise<Response>}
 */
export async function sendRequest(url, options) {
    try {
        return await fetch(url, options);
    } catch (error) {
        if (error?.name === 'AbortError') {
            throw error;
        }

        const offline = new Error($t('Couldn\'t reach the server. Check your connection and try again.'));
        offline.code = 'network';
        offline.cause = error;
        throw offline;
    }
}
