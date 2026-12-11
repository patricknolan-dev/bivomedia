/**
 * Shared utility functions for BivoMedia Media Library.
 */
import { flattenTree } from '../shared/folderTree.js';
import { appendParams } from '../shared/formParams.js';
import { $t } from '../shared/i18n.js';
import { sendRequest } from '../shared/request.js';
import { ASSIGN_BATCH_SIZE } from './constants.js';

/**
 * Flatten a nested folder tree into a flat array (walk order).
 */
export function flattenFolders(folders) {
    return flattenTree(folders);
}

/**
 * Flatten folders into a select-friendly list with indentation prefixes.
 */
export function flattenForSelect(folders) {
    // Numeric ids: a <select> bound to these sends what the API expects, and
    // comparisons against activeFolderId (a number) hold without coercion.
    // canManage: false where Pro's access rules mark the folder view-only.
    return flattenTree(folders, (f, depth) => ({ id: safeInt(f.id), name: f.name, prefix: '\u00A0\u00A0'.repeat(depth), canManage: f.can_manage !== false }));
}

const HTML_ESCAPES = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' };

/**
 * Escape a string for innerHTML, in text or inside a quoted attribute.
 */
export function escapeHtml(text) {
    return String(text ?? '').replace(/[&<>"']/g, (ch) => HTML_ESCAPES[ch]);
}

/**
 * Safely parse an integer, returning a fallback on failure.
 */
export function safeInt(value, fallback = 0) {
    const n = parseInt(value, 10);
    return isNaN(n) ? fallback : n;
}

/**
 * Whether the admin is laid out right-to-left (WordPress sets dir on <html>).
 * CSS mirrors itself through logical properties; this is for the pointer and
 * arrow-key maths that CSS cannot reach.
 */
export function isRtl() {
    return document.documentElement.dir === 'rtl';
}

/**
 * Read a boolean flag out of a wp_localize_script() payload.
 *
 * WP_Scripts::localize() casts every scalar to a string, so PHP `true`
 * arrives as '1' and `false` as '' — and '' !== false, so a naive check
 * would read a disabled setting as enabled. Boolean() coerces both forms
 * correctly; `undefined` (key absent) falls back instead.
 */
export function boolFlag(value, fallback = true) {
    return value === undefined ? fallback : Boolean(value);
}

/**
 * Relative luminance (sRGB, 0–1) of a #rrggbb color, per WCAG.
 */
export function luminance(hex) {
    const n = parseInt(hex.slice(1), 16);
    const chan = [(n >> 16) & 255, (n >> 8) & 255, n & 255].map((c) => {
        const s = c / 255;
        return s <= 0.03928 ? s / 12.92 : ((s + 0.055) / 1.055) ** 2.4;
    });
    return 0.2126 * chan[0] + 0.7152 * chan[1] + 0.0722 * chan[2];
}

/**
 * Pick the check/label ink (white or near-black) with the higher WCAG contrast
 * against a swatch color, so a mark drawn on it stays legible at any hue.
 */
export function contrastInk(hex) {
    const l = luminance(hex);
    const whiteRatio = 1.05 / (l + 0.05);
    const darkRatio = (l + 0.05) / (luminance('#1d2327') + 0.05);
    return whiteRatio >= darkRatio ? '#fff' : '#1d2327';
}

/**
 * Tag on the object type a REST call is acting on: JSON body where there is
 * one, query string otherwise. Folder and tag responses are scoped to the
 * calling screen, so every request has to say which screen that is.
 *
 * Returns the URL to use; mutates options.body in place when it is JSON.
 */
export function stampObjectType(url, options, objectType) {
    if (typeof options.body === 'string') {
        try {
            const body = JSON.parse(options.body);
            if (body && typeof body === 'object' && body.object_type === undefined) {
                options.body = JSON.stringify({ ...body, object_type: objectType });
            }
        } catch { /* not JSON — leave it alone */ }
        return url;
    }

    if (url.includes('object_type=')) {
        return url;
    }

    return `${url}${url.includes('?') ? '&' : '?'}object_type=${encodeURIComponent(objectType)}`;
}

const STALE_SESSION_MESSAGE = $t('Your session has expired. Reload the page and try again.');

/**
 * Shape a fetch() response as the { success, message } envelope every caller
 * reads. The plugin's own handlers already answer that way, whatever the
 * status; this covers what arrives when they never ran: WordPress's REST
 * errors ({ code, message }), an expired nonce, or a page that is not JSON
 * at all (a PHP fatal, a maintenance screen, a login redirect).
 *
 * @param {Response} response
 * @returns {Promise<Object>} Always has `success`; failures carry `code`,
 *                            `message` and the HTTP `status`.
 */
export async function decodeResponse(response) {
    let body = null;
    try {
        body = await response.json();
    } catch {
        body = null;
    }

    if (body && typeof body === 'object') {
        if (body.success !== undefined) {
            return body;
        }

        const stale = body.code === 'rest_cookie_invalid_nonce';
        return {
            success: false,
            code:    stale ? 'stale_session' : (body.code || 'error'),
            message: stale ? STALE_SESSION_MESSAGE : (body.message || response.statusText || $t('Request failed.')),
            status:  response.status,
        };
    }

    return {
        success: false,
        code:    response.ok ? 'invalid_response' : 'http_error',
        message: response.ok
            ? $t('The server sent an unexpected response.')
            /* translators: %s: HTTP status code */
            : $t('The server returned an error (%s).', response.status),
        status:  response.status,
    };
}

/**
 * The REST base plus a route that may carry its own query. Without pretty
 * permalinks the base is `index.php?rest_route=/…/`, so the route's `?` has
 * to become `&`, or WordPress reads the query as part of the route (404).
 *
 * @param {string} base REST namespace URL, ending in `/`.
 * @param {string} route Path under it, optionally with `?query`.
 */
export function restEndpoint(base, route) {
    return base.includes('?') ? base + route.replace('?', '&') : base + route;
}

/**
 * Call the plugin's REST API from the sidebar. JSON in and out, nonce'd, and
 * stamped with the object type of the calling screen (see stampObjectType).
 *
 * @param {string} url        Path under bivomedia/v1, e.g. 'folders/12'.
 * @param {Object} [options]  fetch() options; a string body is sent as JSON.
 * @param {string} [objectType]
 * @param {Object} [config]   Where restUrl/restNonce come from: BivoMediaML
 *                            for the sidebar; the media modal passes its own.
 * @returns {Promise<Object>} The { success, ... } envelope, whatever the status
 *                            (see decodeResponse). Rejects only on a network error.
 */
export async function restRequest(url, options = {}, objectType = window.BivoMediaML?.objectType || 'media', config = window.BivoMediaML) {
    // A FormData body (the file upload behind Replace) must not be given a
    // content type: the browser sets multipart/form-data with its boundary.
    const isForm = typeof FormData !== 'undefined' && options.body instanceof FormData;
    // Some hosts and firewalls refuse PUT and DELETE outright. WordPress reads
    // the real method from this header on a POST, as core's apiFetch does.
    const method = (options.method || 'GET').toUpperCase();
    const override = ['PUT', 'PATCH', 'DELETE'].includes(method);
    const merged = {
        ...options,
        method: override ? 'POST' : method,
        credentials: options.credentials || 'same-origin',
        headers: {
            ...(isForm ? {} : { 'Content-Type': 'application/json' }),
            ...(override ? { 'X-HTTP-Method-Override': method } : {}),
            'X-WP-Nonce': config.restNonce,
            ...(options.headers || {}),
        },
    };

    const response = await sendRequest(restEndpoint(config.restUrl, stampObjectType(url, merged, objectType)), merged);
    return decodeResponse(response);
}

/**
 * Move objects into a folder in assign-media requests of ASSIGN_BATCH_SIZE,
 * one after another, adding up the counts. A failed batch stops the rest; the
 * batches before it stay moved, and `sent` lists their ids for Undo.
 *
 * @param {number[]} objectIds
 * @param {number}   folderId
 * @param {Function} send      (body) => Promise of the assign-media reply.
 * @returns {Promise<Object>}  The last reply (tree and counts) with summed
 *                             moved/skipped and `sent`; success false on a failure.
 */
export async function assignInBatches(objectIds, folderId, send) {
    let last = {};
    let moved = 0;
    let skipped = 0;
    const sent = [];

    for (let i = 0; i < objectIds.length; i += ASSIGN_BATCH_SIZE) {
        const batch = objectIds.slice(i, i + ASSIGN_BATCH_SIZE);
        let result;
        try {
            result = await send({ folder_id: folderId, object_ids: batch });
        } catch {
            result = { success: false, message: $t('Network error.') };
        }

        if (!result.success) {
            return { ...last, success: false, message: result.message, moved, skipped, sent };
        }

        last = result;
        moved += Number.isInteger(result.moved) ? result.moved : batch.length;
        skipped += Number.isInteger(result.skipped) ? result.skipped : 0;
        sent.push(...batch);
    }

    return { ...last, success: true, moved, skipped, sent };
}

/**
 * The URL parameters the native list tables filter on. Media keeps the bare
 * names it has always used; every other type is suffixed. PHP builds the same
 * names in PostFolderIntegration and AttachmentQueryFilters::applyTagFilter.
 */
export function listFilterParams(objectType) {
    const suffix = objectType !== 'media' ? `_${objectType}` : '';
    return { folder: `bivomedia_folder${suffix}`, tag: `bivomedia_tag${suffix}` };
}

/**
 * Call one of Pro's admin-ajax routes.
 *
 * Pro answers through wp_send_json_success() and repeats its own success flag
 * inside the payload; both are checked, because either saying no means no.
 *
 * @param {string} route
 * @param {Object} data
 * @param {Object} [config] Where ajaxUrl/nonce come from: BivoMediaML unless a screen has its own.
 * @returns {Promise<Object>} The payload.
 */
export async function proRequest(route, data = {}, config = window.BivoMediaML || {}) {
    const params = new URLSearchParams();

    params.append('action', 'bivomedia_admin_ajax');
    params.append('route', route);
    params.append('nonce', config.nonce || '');

    appendParams(params, data);

    const response = await sendRequest(config.ajaxUrl, { method: 'POST', body: params });
    const result = await decodeResponse(response);
    const payload = result.data || {};

    if (!result.success || !payload.success) {
        const error = new Error(payload.message || result.message || $t('Request failed.'));
        error.code = payload.code || result.code || '';
        throw error;
    }

    return payload;
}
