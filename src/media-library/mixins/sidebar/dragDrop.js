import { safeInt, assignInBatches } from '../../utils.js';
import { DEFAULT_FOLDER_COLOR, STORAGE_KEYS, TIMING } from '../../constants.js';
import { makeDraggable, dragSelection, startInternalDrag, endInternalDrag } from '../../dragSource.js';

/**
 * A list table's Folder cell, as PostFolderIntegration::renderFolderColumn()
 * prints it: a colour dot and the name, or a dash for no folder.
 */
function folderLabel(folder) {
    if (!folder) {
        const dash = document.createElement('span');
        dash.style.color = '#a7aaad';
        dash.textContent = '—';
        return dash;
    }

    const label = document.createElement('span');
    label.style.cssText = 'display:inline-flex;align-items:center;gap:4px;margin-inline-end:6px;';
    const dot = document.createElement('span');
    dot.style.cssText = 'width:10px;height:10px;border-radius:50%;display:inline-block;flex-shrink:0;';
    dot.style.background = folder.color || DEFAULT_FOLDER_COLOR;
    label.append(dot, String(folder.name));
    return label;
}

/**
 * Moving media into folders: drag sources on the grid and list rows,
 * drops on the tree, the bulk-move select, and Undo.
 *
 * Sidebar (App.vue) mixin: data(), watchers and lifecycle hooks stay there.
 */
export default {
    methods: {
        /**
         * Move items into a folder (0 = out of every folder) and refresh
         * everything that shows the result.
         *
         * @param {number[]} objectIds
         * @param {number}   folderId
         * @param {Object}   [options]
         * @param {string}   [options.failMessage]
         * @param {boolean}  [options.undo=true] Offer an Undo on the toast.
         */
        async moveItemsToFolder(objectIds, folderId, { failMessage = this.$t('Move failed'), undo = true } = {}) {
            // The server refuses a move into a locked folder; unlock, then retry.
            const target = folderId > 0 ? this.findFolderById(folderId) : null;
            if (target?.is_locked && !target.is_unlocked) {
                this.openUnlockFolderModal(target, () => this.moveItemsToFolder(objectIds, folderId, { failMessage, undo }));
                return;
            }

            // Undo needs one folder to send items back to. Uncategorized (-1)
            // maps to folder 0; All Media (0) and smart views (< -1) mix folders.
            const sourceFolderId = Math.max(0, safeInt(this.activeFolderId));
            const canUndo = undo && this.activeFolderId !== 0 && this.activeFolderId >= -1;

            const result = await assignInBatches(objectIds, folderId, (body) => this.apiRequest('assign-media', {
                method: 'POST',
                body: JSON.stringify(body),
            }));

            // Undo returns what was sent: everything, or the batches before a failure.
            const undoMove = canUndo && result.sent.length
                ? () => this.moveItemsToFolder(result.sent, sourceFolderId, { failMessage: this.$t('Undo failed'), undo: false })
                : null;

            // A list table is updated in place when the outcome is certain;
            // otherwise it reloads and the toast moves to the next page load.
            const reloadList = this.isListMode && result.sent.length > 0
                && !(result.success && !result.skipped && this.applyMoveToListRows(result.sent, folderId));
            const notify = (message, type, withUndo) => {
                if (reloadList) {
                    this.stashToast(message, type, withUndo ? { ids: result.sent, folderId: sourceFolderId } : null);
                } else {
                    this.showToast(message, type, withUndo ? undoMove : null);
                }
            };

            if (result.sent.length) {
                this.updateFromResponse(result);
                if (!this.isListMode) this.reloadMediaGrid();
            }

            if (!result.success) {
                const reason = result.message || failMessage;
                notify(
                    result.sent.length
                        /* translators: 1: number of items moved, 2: number of items asked for, 3: error message */
                        ? this.$_n('Moved %1$s of %2$s item, then the move stopped: %3$s', 'Moved %1$s of %2$s items, then the move stopped: %3$s', objectIds.length, this.$formatCount(result.moved), this.$formatCount(objectIds.length), reason)
                        : reason,
                    'error',
                    undo && undoMove,
                );
            } else if (!undo) {
                notify(this.$t('Move undone successfully.'), 'success', false);
            } else {
                const destFolder = this.findFolderById(folderId);
                // Folder 0 is no folder: the items went to Uncategorized.
                const destName = destFolder ? destFolder.name : (folderId === 0 ? this.$t('Uncategorized') : this.$t('folder'));
                // The server skips items the user may not move (type mismatch,
                // no edit right, locked source folder) and says how many.
                const count = result.moved;
                const skipped = result.skipped;
                notify(
                    /* translators: 1: number of items, 2: folder name */
                    this.$_n('%1$s item moved to "%2$s".', '%1$s items moved to "%2$s".', count, this.$formatCount(count), destName)
                        /* translators: %s: number of items skipped */
                        + (skipped ? ' ' + this.$t('%s skipped.', skipped) : ''),
                    'success',
                    Boolean(undoMove),
                );
            }

            if (reloadList) window.location.reload();
        },

        stashToast(message, type, undo) {
            try {
                sessionStorage.setItem(STORAGE_KEYS.PENDING_TOAST, JSON.stringify({ message, type, undo, at: Date.now() }));
            } catch { /* the toast is lost with the reload, nothing worse */ }
        },

        /**
         * Show a move in the list table without a reload: rows that left the
         * open folder go, the rest get the new Folder label.
         *
         * @return {boolean} False when only a reload can show the result: a
         *                   smart view, a row not on this page, or a page left empty.
         */
        applyMoveToListRows(ids, folderId) {
            const view = safeInt(this.activeFolderId);
            if (view < -1 && !this.activeTagId) return false;

            const rows = ids.map(id => document.getElementById('post-' + id));
            if (rows.some(row => !row)) return false;

            const stays = this.activeTagId > 0 || view === 0
                || (view === -1 ? folderId === 0 : folderId === view);
            const remaining = document.querySelectorAll('#the-list tr[id^="post-"]').length - rows.length;
            if (!stays && remaining < 1) return false;

            const folder = folderId > 0 ? this.findFolderById(folderId) : null;
            rows.forEach(row => {
                const checkbox = row.querySelector('.check-column input[type="checkbox"]');
                if (checkbox) checkbox.checked = false;

                if (!stays) {
                    row.remove();
                    return;
                }
                const cell = row.querySelector('td.column-bivomedia_folder');
                if (cell) cell.replaceChildren(folderLabel(folder));
            });

            if (!stays) {
                document.querySelectorAll('.displaying-num').forEach(el => {
                    const total = safeInt(el.textContent.replace(/\D/g, ''), -1);
                    /* translators: %s: number of items in the list */
                    if (total >= rows.length) el.textContent = this.$_n('%s item', '%s items', total - rows.length, this.$formatCount(total - rows.length));
                });
            }
            const checked = document.querySelectorAll('.wp-list-table tbody .check-column input:checked');
            if (!checked.length) {
                document.querySelectorAll('.wp-list-table thead .check-column input, .wp-list-table tfoot .check-column input')
                    .forEach(cb => { cb.checked = false; });
            }
            this.selectedMediaIds = Array.from(checked).map(cb => safeInt(cb.value)).filter(id => id > 0);
            return true;
        },

        /** Show a toast a list-table move left for this page load. */
        showStashedToast() {
            let stashed = null;
            try {
                stashed = JSON.parse(sessionStorage.getItem(STORAGE_KEYS.PENDING_TOAST) || 'null');
                sessionStorage.removeItem(STORAGE_KEYS.PENDING_TOAST);
            } catch { /* ignore */ }

            if (!stashed || typeof stashed.message !== 'string' || Date.now() - safeInt(stashed.at) > TIMING.STASHED_TOAST_MAX_AGE) {
                return;
            }

            const undo = stashed.undo && Array.isArray(stashed.undo.ids)
                ? () => this.moveItemsToFolder(stashed.undo.ids.map(id => safeInt(id)).filter(id => id > 0), safeInt(stashed.undo.folderId), { failMessage: this.$t('Undo failed'), undo: false })
                : null;

            this.showToast(stashed.message, stashed.type === 'error' ? 'error' : 'success', undo);
        },

        clearInternalDragClass() {
            endInternalDrag();
        },

        // ── Bulk Move ──

        async executeBulkMove() {
            if (this.bulkMoveTarget < 0 || !this.selectedMediaIds.length) return;

            const ids = this.selectedMediaIds.map(id => safeInt(id)).filter(id => id > 0);
            const folderId = this.bulkMoveTarget;
            this.bulkMoveTarget = -1;

            await this.moveItemsToFolder(ids, folderId);
        },

        // ── Drag and Drop ──

        setupDragAndDrop() {
            if (this.isListMode) {
                this.makeListRowsDraggable();
                // Quick Edit swaps in a fresh row from the server, which has no
                // handle cell; without one its columns shift a place left.
                const list = document.getElementById('the-list');
                if (list && !this._dragObserver) {
                    this._dragObserver = new MutationObserver(this.coalesce(() => this.makeListRowsDraggable()));
                    this._dragObserver.observe(list, { childList: true });
                }
                return;
            }

            // The grid renders async, so retry for the container. Observe the
            // frame, not the content pane: WP replaces the pane's nodes wholesale
            // and an observer on a replaced node sees nothing.
            let retries = 0;

            const tryObserve = () => {
                const mediaContent =
                    document.querySelector('.media-frame') ||
                    document.querySelector('.media-frame-content') ||
                    document.querySelector('.attachments-browser') ||
                    document.getElementById('wp-media-grid');

                if (mediaContent && !this._dragObserver) {
                    this._dragObserver = new MutationObserver(this.coalesce(() => this.makeAttachmentsDraggable()));
                    this._dragObserver.observe(mediaContent, { childList: true, subtree: true });
                    this.makeAttachmentsDraggable();
                } else if (!mediaContent && retries < TIMING.DRAG_OBSERVER_MAX_RETRIES) {
                    retries++;
                    this._dragRetryTimer = setTimeout(tryObserve, TIMING.DRAG_OBSERVER_RETRY_INTERVAL);
                }
            };

            tryObserve();
        },

        makeListRowsDraggable() {
            if (!this.canManageFolders) return;
            document.querySelectorAll('.wp-list-table thead tr, .wp-list-table tfoot tr').forEach(headerRow => {
                if (headerRow.querySelector('.bivomedia-drag-handle-th')) return;
                const th = document.createElement('th');
                th.className = 'bivomedia-drag-handle-th';
                th.innerHTML = '<span class="dashicons dashicons-move" style="font-size:14px;width:14px;height:14px;color:#a7aaad;"></span>';
                const firstTh = headerRow.querySelector('.check-column');
                if (firstTh) headerRow.insertBefore(th, firstTh);
            });

            const rows = document.querySelectorAll('.wp-list-table tbody tr:not([data-bivomedia-draggable])');
            rows.forEach(row => {
                const checkbox = row.querySelector('.check-column input[type="checkbox"]');
                if (!checkbox) return;
                const id = checkbox.value;
                if (!id) return;

                row.setAttribute('data-bivomedia-draggable', 'true');
                row.setAttribute('draggable', 'true');

                const checkCol = row.querySelector('.check-column');
                if (checkCol && !row.querySelector('.bivomedia-drag-handle')) {
                    const handleTd = document.createElement('td');
                    handleTd.className = 'bivomedia-drag-handle';
                    handleTd.innerHTML = '<span class="dashicons dashicons-move"></span>';
                    row.insertBefore(handleTd, checkCol);
                }

                row.addEventListener('dragstart', (e) => {
                    const checked = document.querySelectorAll('.wp-list-table tbody .check-column input:checked');
                    const ids = dragSelection(id, checked, cb => cb.value);

                    startInternalDrag(e, ids, row.querySelector('.media-icon img'));
                    row.style.opacity = '0.4';
                });

                row.addEventListener('dragend', () => {
                    row.style.opacity = '';
                    endInternalDrag();
                });
            });
        },

        makeAttachmentsDraggable() {
            if (!this.canManageFolders) return;

            makeDraggable(document.querySelectorAll('.attachment:not([data-bivomedia-draggable])'), {
                marker: 'data-bivomedia-draggable',
                selectedEls: () => document.querySelectorAll('.attachment.selected, .attachment[aria-checked="true"]'),
                // Thumbnail from the first dragged attachment.
                thumbOf: (el, ids) => document.querySelector('.attachment[data-id="' + ids[0] + '"]')
                    ?.querySelector('.thumbnail img, .wp-post-image, img'),
                onStart: (el) => el.classList.add('bivomedia-dragging'),
                onEnd: (el) => el.classList.remove('bivomedia-dragging'),
            });
        },

        async handleFolderDrop(event, folderId) {
            if (!this.canManageFolders) return;
            let data;
            try {
                data = JSON.parse(event.dataTransfer.getData('text/plain'));
            } catch {
                return;
            }

            if (!data || !data.ids || !data.ids.length) return;

            const objectIds = data.ids.map(id => safeInt(id)).filter(id => id > 0);
            if (!objectIds.length) return;

            // A drop on "Uncategorized" (-1) means out of every folder, which
            // the API spells as folder 0; -1 would absint() to folder 1.
            await this.moveItemsToFolder(objectIds, Math.max(0, safeInt(folderId)), { failMessage: this.$t('Failed to move items') });
        },
    },
};
