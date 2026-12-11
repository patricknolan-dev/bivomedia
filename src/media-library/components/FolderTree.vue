<template>
    <div
        class="bivomedia-ml-tree"
        :class="['bivomedia-ml-tree--' + treeView, { 'bivomedia-ml-tree--no-colors': !colorsEnabled }]"
        role="tree"
        :aria-label="$t('Folder tree')"
        @keydown="onTreeKeydown"
    >
        <template v-if="showLibraryRoots">
            <!-- All Media / All Posts / All <type> -->
            <div
                class="bivomedia-ml-folder"
                role="treeitem"
                data-folder-id="0"
                :tabindex="activeFolderId === 0 ? 0 : -1"
                :aria-selected="activeFolderId === 0"
                :class="{ active: activeFolderId === 0, 'drag-over': dragOverId === 0 }"
                @click="$emit('select', 0)"
                @keydown.enter.self="$emit('select', 0)"
                @keydown.space.self.prevent="$emit('select', 0)"
                @dragover.prevent="onDragOver($event, 0)"
                @dragleave="onDragLeave(0)"
                @drop.prevent="onDrop($event, 0)"
            >
                <span class="bivomedia-ml-folder-spacer"></span>
                <span class="bivomedia-ml-folder-icon">
                    <ModernIcon name="images" />
                </span>
                <span class="bivomedia-ml-folder-name">{{ allLabel }}</span>
                <span class="bivomedia-ml-folder-count">{{ $formatCount(totalMedia) }}</span>
                <span class="bivomedia-ml-folder-more-slot" aria-hidden="true"></span>
            </div>

            <!-- Uncategorized -->
            <div
                v-if="showUncategorized"
                class="bivomedia-ml-folder"
                role="treeitem"
                data-folder-id="-1"
                :tabindex="activeFolderId === -1 ? 0 : -1"
                :aria-selected="activeFolderId === -1"
                :class="{ active: activeFolderId === -1, 'drag-over': dragOverId === -1 }"
                @click="$emit('select', -1)"
                @keydown.enter.self="$emit('select', -1)"
                @keydown.space.self.prevent="$emit('select', -1)"
                @dragover.prevent="onDragOver($event, -1)"
                @dragleave="onDragLeave(-1)"
                @drop.prevent="onDrop($event, -1)"
            >
                <span class="bivomedia-ml-folder-spacer"></span>
                <span class="bivomedia-ml-folder-icon">
                    <ModernIcon name="inbox" />
                </span>
                <span class="bivomedia-ml-folder-name">{{ $t('Uncategorized') }}</span>
                <span class="bivomedia-ml-folder-count">{{ $formatCount(uncategorizedCount) }}</span>
                <span class="bivomedia-ml-folder-more-slot" aria-hidden="true"></span>
            </div>

            <div class="bivomedia-ml-separator"></div>
        </template>

        <!-- Folder nodes -->
        <template v-if="folders.length">
            <FolderNode
                v-for="folder in folders"
                :key="folder.id"
                :folder="folder"
                :active-folder-id="activeFolderId"
                :bulk-folder-mode="bulkFolderMode"
                :selected-folder-ids="selectedFolderIds"
                :show-folder-ids="showFolderIds"
                :depth="0"
                @select="(id) => $emit('select', id)"
                @toggle-folder-selection="(id) => $emit('toggle-folder-selection', id)"
                @context-menu="(payload) => $emit('context-menu', payload)"
            />
        </template>

        <!-- Empty state -->
        <div v-if="!folders.length" class="bivomedia-ml-empty">
            <ModernIcon name="emptyFolder" />
            <p>{{ $t('No folders yet.') }}</p>
            <button v-if="canManage" class="bivomedia-ml-btn-text" @click="$emit('create-folder')">{{ $t('Create your first folder') }}</button>
        </div>
    </div>
</template>

<script>
import FolderNode from './FolderNode.vue';
import ModernIcon from './ModernIcon.vue';
import { STORAGE_KEYS } from '../constants.js';
import { isRtl, safeInt } from '../utils.js';
import { flattenTree, indexTree, ancestorsOf } from '../../shared/folderTree.js';
import { $t } from '../../shared/i18n.js';
import { folderDrag, isFolderDrag, canDropFolderOn } from '../folderDrag.js';

function loadExpandedIds() {
    try {
        const raw = localStorage.getItem(STORAGE_KEYS.EXPANDED_FOLDERS);
        if (!raw) return [];
        const parsed = JSON.parse(raw);
        return Array.isArray(parsed) ? parsed.map(Number).filter(n => n > 0) : [];
    } catch {
        return [];
    }
}

function hasSavedExpandedIds() {
    try {
        return localStorage.getItem(STORAGE_KEYS.EXPANDED_FOLDERS) !== null;
    } catch {
        return false;
    }
}

function saveExpandedIds(ids) {
    try {
        const normalized = ids.map(Number).filter(n => n > 0);
        localStorage.setItem(STORAGE_KEYS.EXPANDED_FOLDERS, JSON.stringify(normalized));
    } catch { /* ignore */ }
}

export default {
    name: 'FolderTree',
    components: { FolderNode, ModernIcon },

    inject: {
        moveFolderByDrag: { default: null },
    },

    props: {
        folders:            { type: Array,  default: () => [] },
        activeFolderId:     { type: Number, default: 0 },
        totalMedia:         { type: Number, default: 0 },
        allLabel:           { type: String, default: () => $t('All Media') },
        uncategorizedCount: { type: Number, default: 0 },
        showLibraryRoots:   { type: Boolean, default: true },
        bulkFolderMode:     { type: Boolean, default: false },
        selectedFolderIds:  { type: Array, default: () => [] },
        showFolderIds:      { type: Boolean, default: false },
        colorsEnabled:      { type: Boolean, default: true },
        treeView:           { type: String, default: 'classic' },
        canManage:          { type: Boolean, default: true },
        // False for a user limited to certain folders: unfiled files are outside every scope.
        showUncategorized:  { type: Boolean, default: true },
    },

    emits: ['select', 'context-menu', 'create-folder', 'drop', 'toggle-folder-selection'],

    data() {
        return {
            expandedIds: loadExpandedIds(),
            hasSavedExpandedState: hasSavedExpandedIds(),
            dragOverId: null,
            // Folder to enter inline rename (F2); the node clears it once taken.
            renameRequestId: 0,
        };
    },

    computed: {
    },

    watch: {
        expandedIds: {
            handler(val) {
                saveExpandedIds(val);
                this.hasSavedExpandedState = true;
            },
            deep: true,
        },

        activeFolderId(newId) {
            if (newId > 0) {
                this.expandToFolder(newId);
            }
        },
    },

    provide() {
        return {
            // Function-based getter so FolderNode's expanded-state checks stay reactive.
            getExpandedIds: () => this.expandedIds,
            toggleExpand:   this.toggleExpand,
            getRenameRequestId: () => this.renameRequestId,
            clearRenameRequest: () => { this.renameRequestId = 0; },
        };
    },

    mounted() {
        if (!this.hasSavedExpandedState && this.expandedIds.length === 0 && this.folders.length > 0) {
            this.expandedIds = this.folders
                .filter(f => f.children && f.children.length > 0)
                .map(f => Number(f.id))
                .filter(id => id > 0);
        }
    },

    methods: {
        /**
         * Tree keyboard navigation (mirrored in RTL). Moving focus never opens
         * a folder, since that runs a query; Enter and Space on the row do.
         */
        onTreeKeydown(event) {
            const row = event.target;
            if (row.getAttribute?.('role') !== 'treeitem' || event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) {
                return;
            }

            const rows = Array.from(this.$el.querySelectorAll('[role="treeitem"]'));
            const index = rows.indexOf(row);
            const inward = isRtl() ? 'ArrowLeft' : 'ArrowRight';
            const outward = isRtl() ? 'ArrowRight' : 'ArrowLeft';
            const expanded = row.getAttribute('aria-expanded') === 'true';
            let target = null;

            switch (event.key) {
                case 'ArrowDown': target = rows[index + 1]; break;
                case 'ArrowUp': target = rows[index - 1]; break;
                case 'Home': target = rows[0]; break;
                case 'End': target = rows[rows.length - 1]; break;
                case inward:
                    if (row.getAttribute('aria-expanded') === 'false') {
                        this.toggleExpand(safeInt(row.dataset.folderId));
                    } else if (expanded) {
                        // The row's own group is a sibling; a descendant selector
                        // would also match an ancestor's group.
                        target = Array.from(row.parentElement.children)
                            .find((el) => el.getAttribute('role') === 'group')
                            ?.querySelector('[role="treeitem"]') || null;
                    }
                    break;
                case outward: {
                    const group = row.parentElement?.parentElement;
                    if (expanded) {
                        this.toggleExpand(safeInt(row.dataset.folderId));
                    } else if (group?.getAttribute('role') === 'group') {
                        target = group.previousElementSibling;
                    }
                    break;
                }
                default:
                    return;
            }

            // Keep the sidebar's own arrow shortcut from acting too.
            event.preventDefault();
            event.stopPropagation();
            target?.focus();
        },

        focusActiveRow() {
            const row = this.$el.querySelector('[role="treeitem"][tabindex="0"]');
            row?.focus();
            return Boolean(row);
        },

        toggleExpand(folderId) {
            const id = Number(folderId);
            const idx = this.expandedIds.indexOf(id);
            if (idx >= 0) {
                this.expandedIds.splice(idx, 1);
            } else {
                this.expandedIds.push(id);
            }
        },

        expandAll() {
            this.expandedIds = flattenTree(this.folders)
                .filter(f => f.children && f.children.length > 0)
                .map(f => Number(f.id))
                .filter(id => id > 0);
        },

        collapseAll() {
            this.expandedIds = [];
        },

        // Collapsed branches aren't rendered, so expand ancestors; the node
        // picks the request up when it mounts.
        startInlineRename(folder) {
            const id = safeInt(folder?.id);
            if (id <= 0) return;
            this.expandToFolder(id);
            this.renameRequestId = id;
        },

        expandToFolder(targetId) {
            const index = indexTree(this.folders);
            if (!index.has(safeInt(targetId))) return;

            for (const ancestor of ancestorsOf(targetId, index)) {
                const id = safeInt(ancestor.id);
                if (!this.expandedIds.includes(id)) {
                    this.expandedIds.push(id);
                }
            }
        },

        // A dragged folder may land on "All" (the top level), not on
        // Uncategorized, which holds files.
        acceptsFolderOn(folderId) {
            return folderId === 0 && this.canManage && Boolean(this.moveFolderByDrag) && canDropFolderOn(0);
        },

        onDragOver(event, folderId) {
            if (isFolderDrag() && !this.acceptsFolderOn(folderId)) {
                event.dataTransfer.dropEffect = 'none';
                this.dragOverId = null;
                return;
            }
            event.dataTransfer.dropEffect = 'move';
            this.dragOverId = folderId;
        },

        onDragLeave(folderId) {
            if (this.dragOverId === folderId) {
                this.dragOverId = null;
            }
        },

        onDrop(event, folderId) {
            this.dragOverId = null;

            if (isFolderDrag()) {
                if (this.acceptsFolderOn(folderId)) this.moveFolderByDrag(folderDrag.id, 0);
                return;
            }

            this.$emit('drop', event, folderId);
        },
    },
};
</script>
