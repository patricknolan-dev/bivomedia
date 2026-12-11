/**
 * Folder sidebar for WordPress's media modal: filter the grid by folder, and
 * file selected items by dragging or with the move select.
 */
import './scss/media-modal.scss';
import { escapeHtml, restRequest, assignInBatches } from './utils.js';
import { DEFAULT_FOLDER_COLOR, TIMING } from './constants.js';
import { flattenTree as flatten } from '../shared/folderTree.js';
import { installUploadFolderInjector } from './uploadFolderInjector.js';
import { waitFor } from '../shared/waitFor.js';
import { showToast as showToastCard } from './toast.js';
import { makeDraggable } from './dragSource.js';
import { keepNoncesFresh } from '../shared/nonceRefresh.js';
import { $t, $_n } from '../shared/i18n.js';
import { formatCount } from '../shared/format.js';

(function () {
    'use strict';

    if (!window.BivoMediaModal) return;

    var config = window.BivoMediaModal;
    keepNoncesFresh(config, { restNonce: 'wp_rest' });
    var activeFolderId = 0;
    var currentSidebarEl = null;
    var currentBrowser = null;

    // Keep in step with the strip layout in media-modal.scss.
    var STRIP_QUERY = '(max-width: 640px)';

    function showToast(title, message, undoFn, type) {
        showToastCard(message, { type: type || 'success', title: title, undo: undoFn || null });
    }

    installUploadFolderInjector(function () { return activeFolderId; });

    // Same paths as the sidebar's ModernIcon set.
    var BIVOMEDIA_ICON_PATHS = {
        images: '<rect x="3" y="5" width="18" height="14" rx="3"></rect><circle cx="8.5" cy="10.5" r="1.5"></circle><path d="m21 15-4.5-4.5L7 19"></path>',
        inbox: '<path d="M4 4h16v12H4z"></path><path d="M4 16l4-5h8l4 5"></path><path d="M9 16h6"></path>',
        folder: '<path d="M3 7.5A2.5 2.5 0 0 1 5.5 5H10l2 2h6.5A2.5 2.5 0 0 1 21 9.5v7A2.5 2.5 0 0 1 18.5 19h-13A2.5 2.5 0 0 1 3 16.5z"></path>',
        lock: '<rect x="5" y="10" width="14" height="10" rx="2"></rect><path d="M8 10V7a4 4 0 0 1 8 0v3"></path>',
    };

    // The modal has no password prompt, so locked folders are refused.
    function isLocked(folderId) {
        for (var i = 0; i < config.folders.length; i++) {
            if (config.folders[i].id === folderId) return Boolean(config.folders[i].locked);
        }
        return false;
    }

    function refuseLocked() {
        showToast($t('Folder locked'), $t('Unlock this folder in the Media Library first.'), null, 'error');
    }

    // The icon inherits the row's color unless `color` pins one.
    function bivomediaIcon(name, color) {
        var style = 'width:16px;height:16px;flex-shrink:0;margin-inline-end:6px;';
        // Re-validated because it goes into markup.
        if (color && /^#[0-9a-f]{6}$/i.test(color)) style += 'color:' + color + ';';
        return '<svg class="bivomedia-modal-folder-icon" viewBox="0 0 24 24" fill="none" '
            + 'stroke="currentColor" stroke-width="2" stroke-linecap="round" '
            + 'stroke-linejoin="round" aria-hidden="true" focusable="false" '
            + 'style="' + style + '">' + (BIVOMEDIA_ICON_PATHS[name] || BIVOMEDIA_ICON_PATHS.folder) + '</svg>';
    }

    function refreshAfterUpload() {
        if (!config.restUrl) return;

        request('folders', { method: 'GET' }).then(function (data) {
            if (!data.success) return;
            applyTreeResponse(data);
        }).catch(function () {
            // The counts stay as they were.
        });

        if (currentBrowser && currentBrowser.collection) {
            currentBrowser.collection.props.set({ ignore: +new Date() });
        }
    }

    function request(path, options) {
        return restRequest(path, options, 'media', config);
    }

    // Folder endpoints answer with the refreshed tree and counts.
    function applyTreeResponse(data) {
        config.totalMedia = data.totalMedia;
        config.uncategorizedCount = data.uncategorizedCount;
        config.folders = flattenTree(data.folders);

        if (currentSidebarEl) {
            updateSidebarCounts(currentSidebarEl);
        }
    }

    // Same shape PHP localizes in BivoMediaModal.folders.
    function flattenTree(tree) {
        return flatten(tree, function (node, depth) {
            return {
                id: parseInt(node.id, 10),
                name: node.name,
                depth: depth,
                color: node.color,
                count: parseInt(node.item_count || 0, 10),
                locked: Boolean(node.is_locked && !node.is_unlocked)
            };
        });
    }

    function updateSidebarCounts(sidebarEl) {
        var allItem = sidebarEl.querySelector('[data-folder-id="0"] .bivomedia-modal-folder-count');
        if (allItem) allItem.textContent = formatCount(config.totalMedia);

        var uncatItem = sidebarEl.querySelector('[data-folder-id="-1"] .bivomedia-modal-folder-count');
        if (uncatItem) uncatItem.textContent = formatCount(config.uncategorizedCount);

        for (var i = 0; i < config.folders.length; i++) {
            var f = config.folders[i];
            var item = sidebarEl.querySelector('[data-folder-id="' + f.id + '"]');
            if (!item) continue;
            item.classList.toggle('is-locked', Boolean(f.locked));
            if (f.locked) {
                item.setAttribute('aria-disabled', 'true');
            } else {
                item.removeAttribute('aria-disabled');
            }
            var countEl = item.querySelector('.bivomedia-modal-folder-count');
            if (f.count > 0) {
                if (countEl) {
                    countEl.textContent = formatCount(f.count);
                } else {
                    var span = document.createElement('span');
                    span.className = 'bivomedia-modal-folder-count';
                    span.textContent = formatCount(f.count);
                    item.appendChild(span);
                }
            } else if (countEl) {
                countEl.remove();
            }
        }
    }

    // callback(error, result); after a failure, result.sent holds the ids that moved.
    function assignMedia(ids, folderId, callback) {
        assignInBatches(ids, folderId, function (body) {
            return request('assign-media', { method: 'POST', body: JSON.stringify(body) });
        }).then(function (result) {
            if (result.sent.length) {
                applyTreeResponse(result);
            }
            callback(result.success ? null : (result.message || $t('Move failed.')), result);
        });
    }

    function setupDragDrop(sidebarEl, browser) {
        var attachmentsContainer = browser.el?.querySelector('.attachments');
        if (!attachmentsContainer) return;

        function makeItemsDraggable() {
            makeDraggable(attachmentsContainer.querySelectorAll('.attachment:not([data-bivomedia-modal-drag])'), {
                marker: 'data-bivomedia-modal-drag',
                selectedEls: function () {
                    return attachmentsContainer.querySelectorAll('.attachment.selected, .attachment[aria-checked="true"]');
                },
                thumbOf: function (el) { return el.querySelector('.thumbnail img, img'); },
                onStart: function (el) { el.style.opacity = '0.4'; },
                onEnd: function (el) {
                    el.style.opacity = '';
                    var dragOver = sidebarEl.querySelector('.bivomedia-modal-folder-item.drag-over');
                    if (dragOver) dragOver.classList.remove('drag-over');
                },
            });
        }

        makeItemsDraggable();

        // Infinite scroll and re-renders add tiles; wire them once per frame.
        var pending = false;
        if (browser.bivomediaGridObserver) browser.bivomediaGridObserver.disconnect();
        var gridObserver = new MutationObserver(function () {
            if (pending) return;
            pending = true;
            requestAnimationFrame(function () {
                pending = false;
                makeItemsDraggable();
            });
        });
        gridObserver.observe(attachmentsContainer, { childList: true, subtree: true });

        // Disconnected in the browser's dispose(); a closed frame may reopen.
        browser.bivomediaGridObserver = gridObserver;

        // Uncategorized takes a drop; All Media (0) doesn't.
        function dropTarget(e) {
            var item = e.target.closest('.bivomedia-modal-folder-item');
            return item && parseInt(item.getAttribute('data-folder-id'), 10) !== 0 ? item : null;
        }

        sidebarEl.addEventListener('dragover', function (e) {
            var item = dropTarget(e);
            if (!item) return;
            e.preventDefault();
            e.dataTransfer.dropEffect = 'move';
            var prev = sidebarEl.querySelector('.bivomedia-modal-folder-item.drag-over');
            if (prev && prev !== item) prev.classList.remove('drag-over');
            item.classList.add('drag-over');
        });

        sidebarEl.addEventListener('dragleave', function (e) {
            var item = e.target.closest('.bivomedia-modal-folder-item');
            if (item) item.classList.remove('drag-over');
        });

        sidebarEl.addEventListener('drop', function (e) {
            e.preventDefault();
            document.body.classList.remove('bivomedia-ml-internal-drag');
            var item = dropTarget(e);
            if (!item) return;
            item.classList.remove('drag-over');

            var data;
            try { data = JSON.parse(e.dataTransfer.getData('text/plain')); } catch (err) { return; }
            if (!data || !data.ids || !data.ids.length) return;

            moveToFolder(sidebarEl, browser, data.ids.slice(), parseInt(item.getAttribute('data-folder-id'), 10));
        });
    }

    /**
     * File items into a folder (-1 is Uncategorized), from a drop or the move select.
     */
    function moveToFolder(sidebarEl, browser, movedIds, folderId) {
        if (isLocked(folderId)) {
            refuseLocked();
            return;
        }

        var item = sidebarEl.querySelector('.bivomedia-modal-folder-item[data-folder-id="' + folderId + '"]');

        // Undo target: Uncategorized (-1) is 0 to the API. All Media (0)
        // mixes folders, so there is nothing single to undo back to.
        var sourceFolderId = Math.max(0, activeFolderId);
        var canUndo = activeFolderId !== 0;

        var destName = $t('Uncategorized');
        for (var fi = 0; fi < config.folders.length; fi++) {
            if (config.folders[fi].id === folderId) {
                destName = config.folders[fi].name;
                break;
            }
        }

        var spinner = setTimeout(function () {
            if (item) item.classList.add('is-dropping');
        }, TIMING.BUSY_SPINNER_DELAY);

        assignMedia(movedIds, Math.max(0, folderId), function (err, result) {
            clearTimeout(spinner);
            if (item) item.classList.remove('is-dropping');

            if (result.sent.length && browser.collection) {
                browser.collection.props.set({ ignore: +new Date() });
            }

            // Undo returns what was sent: everything, or the batches before a failure.
            var undoMove = canUndo && result.sent.length
                ? function () {
                    assignMedia(result.sent, sourceFolderId, function (undoErr, undoResult) {
                        if (undoResult.sent.length && browser.collection) {
                            browser.collection.props.set({ ignore: +new Date() });
                        }
                        if (undoErr) {
                            showToast($t('Undo failed'), String(undoErr), null, 'error');
                        }
                    });
                }
                : null;

            if (err) {
                showToast(
                    $t('Move failed'),
                    result.sent.length
                        /* translators: 1: number of items moved, 2: number of items asked for, 3: error message */
                        ? $_n('Moved %1$s of %2$s item, then the move stopped: %3$s', 'Moved %1$s of %2$s items, then the move stopped: %3$s', movedIds.length, formatCount(result.moved), formatCount(movedIds.length), String(err))
                        : String(err),
                    undoMove,
                    'error'
                );
                return;
            }

            var count = result.moved;
            var skipped = result.skipped;
            showToast(
                $_n('Item moved', 'Items moved', count),
                /* translators: 1: number of items, 2: folder name */
                $_n('%1$s item moved to "%2$s".', '%1$s items moved to "%2$s".', count, formatCount(count), destName)
                    /* translators: %s: number of items skipped */
                    + (skipped ? ' ' + $t('%s skipped.', skipped) : ''),
                undoMove
            );
        });
    }

    /**
     * Keyboard-friendly alternative to dragging, shown while items are selected.
     */
    function setupMoveSelect(sidebarEl, browser) {
        var selection = browser.options && browser.options.selection;
        var bar = sidebarEl.querySelector('.bivomedia-modal-move');
        if (!selection || !bar) return;

        var label = bar.querySelector('.bivomedia-modal-move-label');
        var select = bar.querySelector('select');

        function fillOptions() {
            var html = '<option value="" selected>' + escapeHtml($t('Choose a folder…')) + '</option><option value="-1">' + escapeHtml($t('Uncategorized')) + '</option>';
            for (var i = 0; i < config.folders.length; i++) {
                var f = config.folders[i];
                if (f.locked) continue;
                html += '<option value="' + (Number(f.id) || 0) + '">'
                    + new Array((Number(f.depth) || 0) + 1).join('— ') + escapeHtml(f.name) + '</option>';
            }
            select.innerHTML = html;
        }

        function sync() {
            // WP rebuilds the pane on tab switches; unbind a stale bar.
            if (!sidebarEl.isConnected) {
                selection.off(null, sync);
                return;
            }
            var n = selection.length;
            bar.hidden = !n;
            if (n) {
                /* translators: %s: number of selected items */
                label.textContent = $t('Move %s selected to', n);
                fillOptions();
            }
        }

        select.addEventListener('change', function () {
            if (select.value === '') return;
            var folderId = parseInt(select.value, 10);
            select.value = '';
            moveToFolder(sidebarEl, browser, selection.pluck('id'), folderId);
        });

        selection.on('add remove reset', sync);
        sync();
    }

    // Listbox with a roving tabindex; see onSidebarKeydown().
    function optionAttrs(selected) {
        return ' role="option" aria-selected="' + (selected ? 'true' : 'false') + '" tabindex="' + (selected ? '0' : '-1') + '"';
    }

    function buildSidebarHtml() {
        var html = '<div class="bivomedia-modal-sidebar">'
            + '<div class="bivomedia-modal-folder-list" role="listbox" aria-label="' + escapeHtml($t('Folders')) + '">';

        html += '<div class="bivomedia-modal-folder-item active" data-folder-id="0"' + optionAttrs(true) + '>';
        html += bivomediaIcon('images');
        html += '<span class="bivomedia-modal-folder-name">' + escapeHtml($t('All Media')) + '</span>';
        html += '<span class="bivomedia-modal-folder-count">' + formatCount(config.totalMedia) + '</span>';
        html += '</div>';

        html += '<div class="bivomedia-modal-folder-item" data-folder-id="-1"' + optionAttrs(false) + '>';
        html += bivomediaIcon('inbox');
        html += '<span class="bivomedia-modal-folder-name">' + escapeHtml($t('Uncategorized')) + '</span>';
        html += '<span class="bivomedia-modal-folder-count">' + formatCount(config.uncategorizedCount) + '</span>';
        html += '</div>';

        html += '<div class="bivomedia-modal-separator" role="presentation"></div>';

        if (config.folders && config.folders.length) {
            for (var i = 0; i < config.folders.length; i++) {
                var f = config.folders[i];
                var indent = (Number(f.depth) || 0) * 16;
                // Only the name is a string; it is escaped.
                html += '<div class="bivomedia-modal-folder-item' + (f.locked ? ' is-locked' : '') + '" data-folder-id="' + (Number(f.id) || 0) + '" style="padding-inline-start:' + (12 + indent) + 'px;"' + optionAttrs(false) + (f.locked ? ' aria-disabled="true"' : '') + '>';
                html += bivomediaIcon(f.locked ? 'lock' : 'folder', f.color || DEFAULT_FOLDER_COLOR);
                html += '<span class="bivomedia-modal-folder-name">' + escapeHtml(f.name)
                    + (f.locked ? '<span class="screen-reader-text"> ' + escapeHtml($t('(locked)')) + '</span>' : '') + '</span>';
                if (Number(f.count) > 0) {
                    html += '<span class="bivomedia-modal-folder-count">' + formatCount(f.count) + '</span>';
                }
                html += '</div>';
            }
        }

        html += '</div>';

        if (config.canManage) {
            html += '<label class="bivomedia-modal-move" hidden>'
                + '<span class="bivomedia-modal-move-label"></span>'
                + '<select class="bivomedia-modal-move-select"></select>'
                + '</label>';
        }

        html += '</div>';
        return html;
    }

    function markSelected(sidebarEl, row) {
        var rows = sidebarEl.querySelectorAll('.bivomedia-modal-folder-item');
        for (var i = 0; i < rows.length; i++) {
            var on = rows[i] === row;
            rows[i].classList.toggle('active', on);
            rows[i].setAttribute('aria-selected', on ? 'true' : 'false');
            rows[i].setAttribute('tabindex', on ? '0' : '-1');
        }
    }

    // Arrows only move focus; opening a folder runs a query, so it waits for Enter/Space.
    function onSidebarKeydown(e) {
        var row = e.target.closest('.bivomedia-modal-folder-item');
        if (!row || e.altKey || e.ctrlKey || e.metaKey) return;

        if (e.key === 'Enter' || e.key === ' ') {
            e.preventDefault();
            row.click();
            return;
        }

        var rows = Array.prototype.slice.call(e.currentTarget.querySelectorAll('.bivomedia-modal-folder-item'));
        var index = rows.indexOf(row);
        var keys = {
            ArrowDown: rows[index + 1],
            ArrowUp: rows[index - 1],
            Home: rows[0],
            End: rows[rows.length - 1]
        };
        // On phones the list is a sideways strip, so Left/Right move too.
        if (window.matchMedia(STRIP_QUERY).matches) {
            var rtl = document.documentElement.dir === 'rtl';
            keys[rtl ? 'ArrowLeft' : 'ArrowRight'] = rows[index + 1];
            keys[rtl ? 'ArrowRight' : 'ArrowLeft'] = rows[index - 1];
        }
        var next = keys[e.key];

        if (!next) return;

        e.preventDefault();
        row.setAttribute('tabindex', '-1');
        next.setAttribute('tabindex', '0');
        next.focus();
    }

    function injectSidebar(browser) {
        var el = browser.el || browser.$el?.[0];
        if (!el) return;

        var frameContent = el.closest('.media-frame-content');
        if (!frameContent) return;
        if (frameContent.querySelector('.bivomedia-modal-sidebar')) return;

        var sidebar = document.createElement('div');
        sidebar.innerHTML = buildSidebarHtml();
        var sidebarEl = sidebar.firstChild;

        frameContent.insertBefore(sidebarEl, frameContent.firstChild);
        frameContent.classList.add('bivomedia-modal-has-sidebar');

        currentSidebarEl = sidebarEl;
        currentBrowser = browser;

        // WP rebuilds .media-frame-content on tab switches; restore the
        // active folder, or reset if it's gone.
        var activeRow = activeFolderId
            ? sidebarEl.querySelector('.bivomedia-modal-folder-item[data-folder-id="' + activeFolderId + '"]')
            : null;
        if (activeRow) {
            markSelected(sidebarEl, activeRow);
            if (browser.collection && browser.collection.props) {
                browser.collection.props.set({ bivomedia_folder_id: activeFolderId });
            }
        } else {
            activeFolderId = 0;
        }

        sidebarEl.addEventListener('click', function (e) {
            var item = e.target.closest('.bivomedia-modal-folder-item');
            if (!item) return;

            var folderId = parseInt(item.getAttribute('data-folder-id'), 10);
            if (isLocked(folderId)) {
                refuseLocked();
                return;
            }
            activeFolderId = folderId;
            markSelected(sidebarEl, item);

            if (browser.collection && browser.collection.props) {
                browser.collection.props.set({
                    bivomedia_folder_id: folderId || undefined
                });
            }
        });

        sidebarEl.addEventListener('keydown', onSidebarKeydown);

        // Browse-only users (Pro's access rules) can't move.
        if (config.canManage) {
            setupDragDrop(sidebarEl, browser);
            setupMoveSelect(sidebarEl, browser);
        }

        listenForUploads();
    }

    // Once per page: the queue outlives every modal.
    var uploadsListened = false;

    function listenForUploads() {
        if (uploadsListened) return;
        if (typeof wp === 'undefined' || !wp.Uploader || !wp.Uploader.queue) return;

        uploadsListened = true;
        wp.Uploader.queue.on('reset', function () {
            setTimeout(refreshAfterUpload, TIMING.MODAL_UPLOAD_SETTLE);
        });
    }

    function init() {
        if (typeof wp === 'undefined' || !wp.media || !wp.media.view || !wp.media.view.AttachmentsBrowser) {
            return false;
        }

        var OriginalBrowser = wp.media.view.AttachmentsBrowser;

        wp.media.view.AttachmentsBrowser = OriginalBrowser.extend({
            initialize: function () {
                OriginalBrowser.prototype.initialize.apply(this, arguments);
                var self = this;
                this.on('ready', function () { injectSidebar(self); });
                setTimeout(function () { injectSidebar(self); }, TIMING.MODAL_INJECT_DELAY);
            },

            // WordPress disposes the browser when it replaces the frame content.
            dispose: function () {
                if (this.bivomediaGridObserver) {
                    this.bivomediaGridObserver.disconnect();
                    this.bivomediaGridObserver = null;
                }
                return OriginalBrowser.prototype.dispose.apply(this, arguments);
            }
        });

        return true;
    }

    // wp.media may not be defined yet when this runs; keep trying briefly.
    waitFor(init, { interval: TIMING.MODAL_INIT_POLL, maxAttempts: TIMING.MODAL_INIT_MAX_ATTEMPTS });
})();
