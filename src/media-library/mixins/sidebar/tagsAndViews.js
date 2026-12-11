import { safeInt, proRequest } from '../../utils.js';
import { TIMING } from '../../constants.js';
import { SHOW_PRO_UPSELLS } from '@shared/proUpsell.js';

// The sidebar's Views rows from a Pro payload; ids arrive as strings.
export function normalizeViews(views) {
    if (!Array.isArray(views)) return [];
    return views.map((view) => ({
        id: safeInt(view.id),
        name: view.name,
        color: view.color,
        item_count: safeInt(view.item_count),
    }));
}

/**
 * The Tags and Views sections: tag filtering, the tag manager, and the
 * smart-folder / missing-alt-text views with their debounced count refresh.
 *
 * Sidebar (App.vue) mixin: data(), watchers and lifecycle hooks stay there.
 */
export default {
    computed: {
        // Only when Pro is the one thing missing: an admin who switched the
        // Tags setting off gets no upsell.
        showTagsUpsell() {
            return SHOW_PRO_UPSELLS && !this.isPro && this.tagsSettingEnabled;
        },

        showMissingAltView() {
            return this.altTextViewEnabled && this.missingAltTextCount > 0;
        },

        // Free, with the feature not switched off: one row that says what Pro adds.
        showSmartFoldersUpsell() {
            return SHOW_PRO_UPSELLS && !this.isPro && this.smartFoldersSettingEnabled;
        },

        // Shown whenever there is a view to list, or views can be made.
        showViewsSection() {
            return this.showMissingAltView || this.smartFoldersEnabled || this.showSmartFoldersUpsell;
        },
    },

    methods: {
        onAltTextUpdated(missingCount) {
            if (typeof missingCount === 'number') {
                this.missingAltTextCount = missingCount;
            }
        },

        toggleTag(tagId) {
            const id = safeInt(tagId);
            this.openTag(this.activeTagId === id ? 0 : id);
        },

        openTag(tagId) {
            this.activeFolderId = 0; // folder and tag filters are mutually exclusive
            this.activeTagId = safeInt(tagId);

            if (this.isListMode) {
                this.navigateListMode('tag', this.activeTagId);
                return;
            }

            this.setGridFilter({ bivomedia_tag_id: this.activeTagId, bivomedia_folder_id: 0 });
            if (this.isMobile) {
                this.closeMobileSidebar();
            }
        },

        // Tags are shared across types, so PHP stamps the count for whichever
        // screen asked.
        tagCountFor(tag) {
            return safeInt(tag.active_count);
        },

        isTagActive(tag) {
            return this.activeTagId === safeInt(tag.id);
        },

        openTagManager() {
            this.showTagManager = true;
        },

        onTagsUpdated(tags) {
            if (!Array.isArray(tags)) return;

            this.tags = tags;

            // The tag being filtered by was deleted: drop the tag filter.
            if (this.activeTagId > 0 && !this.tags.some((tag) => safeInt(tag.id) === this.activeTagId)) {
                this.openTag(0);
            }
        },

        // Items tagged or untagged under the tag being filtered by join or
        // leave the grid.
        onTagMembershipChanged(tagId) {
            if (this.activeTagId > 0 && this.activeTagId === safeInt(tagId)) {
                this.reloadMediaGrid();
            }
        },

        /** @param {Array|null} folders The list the modal just loaded, if any. */
        async refreshSmartFolders(folders = null) {
            if (Array.isArray(folders)) {
                this.smartFolders = normalizeViews(folders);
            } else {
                try {
                    const data = await proRequest('pro_smart_folders_list');
                    this.smartFolders = normalizeViews(data.folders);
                } catch (e) {
                    console.error('BivoMedia: Failed to refresh views', e);
                    return;
                }
            }

            // The view being looked at was deleted: fall back to the library.
            if (this.activeFolderId < -1 && !this.smartFolders.some((view) => view.id === this.activeFolderId)) {
                this.openFolder(0);
            }
        },

        async refreshMissingAltTextCount() {
            try {
                const data = await this.apiRequest('alt-text/count');
                if (data.success) {
                    this.onAltTextUpdated(safeInt(data.missingCount));
                }
            } catch (e) {
                console.error('BivoMedia: Failed to refresh the missing alt text count', e);
            }
        },

        // Uploads and deletes come in bursts (one request per file), so the Views
        // counts are refetched once the burst goes quiet.
        scheduleViewsRefresh() {
            const altText = this.altTextViewEnabled && this.objectType === 'media';
            if (!this.smartFoldersEnabled && !altText) return;

            clearTimeout(this._viewsRefreshTimer);
            this._viewsRefreshTimer = setTimeout(() => {
                this._viewsRefreshTimer = null;
                if (this.smartFoldersEnabled) this.refreshSmartFolders();
                if (altText) this.refreshMissingAltTextCount();
            }, TIMING.VIEWS_REFRESH_DELAY);
        },
    },
};
