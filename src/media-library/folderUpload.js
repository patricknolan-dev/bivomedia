/**
 * Uploading a whole directory. Turns a `webkitdirectory` FileList into the
 * directories to create, then posts each file to core's async-upload.php with
 * its folder's `bivomedia_folder_id`, which PHP re-checks.
 */

import { $t } from '../shared/i18n.js';

/** A directory path is only as deep as the server will create. */
export const MAX_UPLOAD_DEPTH = 10;

/**
 * The directory a picked file sits in, relative to the chosen folder.
 *
 * @param {File} file
 * @returns {string} '' for a file at the top of the picked folder.
 */
export function relativeDirOf(file) {
    const full = String(file.webkitRelativePath || file.relativePath || '').replace(/\\/g, '/');
    if (!full) return '';

    const parts = full.split('/').filter(Boolean);
    parts.pop();

    return parts.slice(0, MAX_UPLOAD_DEPTH).join('/');
}

/**
 * Group a picked FileList by the directory each file belongs in.
 *
 * @param {Iterable<File>} files
 * @returns {{ entries: Array<{file: File, dir: string}>, dirs: string[] }}
 */
export function groupByDirectory(files) {
    const entries = [];
    const dirs = new Set();

    for (const file of files) {
        // The picker includes the OS's own housekeeping files.
        if (/^\.|\/\./.test(String(file.webkitRelativePath || file.name))) continue;

        const dir = relativeDirOf(file);
        entries.push({ file, dir });
        if (dir) dirs.add(dir);
    }

    return { entries, dirs: Array.from(dirs) };
}

/**
 * The nonce WP's uploader posts to async-upload.php (printed by wp_enqueue_media()).
 *
 * @returns {string}
 */
export function uploadNonce() {
    const params = window._wpPluploadSettings?.defaults?.multipart_params;

    return String(params?._wpnonce || window.BivoMediaML?.uploadNonce || '');
}

/**
 * Post one file to async-upload.php, filed into `folderId`.
 *
 * @param {File}     file
 * @param {number}   folderId  0 leaves it unfiled.
 * @param {Object}   options
 * @param {string}   options.url     async-upload.php.
 * @param {string}   options.nonce   The media-form nonce.
 * @param {Function} [options.onProgress] Percent 0-100 for this file.
 * @returns {Promise<Object>} The attachment WordPress answers with.
 */
export function uploadOne(file, folderId, { url, nonce, onProgress }) {
    return new Promise((resolve, reject) => {
        const form = new FormData();
        form.append('action', 'upload-attachment');
        form.append('_wpnonce', nonce);
        form.append('async-upload', file, file.name);
        form.append('name', file.name);
        if (folderId > 0) form.append('bivomedia_folder_id', String(folderId));

        const xhr = new XMLHttpRequest();
        xhr.open('POST', url);

        if (typeof onProgress === 'function' && xhr.upload) {
            xhr.upload.onprogress = (event) => {
                if (event.lengthComputable) onProgress(Math.round((event.loaded / event.total) * 100));
            };
        }

        xhr.onload = () => {
            let payload;
            try {
                payload = JSON.parse(xhr.responseText);
            } catch {
                reject(new Error($t('The server did not answer with an upload.')));
                return;
            }

            if (!payload || payload.success !== true) {
                reject(new Error(payload?.data?.message || $t('Upload failed.')));
                return;
            }

            resolve(payload.data);
        };

        xhr.onerror = () => reject(new Error($t('The upload could not be sent.')));
        xhr.send(form);
    });
}
