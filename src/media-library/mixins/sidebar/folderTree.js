import { safeInt } from '../../utils.js';
import { STORAGE_KEYS } from '../../constants.js';

/**
 * Folder tree order and display: the sort menu, show-ids toggle, and
 * reloading the tree from the server.
 *
 * Sidebar (App.vue) mixin: data(), watchers and lifecycle hooks stay there.
 */
export default {
    computed: {
        sortedFolders() {
            return this.sortFolderTree(this.folders);
        },
    },

    methods: {
        setFolderSort(sortBy, order) {
            // A sort nothing provides: the media-count entries stay in the menu
            // as the way to learn that Pro adds them.
            if (!['name', 'created_at'].includes(sortBy) && !this.folderSorts[sortBy]) {
                this.showSortMenu = false;
                this.openProUpgradeModal('mediaCountSort');
                return;
            }

            this.folderSortBy = sortBy;
            this.folderSortOrder = order;
            this.saveFolderSort();
            this.showSortMenu = false;
        },

        saveFolderSort() {
            try {
                localStorage.setItem(STORAGE_KEYS.FOLDER_SORT, JSON.stringify({
                    sortBy: this.folderSortBy,
                    order: this.folderSortOrder,
                }));
            } catch { /* ignore */ }
        },

        toggleShowFolderIds() {
            this.showFolderIds = !this.showFolderIds;
            try {
                localStorage.setItem(STORAGE_KEYS.SHOW_FOLDER_IDS, this.showFolderIds ? '1' : '0');
            } catch { /* ignore */ }
        },

        sortFolderTree(folders) {
            if (!Array.isArray(folders)) {
                return [];
            }

            return folders
                .map(folder => ({
                    ...folder,
                    children: this.sortFolderTree(folder.children || []),
                }))
                .sort((a, b) => this.compareFolders(a, b));
        },

        compareFolders(a, b) {
            let result = 0;

            if (this.folderSortBy === 'created_at') {
                result = this.folderDateValue(a) - this.folderDateValue(b);
            } else if (this.folderSorts[this.folderSortBy]) {
                const field = this.folderSorts[this.folderSortBy];
                result = safeInt(a[field]) - safeInt(b[field]);
            } else {
                result = this.folderNameCompare(a, b);
            }

            if (result !== 0 && this.folderSortOrder === 'DESC') {
                return -result;
            }

            if (result !== 0) {
                return result;
            }

            result = this.folderNameCompare(a, b);

            if (result === 0) {
                return safeInt(a.id) - safeInt(b.id);
            }

            if (this.folderSortBy === 'name' && this.folderSortOrder === 'DESC') {
                return -result;
            }

            return result;
        },

        folderNameCompare(a, b) {
            return String(a.name || '').localeCompare(String(b.name || ''), undefined, {
                numeric: true,
                sensitivity: 'base',
            });
        },

        folderDateValue(folder) {
            const timestamp = Date.parse(folder.created_at || '');
            return Number.isNaN(timestamp) ? safeInt(folder.id) : timestamp;
        },

        // ── Refresh Folders ──

        async refreshFolders() {
            const refresh = ++this.refreshSeq;
            const treeAtStart = this.treeSeq;
            this.isRefreshing = true;
            try {
                const data = await this.apiRequest('folders');
                // Only the newest refresh applies, and only if no mutation's
                // tree arrived meanwhile: that one may be newer than this read.
                if (data.success && refresh === this.refreshSeq && treeAtStart === this.treeSeq) {
                    this.updateFromResponse(data);
                }
            } catch (e) {
                console.error('BivoMedia: Failed to refresh folders', e);
            } finally {
                if (refresh === this.refreshSeq) {
                    this.isRefreshing = false;
                }
            }
        },
    },
};
