/**
 * The admin app's AJAX transport. `ajaxRequest` returns the raw envelope for
 * the stores; `adminRequest` unwraps it and throws, for pages. Its exports
 * are part of the contract Pro's bundle runs against (BIVOMEDIA_MODULE_API).
 */

import { accessState } from './access.js';
import { $t } from '../shared/i18n.js';
import { keepNoncesFresh } from '@shared/nonceRefresh.js';
import { sendRequest } from '@shared/request.js';

const config = window.BivoMediaConfig || {};
keepNoncesFresh(config, { nonce: 'bivomedia_nonce' });

/**
 * A capability refusal closes the screen app-wide and marks the envelope so
 * toasting callers can stay quiet. A nonce failure is not a refusal.
 */
function noteRefusal(body) {
    if (body?.data?.code === 'forbidden') {
        accessState.revoked = true;
        body.denied = true;
    }
    return body;
}

/**
 * @param {Object}  data
 * @param {boolean} sendEmpty Send an empty array or map as `key=''`, so
 *                            Settings can clear a field PHP would otherwise keep.
 */
function encode(data, sendEmpty) {
    const params = new URLSearchParams({
        action: 'bivomedia_admin_ajax',
        nonce: config.nonce || '',
    });

    Object.entries(data).forEach(([key, value]) => {
        if (Array.isArray(value)) {
            if (!value.length) {
                if (sendEmpty) params.append(key, '');
            } else {
                value.forEach((entry) => params.append(`${key}[]`, entry));
            }
        } else if (value && typeof value === 'object') {
            // Keyed maps go over as key[sub].
            const keys = Object.keys(value);
            if (!keys.length) {
                if (sendEmpty) params.append(key, '');
            } else {
                keys.forEach((sub) => params.append(`${key}[${sub}]`, value[sub]));
            }
        } else if (value !== undefined && value !== null) {
            params.append(key, value);
        }
    });

    return params;
}

/**
 * Call a route and return the raw `{ success, data }` envelope. Always POST,
 * so the nonce stays out of URLs and logs.
 *
 * @param {string} route
 * @param {Object} [data]
 * @returns {Promise<Object>}
 */
export function ajaxRequest(route, data = {}) {
    const params = encode({ route, ...data }, true);

    return sendRequest(config.ajaxUrl, { method: 'POST', body: params })
        .then(readEnvelope)
        .then(noteRefusal);
}

/**
 * The response as a { success, data } envelope. admin-ajax's bare 0 / -1 and
 * non-JSON error pages become a readable failure.
 *
 * @param {Response} response
 * @returns {Promise<Object>}
 */
async function readEnvelope(response) {
    let body = null;

    try {
        body = await response.json();
    } catch {
        body = null;
    }

    if (body && typeof body === 'object') {
        return body;
    }

    let message = response.ok
        ? $t('The server sent an unexpected response.')
        /* translators: %s: HTTP status code */
        : $t('The server returned an error (%s).', response.status);

    if (body === 0 || body === -1) {
        message = $t('Your session has expired. Reload the page and try again.');
    }

    return { success: false, data: { message } };
}

/**
 * ajaxRequest() that never rejects: a network error becomes a failure envelope.
 *
 * @param {string} route
 * @param {Object} [data]
 * @returns {Promise<Object>}
 */
export async function ajaxCall(route, data = {}) {
    try {
        return await ajaxRequest(route, data);
    } catch (error) {
        return { success: false, data: { message: error?.message || $t('The request could not be completed.') } };
    }
}

/**
 * Call a route and return its payload, throwing on failure. Pro routes may
 * also carry `success: false` inside the data.
 *
 * @param {string} route
 * @param {Object} [data]
 * @returns {Promise<Object>}
 */
export async function adminRequest(route, data = {}) {
    const params = encode({ route, ...data }, false);
    const response = await sendRequest(config.ajaxUrl, { method: 'POST', body: params });

    return unwrap(noteRefusal(await readEnvelope(response)));
}

/**
 * adminRequest() as multipart FormData, so a File lands in $_FILES.
 *
 * @param {string} route
 * @param {Object} [data]
 * @returns {Promise<Object>}
 */
export async function adminUpload(route, data = {}) {
    const body = new FormData();
    body.append('action', 'bivomedia_admin_ajax');
    body.append('nonce', config.nonce || '');
    body.append('route', route);

    Object.entries(data).forEach(([key, value]) => {
        if (value !== undefined && value !== null) body.append(key, value);
    });

    const response = await sendRequest(config.ajaxUrl, { method: 'POST', body });

    return unwrap(noteRefusal(await readEnvelope(response)));
}

/** The payload of a successful envelope; otherwise throws its message. */
function unwrap(result) {
    const payload = (result && result.data) || result || {};

    if (!result?.success || payload.success === false) {
        const error = new Error(payload.message || $t('Request failed.'));
        error.denied = Boolean(result?.denied);
        throw error;
    }

    return payload;
}
