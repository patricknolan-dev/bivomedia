import { ShortcutManager } from '@shared/keyboardShortcuts.js';

/**
 * The sidebar's keyboard shortcuts (registered from mounted()).
 *
 * Sidebar (App.vue) mixin: data(), watchers and lifecycle hooks stay there.
 */
export default {
    methods: {
        // ── Keyboard Shortcuts ──

        setupKeyboardShortcuts() {
            const s = new ShortcutManager({
                // WordPress's grid handles arrows and Delete on a focused
                // thumbnail; the sidebar's keys act only when focus is inside
                // the sidebar.
                scope: () => this.$el,
                // Any modal (ours or Pro's) takes the keyboard; Escape still
                // reaches the entry below so menus can close.
                blocked: () => !!document.querySelector('.bivomedia-modal-overlay, .bivomedia-quick-switch-overlay'),
            });
            this._shortcuts = s;

            const folders = this.$t('Folders');
            const sidebar = this.$t('Sidebar');

            // Folder operations
            s.register({
                key: 'n', action: () => { if (this.canEditFolders) this.showNewFolderModal = true; },
                description: this.$t('New Folder'), group: folders,
            });
            // Finding a folder by name is the quick switch's job.
            s.register({
                key: 'f', action: () => { this.showQuickSwitch = true; },
                description: this.$t('Find Folder'), group: folders,
            });
            // Act on the selected folder, if there is one (root and
            // Uncategorized are not folders).
            const withActiveFolder = (fn) => () => {
                if (!this.canEditFolders) return false;
                const folder = this.findFolderById(this.activeFolderId);
                if (!folder) return false;
                fn(folder);
            };
            s.register({
                key: 'F2', action: withActiveFolder((folder) => this.$refs.folderTree?.startInlineRename(folder)),
                description: this.$t('Rename Selected Folder'), group: folders,
            });
            const withDeletableFolder = (fn) => () => {
                if (!this.canDeleteFolders) return false;
                return withActiveFolder(fn)();
            };
            s.register({
                key: 'Delete', action: withDeletableFolder((folder) => this.onDeleteFolder(folder)),
                description: this.$t('Delete Selected Folder'), group: folders,
            });
            s.register({
                key: 'Backspace', action: withDeletableFolder((folder) => this.onDeleteFolder(folder)),
                description: this.$t('Delete Selected Folder'), group: folders, id: 'delete-backspace',
            });
            s.register({
                key: 'k',
                meta: true,
                global: true,
                action: () => { this.showQuickSwitch = true; },
                description: this.$t('Quick Folder Switch'),
                group: folders,
            });

            // Sidebar
            s.register({
                key: 'b', meta: true, action: () => { this.toggleSidebar(); },
                description: this.$t('Toggle Sidebar'), group: sidebar, global: true,
            });
            s.register({
                key: 'e', action: () => { this.$refs.folderTree?.expandAll(); },
                description: this.$t('Expand All Folders'), group: sidebar,
            });
            s.register({
                key: 'w', action: () => { this.$refs.folderTree?.collapseAll(); },
                description: this.$t('Collapse All Folders'), group: sidebar,
            });
            s.register({
                key: 'r', action: () => { this.refreshFolders(); },
                description: this.$t('Refresh Folders'), group: sidebar,
            });

            // Navigation
            s.register({
                key: 'Escape', global: true, action: () => {
                    if (this.contextMenu.visible) {
                        this.closeContextMenu();
                    } else if (this.showSidebarMenu || this.showSortMenu) {
                        this.closeFloatingMenus({ returnFocus: true });
                    } else if (this.showNewFolderModal) {
                        this.showNewFolderModal = false;
                    } else {
                        // Nothing of ours to close: leave Escape to the page.
                        return false;
                    }
                },
                description: this.$t('Close Menu / Dialog'), group: this.$t('General'),
            });
            s.register({
                key: 'ArrowUp', action: () => this.navigateFolder(),
                description: this.$t('Previous Folder'), group: this.$t('Navigation'),
            });
            s.register({
                key: 'ArrowDown', action: () => this.navigateFolder(),
                description: this.$t('Next Folder'), group: this.$t('Navigation'),
            });

            s.attach();
        },
    },
};
