import { flattenFolders, safeInt, proRequest } from '../../utils.js';
import { indexTree } from '../../../shared/folderTree.js';

/**
 * Folder CRUD from the tree and context menu, plus bulk folder
 * selection and delete.
 *
 * Sidebar (App.vue) mixin: data(), watchers and lifecycle hooks stay there.
 */
export default {
    methods: {
        toggleBulkFolderMode() {
            this.bulkFolderMode = !this.bulkFolderMode;
            if (!this.bulkFolderMode) {
                this.clearFolderSelection();
            }
        },

        toggleFolderSelection(folderId) {
            const id = safeInt(folderId);
            if (id <= 0) return;

            if (this.selectedFolderIds.includes(id)) {
                this.selectedFolderIds = this.selectedFolderIds.filter(selectedId => selectedId !== id);
            } else {
                this.selectedFolderIds = [...this.selectedFolderIds, id];
            }
        },

        selectAllFolders() {
            this.selectedFolderIds = flattenFolders(this.folders)
                .map(folder => safeInt(folder.id))
                .filter(id => id > 0);
        },

        clearFolderSelection() {
            this.selectedFolderIds = [];
        },

        async deleteSelectedFolders() {
            const ids = [...new Set(this.selectedFolderIds.map(id => safeInt(id)).filter(id => id > 0))];
            if (!ids.length) return;

            const confirmMessage = [
                /* translators: %s: number of folders */
                this.$_n('Delete %s selected folder?', 'Delete %s selected folders?', ids.length, this.$formatCount(ids.length)),
                '',
                this.$t('Your files will not be deleted.'),
                this.$t('Only the folder organization will be removed, and affected items will become uncategorized.'),
            ].join('\n');

            if (!confirm(confirmMessage)) {
                return;
            }

            let deleted = 0;
            let failed = ids.length;
            let reason = '';
            let historyNote = '';

            // One request for the whole selection; the server deletes them in
            // this order and answers with the tree once.
            try {
                const data = await this.apiRequest('folders/delete', {
                    method: 'POST',
                    body: JSON.stringify({ ids }),
                });
                if (data.success) {
                    deleted = safeInt(data.deleted);
                    failed = safeInt(data.failed);
                    reason = data.message || '';
                    historyNote = data.historyNote || '';
                    this.updateFromResponse(data);
                } else {
                    reason = data.message || '';
                }
            } catch (error) {
                reason = error.message || '';
            }

            if (ids.includes(this.activeFolderId)) {
                this.selectFolder(0);
            }

            this.clearFolderSelection();
            this.bulkFolderMode = false;

            /* translators: %s: number of folders */
            const deletedText = this.$_n('%s folder was deleted.', '%s folders were deleted.', deleted, this.$formatCount(deleted));
            this.showToast(
                failed
                    /* translators: %s: number of folders */
                    ? `${deletedText} ${this.$t('%s could not be deleted.', failed)}` + (reason ? ` ${reason}` : '')
                    : `${deletedText} ${this.$t('Media files were kept safely.')}` + (historyNote ? ` ${historyNote}` : ''),
                failed ? 'error' : 'success',
                null,
                failed ? this.$t('Some folders could not be deleted') : this.$t('Folders deleted'),
            );
        },

        // ── New Folder Modal ──

        closeNewFolderModal() {
            this.showNewFolderModal = false;
            this.newFolderParentId = 0;
        },

        onFolderCreated(data) {
            this.updateFromResponse(data);
            this.showNewFolderModal = false;
            this.newFolderParentId = 0;

            // A subfolder of a collapsed parent would be created out of sight.
            const newId = safeInt(data.folder?.id);
            if (newId > 0) {
                this.$nextTick(() => this.$refs.folderTree?.expandToFolder(newId));
            }

            /* translators: %s: folder name */
            this.showToast(this.$t('Folder "%s" created', data.folder?.name || ''));
        },

        onCreateSubfolder(folder) {
            this.closeContextMenu();
            this.newFolderParentId = safeInt(folder.id);
            this.showNewFolderModal = true;
        },

        onShowFolderDetails(folder) {
            this.closeContextMenu();
            this.detailsModal = { visible: true, folder };
        },

        async onRename(folder, newName) {
            this.closeContextMenu();
            if (!newName || newName === folder.name) return;

            try {
                const data = await this.apiRequest('folders/' + folder.id, {
                    method: 'PUT',
                    body: JSON.stringify({ name: newName }),
                });
                if (data.success) {
                    this.updateFromResponse(data);
                    /* translators: %s: new folder name */
                    this.showToast(this.$t('Folder renamed to "%s"', newName));
                } else {
                    this.showToast(data.message || this.$t('Rename failed'), 'error');
                }
            } catch (e) {
                this.showToast(this.$t('Rename failed'), 'error');
            }
        },

        async onChangeColor(folder, color) {
            this.closeContextMenu();

            // Paint the swatch before the round-trip; the response replaces the tree.
            const previous = folder.color;
            const local = this.findFolderById(safeInt(folder.id));
            if (local) local.color = color;

            try {
                const data = await this.apiRequest('folders/' + folder.id, {
                    method: 'PUT',
                    body: JSON.stringify({ color }),
                });
                if (data.success) {
                    this.updateFromResponse(data);
                } else {
                    if (local) local.color = previous;
                    this.showToast(data.message || this.$t('Color change failed'), 'error');
                }
            } catch (e) {
                if (local) local.color = previous;
                this.showToast(this.$t('Color change failed'), 'error');
            }
        },

        async onMoveFolder(folder, newParentId) {
            this.closeContextMenu();

            try {
                const data = await this.apiRequest('folders/' + folder.id, {
                    method: 'PUT',
                    body: JSON.stringify({ parent_id: newParentId }),
                });
                if (data.success) {
                    this.updateFromResponse(data);
                    // Its new parent may be collapsed.
                    this.$nextTick(() => this.$refs.folderTree?.expandToFolder(safeInt(folder.id)));
                    /* translators: %s: folder name */
                    this.showToast(this.$t('Folder "%s" moved', folder.name));
                } else {
                    this.showToast(data.message || this.$t('Move failed'), 'error');
                }
            } catch (e) {
                this.showToast(this.$t('Move failed'), 'error');
            }
        },

        // A folder dropped on another, or on "All" (0) for the top level.
        async moveFolderByDrag(folderId, parentId) {
            const folder = indexTree(this.folders).get(safeInt(folderId));
            if (folder) await this.onMoveFolder(folder, safeInt(parentId));
        },

        async onDuplicateFolder(folder) {
            this.closeContextMenu();

            if (!this.isPro) {
                this.openProUpgradeModal('duplicateFolder');
                return;
            }

            /* translators: %s: folder name */
            this.showToast(this.$t('Duplicating "%s"...', folder.name), 'success', null, this.$t('Duplicate folder'));

            try {
                const data = await proRequest('pro_duplicate_folder', { folder_id: folder.id });
                this.updateFromResponse(data);
                /* translators: %s: folder name */
                this.showToast(data.message || this.$t('"%s" duplicated successfully.', folder.name), 'success', null, this.$t('Folder duplicated'));
            } catch (error) {
                if (this.isProGateError(error)) {
                    this.openProUpgradeModal('duplicateFolder');
                    return;
                }
                this.showToast(error.message || this.$t('Failed to duplicate folder.'), 'error', null, this.$t('Duplicate failed'));
            }
        },

        async onDeleteFolder(folder) {
            this.closeContextMenu();

            const confirmMessage = [
                /* translators: %s: folder name */
                this.$t('Delete "%s"?', folder.name),
                '',
                this.$t('Your files will not be deleted.'),
                this.$t('Only this folder will be removed, and items inside it will become uncategorized.'),
            ].join('\n');

            if (!confirm(confirmMessage)) {
                return;
            }

            /* translators: %s: folder name */
            const failMessage = this.$t('Could not delete "%s". Please try again.', folder.name);

            try {
                const data = await this.apiRequest('folders/' + folder.id, { method: 'DELETE' });
                if (data.success) {
                    this.updateFromResponse(data);
                    if (this.activeFolderId === safeInt(folder.id)) {
                        this.selectFolder(0);
                    }
                    this.showToast(
                        /* translators: %s: folder name */
                        this.$t('"%s" was deleted. Media files were kept safely.', folder.name) + (data.historyNote ? ` ${data.historyNote}` : ''),
                        'success',
                        null,
                        this.$t('Folder deleted'),
                    );
                } else {
                    this.showToast(data.message || failMessage, 'error', null, this.$t('Delete failed'));
                }
            } catch (e) {
                this.showToast(failMessage, 'error', null, this.$t('Delete failed'));
            }
        },

        async onDownloadFolder(folder) {
            this.closeContextMenu();

            if (!this.isPro) {
                this.openProUpgradeModal('folderDownload');
                return;
            }

            this.showToast(this.$t('Preparing ZIP download...'), 'success', null, this.$t('Download'));

            try {
                const data = await proRequest('pro_folder_download_url', { folder_id: folder.id, preserve_structure: '1' });
                if (!data.url) {
                    throw new Error(this.$t('Failed to prepare download'));
                }
                window.open(data.url, '_blank');
            } catch (error) {
                if (this.isProGateError(error)) {
                    this.openProUpgradeModal('folderDownload');
                    return;
                }
                this.showToast(error.message || this.$t('Failed to prepare download'), 'error');
            }
        },
    },
};
