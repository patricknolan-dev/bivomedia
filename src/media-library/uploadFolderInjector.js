/**
 * Files new uploads into the current folder by wrapping XMLHttpRequest
 * open/send to append bivomedia_folder_id to async-upload.php requests.
 * Don't patch wp.Uploader.prototype instead: it breaks WP's native uploader.
 */

const sources = [];
let installed = false;

function isAsyncUploadUrl(url) {
    try {
        const parsed = new URL(url, window.location.href);
        return parsed.origin === window.location.origin && /\/async-upload\.php$/.test(parsed.pathname);
    } catch {
        return false;
    }
}

/** The first source answering above 0. */
function targetFolderId() {
    for (const source of sources) {
        const id = Number(source()) || 0;
        if (id > 0) return id;
    }
    return 0;
}

/**
 * @param {Function} getFolderId Returns the folder id to file into, or 0.
 */
export function installUploadFolderInjector(getFolderId) {
    sources.push(getFolderId);

    if (installed || typeof XMLHttpRequest === 'undefined') return;
    installed = true;

    const origOpen = XMLHttpRequest.prototype.open;
    const origSend = XMLHttpRequest.prototype.send;

    // url may be a URL object; stringify so send() can't throw on it.
    XMLHttpRequest.prototype.open = function (method, url) {
        this._bivomediaUploadUrl = String(url);
        return origOpen.apply(this, arguments);
    };

    XMLHttpRequest.prototype.send = function (data) {
        const folderId = targetFolderId();
        // Keep a folder the request already names (directory upload).
        if (folderId > 0
            && isAsyncUploadUrl(this._bivomediaUploadUrl)
            && data instanceof FormData
            && !data.has('bivomedia_folder_id')) {
            data.append('bivomedia_folder_id', String(folderId));
        }
        return origSend.apply(this, arguments);
    };
}
