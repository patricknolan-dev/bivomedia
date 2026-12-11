<template>
    <div role="none">
        <div
            class="bivomedia-ml-folder"
            role="treeitem"
            :data-folder-id="parseInt(folder.id)"
            :tabindex="activeFolderId === parseInt(folder.id) ? 0 : -1"
            :aria-selected="activeFolderId === parseInt(folder.id)"
            :aria-expanded="hasChildren ? isExpanded : undefined"
            :class="{
                active: activeFolderId === parseInt(folder.id),
                'drag-over': isDragOver,
                dropping: isDropping,
                dragging: isBeingDragged,
            }"
            :draggable="canDrag ? 'true' : undefined"
            @dragstart="onDragStart"
            @dragend="onDragEnd"
            :style="{ paddingInlineStart: (12 + depth * 16) + 'px' }"
            @click="onClick"
            @keydown.enter.self="onClick"
            @keydown.space.self.prevent="onClick"
            @dblclick="onDblClick"
            @contextmenu.prevent="onContextMenu"
            @keydown.shift.f10.self.prevent="onContextMenu"
            @dragover.prevent="handleDragOver"
            @dragleave="handleDragLeave"
            @drop.prevent="handleDrop"
        >
            <button
                v-if="bulkFolderMode"
                type="button"
                class="bivomedia-ml-folder-check"
                :class="{ checked: isBulkSelected }"
                :aria-pressed="isBulkSelected"
                :aria-label="isBulkSelected ? $t('Unselect folder') : $t('Select folder')"
                @click.stop="$emit('toggle-folder-selection', parseInt(folder.id))"
            >
                <ModernIcon v-if="isBulkSelected" name="check" />
            </button>

            <!-- Toggle arrow for folders with children -->
            <!-- translators: %s: folder name -->
            <button
                v-if="hasChildren"
                type="button"
                class="bivomedia-ml-folder-toggle"
                :class="{ expanded: isExpanded }"
                tabindex="-1"
                :aria-label="isExpanded ? $t('Collapse %s', folder.name) : $t('Expand %s', folder.name)"
                @click.stop="toggleExpand(folder.id)"
            >
                <ModernIcon name="chevronRight" />
            </button>
            <span v-else class="bivomedia-ml-folder-spacer"></span>

            <!-- Folder icon with color -->
            <span class="bivomedia-ml-folder-icon">
                <ModernIcon v-if="isDropping" name="loader" class="bivomedia-spin" />
                <ModernIcon
                    v-else
                    :name="iconName"
                    :style="{ color: folder.color || defaultColor }"
                />
            </span>

            <!-- Name / Inline rename -->
            <template v-if="isRenaming">
                <span class="bivomedia-ml-inline-edit">
                    <input
                        ref="renameInput"
                        v-model="renameName"
                        class="bivomedia-ml-inline-input"
                        maxlength="255"
                        :disabled="isSaving"
                        @keyup.enter="confirmInlineRename"
                        @keyup.escape="cancelInlineRename"
                        @blur="confirmInlineRename"
                        @click.stop
                        @dblclick.stop
                    />
                    <button
                        type="button"
                        class="bivomedia-ml-inline-action confirm"
                        :disabled="isSaving"
                        :title="isSaving ? $t('Saving…') : $t('Save')"
                        :aria-label="$t('Save folder name')"
                        @mousedown.prevent
                        @click.stop="confirmInlineRename"
                    >
                        <ModernIcon v-if="isSaving" name="loader" class="bivomedia-spin" />
                        <ModernIcon v-else name="check" />
                    </button>
                    <button
                        type="button"
                        class="bivomedia-ml-inline-action cancel"
                        :disabled="isSaving"
                        :title="$t('Cancel')"
                        :aria-label="$t('Cancel rename')"
                        @mousedown.prevent
                        @click.stop="cancelInlineRename"
                    >
                        <ModernIcon name="close" />
                    </button>
                </span>
            </template>
            <template v-else>
                <span class="bivomedia-ml-folder-name" :title="folder.name">{{ folder.name }}</span>
                <span v-if="showFolderIds" class="bivomedia-ml-folder-id">#{{ folder.id }}</span>
                <span v-if="folder.is_locked" class="bivomedia-ml-folder-lock" :title="$t('Locked folder')">
                    <ModernIcon name="lock" />
                </span>
            </template>

            <!-- Item count -->
            <span v-if="mediaCount > 0 && !isRenaming" class="bivomedia-ml-folder-count">{{ $formatCount(mediaCount) }}</span>

            <!-- Opens the context menu. Out of the tab order: the row is the tree's
                 one stop, and Shift+F10 or the menu key opens the same menu from it. -->
            <!-- translators: %s: folder name -->
            <button
                v-if="!isRenaming"
                type="button"
                class="bivomedia-ml-folder-more"
                tabindex="-1"
                :title="$t('Actions')"
                :aria-label="$t('Actions for %s', folder.name)"
                @click.stop="onMoreClick"
            >
                <ModernIcon name="more" />
            </button>
        </div>

        <!-- Children -->
        <div v-if="hasChildren && isExpanded" role="group" class="bivomedia-ml-children">
            <FolderNode
                v-for="child in folder.children"
                :key="child.id"
                :folder="child"
                :active-folder-id="activeFolderId"
                :bulk-folder-mode="bulkFolderMode"
                :selected-folder-ids="selectedFolderIds"
                :show-folder-ids="showFolderIds"
                :depth="depth + 1"
                @select="(id) => $emit('select', id)"
                @toggle-folder-selection="(id) => $emit('toggle-folder-selection', id)"
                @context-menu="(payload) => $emit('context-menu', payload)"
            />
        </div>
    </div>
</template>

<script>
import ModernIcon from './ModernIcon.vue';
import { DEFAULT_FOLDER_COLOR, TIMING } from '../constants.js';
import { folderDrag, startFolderDrag, endFolderDrag, isFolderDrag, canDropFolderOn } from '../folderDrag.js';

export default {
    name: 'FolderNode',

    components: { ModernIcon },

    inject: {
        handleFolderDrop: {},
        handleInlineRename: {},
        getExpandedIds: {},
        toggleExpand: {},
        getRenameRequestId: { default: () => () => 0 },
        clearRenameRequest: { default: () => () => {} },
        // App.vue provides it from Pro's access rules; no provider means Free, i.e. full access.
        canManageFolders: { default: true },
        canEditFolders: { default: true },
        // Absent where the tree cannot move folders, which turns folder drag off.
        moveFolderByDrag: { default: null },
    },

    props: {
        folder: { type: Object, required: true },
        activeFolderId: { type: Number, default: 0 },
        bulkFolderMode: { type: Boolean, default: false },
        selectedFolderIds: { type: Array, default: () => [] },
        showFolderIds: { type: Boolean, default: false },
        depth: { type: Number, default: 0 },
    },

    emits: ['select', 'context-menu', 'toggle-folder-selection'],

    data() {
        return {
            isDragOver: false,
            isRenaming: false,
            isSaving: false,
            // isMoving is the truth; isDropping only drives the spinner.
            isMoving: false,
            isDropping: false,
            renameName: '',
            clickTimer: null,
            expandTimer: null,
        };
    },

    computed: {
        defaultColor: () => DEFAULT_FOLDER_COLOR,

        iconName() {
            return this.isExpanded && this.hasChildren ? 'folderOpen' : 'folder';
        },

        hasChildren() {
            return this.folder.children && this.folder.children.length > 0;
        },

        mediaCount() {
            // A folder holds one content type, so item_count is its count.
            return parseInt(this.folder.item_count || 0, 10);
        },

        isExpanded() {
            return this.getExpandedIds().includes(Number(this.folder.id));
        },

        isBulkSelected() {
            return this.selectedFolderIds.includes(parseInt(this.folder.id));
        },

        renameRequested() {
            return this.getRenameRequestId() === parseInt(this.folder.id);
        },

        canDrag() {
            return Boolean(this.moveFolderByDrag) && this.canEditFolders && !this.bulkFolderMode && !this.isRenaming && !this.isMoving;
        },

        isBeingDragged() {
            return folderDrag.id === parseInt(this.folder.id);
        },
    },

    watch: {
        renameRequested: {
            handler(requested) {
                if (!requested) return;
                this.clearRenameRequest();
                this.startInlineRename();
            },
            immediate: true,
        },
    },

    beforeUnmount() {
        this.cancelExpand();
    },

    methods: {
        onClick() {
            if (this.bulkFolderMode) {
                this.$emit('toggle-folder-selection', parseInt(this.folder.id));
                return;
            }

            if (this.clickTimer) {
                clearTimeout(this.clickTimer);
                this.clickTimer = null;
                return;
            }
            this.clickTimer = setTimeout(() => {
                this.clickTimer = null;
                this.$emit('select', parseInt(this.folder.id));
            }, TIMING.DOUBLE_CLICK_DELAY);
        },

        onContextMenu(event) {
            this.$emit('context-menu', { event, folder: this.folder });
        },

        onMoreClick(event) {
            // Open context menu positioned at the button
            this.$emit('context-menu', { event, folder: this.folder });
        },

        // ── Inline Rename (double-click) ──

        // Without rename rights a double-click is a click; its second click cancelled the pending select.
        onDblClick() {
            if (this.canEditFolders) {
                this.startInlineRename();
            } else if (!this.bulkFolderMode) {
                this.$emit('select', parseInt(this.folder.id));
            }
        },

        startInlineRename() {
            if (!this.canEditFolders || this.isSaving) return;
            if (this.clickTimer) {
                clearTimeout(this.clickTimer);
                this.clickTimer = null;
            }
            this.isRenaming = true;
            this.renameName = this.folder.name;
            this.$nextTick(() => {
                this.$refs.renameInput?.focus();
                this.$refs.renameInput?.select();
            });
        },

        // The row stays in edit mode, disabled, with a spinner on the tick until
        // the rename resolves — blur fires as the input disables, so re-entry is
        // guarded rather than prevented.
        async confirmInlineRename() {
            if (!this.isRenaming || this.isSaving) return;
            const name = this.renameName.trim();
            if (!name || name === this.folder.name) {
                this.isRenaming = false;
                return;
            }

            this.isSaving = true;
            try {
                await this.handleInlineRename(this.folder, name);
            } finally {
                this.isSaving = false;
                this.isRenaming = false;
            }
        },

        cancelInlineRename() {
            if (this.isSaving) return;
            this.isRenaming = false;
            this.renameName = '';
        },

        // ── Drag and Drop ──

        // The row itself as a drag source: moving this folder under another.
        onDragStart(event) {
            if (!this.canDrag) {
                event.preventDefault();
                return;
            }
            event.stopPropagation();
            startFolderDrag(event, this.folder);
        },

        onDragEnd() {
            endFolderDrag();
        },

        // A file drop needs file-moving rights; a folder drop needs a row the
        // folder may go under (not itself, a subfolder, or where it already is).
        acceptsDrop() {
            if (this.isMoving) return false;
            return isFolderDrag() ? canDropFolderOn(this.folder.id) : this.canManageFolders;
        },

        handleDragOver(event) {
            this.scheduleExpand();

            // Show the "no" cursor rather than accepting a drop that could not mean anything.
            if (!this.acceptsDrop()) {
                event.dataTransfer.dropEffect = 'none';
                this.isDragOver = false;
                return;
            }

            event.preventDefault();
            event.dataTransfer.dropEffect = 'move';
            this.isDragOver = true;
        },

        // Leaving the row for its own name or icon is not leaving it.
        handleDragLeave(event) {
            if (event?.relatedTarget && event.currentTarget?.contains(event.relatedTarget)) return;
            this.isDragOver = false;
            this.cancelExpand();
        },

        // A collapsed folder opens under a hovering drag, so a drop can reach its subfolders.
        scheduleExpand() {
            if (this.expandTimer || !this.hasChildren || this.isExpanded) return;
            this.expandTimer = setTimeout(() => {
                this.expandTimer = null;
                if (!this.isExpanded) this.toggleExpand(this.folder.id);
            }, TIMING.DRAG_HOVER_EXPAND_DELAY);
        },

        cancelExpand() {
            clearTimeout(this.expandTimer);
            this.expandTimer = null;
        },

        // The row keeps a spinner in place of its folder icon until the move
        // resolves. handleFolderDrop reads the dataTransfer synchronously, so
        // awaiting it here is safe.
        async handleDrop(event) {
            event.preventDefault();
            this.isDragOver = false;
            this.cancelExpand();

            // dragover already refuses this, but a drop can still arrive from
            // a browser that ignored the dropEffect.
            if (!this.acceptsDrop()) return;

            // Read before awaiting: dragend clears it once the drop returns.
            const draggedFolderId = isFolderDrag() ? folderDrag.id : 0;

            this.isMoving = true;
            // A move that answers quickly shows no spinner at all.
            const spinner = setTimeout(() => { this.isDropping = true; }, TIMING.BUSY_SPINNER_DELAY);
            try {
                if (draggedFolderId) {
                    await this.moveFolderByDrag(draggedFolderId, parseInt(this.folder.id));
                } else {
                    await this.handleFolderDrop(event, this.folder.id);
                }
            } finally {
                clearTimeout(spinner);
                this.isDropping = false;
                this.isMoving = false;
            }
        },
    },
};
</script>
