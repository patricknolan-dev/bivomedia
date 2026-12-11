<template>
    <teleport to="body">
        <div class="bivomedia-ml-context-backdrop" @click="$emit('close')" @contextmenu.prevent="$emit('close')"></div>
        <!-- translators: %s: folder name -->
        <div
            ref="menu"
            class="bivomedia-ml-context-menu"
            role="menu"
            :aria-label="$t('Actions for %s', folder.name)"
            :style="{ left: adjustedX + 'px', top: adjustedY + 'px' }"
            @click.stop
            @keydown="onKeydown"
        >
            <div class="bivomedia-ml-context-item" role="menuitem" tabindex="-1" @click="$emit('details', folder)">
                <ModernIcon name="info" />
                <span>{{ $t('Folder details') }}</span>
            </div>

            <template v-if="canManage">
                <div class="bivomedia-ml-context-item" role="menuitem" tabindex="-1" @click="$emit('create-subfolder', folder)">
                    <ModernIcon name="plus" />
                    <span>{{ $t('Create subfolder') }}</span>
                </div>

                <div class="bivomedia-ml-context-item" role="menuitem" tabindex="-1" @click="startRename">
                    <ModernIcon name="edit" />
                    <template v-if="isRenaming">
                        <span class="bivomedia-ml-inline-edit">
                            <input
                                ref="renameInput"
                                v-model="renameName"
                                class="bivomedia-ml-inline-input"
                                maxlength="255"
                                @keydown.enter.stop="confirmRename"
                                @keydown.esc.stop="cancelRename"
                                @blur="confirmRename"
                                @click.stop
                            />
                            <button
                                type="button"
                                class="bivomedia-ml-inline-action confirm"
                                :title="$t('Save')"
                                :aria-label="$t('Save folder name')"
                                @mousedown.prevent
                                @click.stop="confirmRename"
                            >
                                <ModernIcon name="check" />
                            </button>
                            <button
                                type="button"
                                class="bivomedia-ml-inline-action cancel"
                                :title="$t('Cancel')"
                                :aria-label="$t('Cancel rename')"
                                @mousedown.prevent
                                @click.stop="cancelRename"
                            >
                                <ModernIcon name="close" />
                            </button>
                        </span>
                    </template>
                    <template v-else>
                        <span>{{ $t('Rename') }}</span>
                    </template>
                </div>

                <!-- Re-parent -->
                <div v-if="hasMoveTarget" class="bivomedia-ml-context-item" role="menuitem" tabindex="-1" @click="toggleMoveMode">
                    <ModernIcon name="move" />
                    <template v-if="isMoving">
                        <select
                            ref="moveSelect"
                            v-model="moveToParent"
                            class="bivomedia-ml-inline-select"
                            :aria-label="$t('Move folder to')"
                            @change="onMoveChange"
                            @keydown="onMoveKeydown"
                            @pointerdown="movePickedByKey = false"
                            @click.stop
                        >
                            <option :value="-1" disabled>{{ $t('Move to…') }}</option>
                            <option v-if="canCreateRoot" :value="0">{{ $t('Root level') }}</option>
                            <option
                                v-for="opt in moveOptions"
                                :key="opt.id"
                                :value="opt.id"
                                :disabled="opt.disabled"
                            >{{ opt.prefix }}{{ opt.name }}</option>
                        </select>
                    </template>
                    <template v-else>
                        <span>{{ $t('Move to…') }}</span>
                    </template>
                </div>
            </template>

            <div v-if="showProItems" class="bivomedia-ml-context-divider" role="separator"></div>

            <div v-if="showProItems && canShare && isMediaFolder" class="bivomedia-ml-context-item bivomedia-ml-context-item-pro" role="menuitem" tabindex="-1" @click="$emit('share', folder)">
                <ModernIcon name="share" />
                <span>{{ $t('Share folder') }}</span>
                <span v-if="!isPro" class="bivomedia-ml-pro-badge">Pro</span>
            </div>

            <!-- Upload a folder from disk into this one -->
            <div v-if="showProItems && canManage && isMediaFolder" class="bivomedia-ml-context-item bivomedia-ml-context-item-pro" role="menuitem" tabindex="-1" @click="$emit('upload-folder', folder)">
                <ModernIcon name="folderOpen" />
                <span>{{ $t('Upload folder…') }}</span>
                <span v-if="!isPro" class="bivomedia-ml-pro-badge">Pro</span>
            </div>

            <div v-if="showProItems && isMediaFolder" class="bivomedia-ml-context-item bivomedia-ml-context-item-pro" role="menuitem" tabindex="-1" @click="$emit('download', folder)">
                <ModernIcon name="download" />
                <span>{{ $t('Download as ZIP') }}</span>
                <span v-if="!isPro" class="bivomedia-ml-pro-badge">Pro</span>
            </div>

            <div v-if="showProItems && canManage && (canCreateRoot || !isTopLevel)" class="bivomedia-ml-context-item bivomedia-ml-context-item-pro" role="menuitem" tabindex="-1" @click="$emit('duplicate', folder)">
                <ModernIcon name="copy" />
                <span>{{ $t('Duplicate folder') }}</span>
                <span v-if="!isPro" class="bivomedia-ml-pro-badge">Pro</span>
            </div>

            <div v-if="showLockAction" class="bivomedia-ml-context-item bivomedia-ml-context-item-pro" role="menuitem" tabindex="-1" @click="$emit('toggle-lock', folder)">
                <ModernIcon :name="isFolderLocked ? 'unlock' : 'lock'" />
                <span>{{ lockActionLabel }}</span>
                <span v-if="!isPro" class="bivomedia-ml-pro-badge">Pro</span>
            </div>

            <template v-if="canManage">
                <div class="bivomedia-ml-context-divider" role="separator"></div>

                <div id="bivomedia-ctx-color-label" class="bivomedia-ml-context-label">{{ $t('Color') }}</div>
                <div class="bivomedia-ml-color-picker" role="group" aria-labelledby="bivomedia-ctx-color-label">
                    <button
                        v-for="c in colors"
                        :key="c"
                        type="button"
                        class="bivomedia-ml-color-dot"
                        :class="{ selected: folder.color === c }"
                        :style="{ backgroundColor: c }"
                        role="menuitemradio"
                        tabindex="-1"
                        :aria-checked="folder.color === c"
                        :aria-label="colorName(c)"
                        :title="colorName(c)"
                        @click="$emit('change-color', folder, c)"
                    >
                        <ModernIcon
                            v-if="folder.color === c"
                            name="check"
                            class="bivomedia-modal-color-check"
                            :style="{ color: checkColor(c) }"
                        />
                    </button>
                </div>

                <template v-if="canDelete">
                    <div class="bivomedia-ml-context-divider" role="separator"></div>

                    <div class="bivomedia-ml-context-item danger" role="menuitem" tabindex="-1" @click="$emit('delete', folder)">
                        <ModernIcon name="trash" />
                        <span>{{ $t('Delete') }}</span>
                    </div>
                </template>
            </template>
        </div>
    </teleport>
</template>

<script>
import { FOLDER_COLORS, FOLDER_COLOR_NAMES } from '../constants.js';
import { contrastInk, flattenForSelect, isRtl } from '../utils.js';
import ModernIcon from './ModernIcon.vue';
import { SHOW_PRO_UPSELLS } from '@shared/proUpsell.js';

export default {
    name: 'FolderContextMenu',

    components: { ModernIcon },

    props: {
        x: { type: Number, required: true },
        y: { type: Number, required: true },
        folder: { type: Object, required: true },
        allFolders: { type: Array, default: () => [] },
        isPro: { type: Boolean, default: false },
        canManageLocks: { type: Boolean, default: false },
        // False for a view-only user (Pro access rules).
        canManage: { type: Boolean, default: true },
        canShare: { type: Boolean, default: true },
        // Edit-level users organise but cannot delete.
        canDelete: { type: Boolean, default: true },
        // False for a user limited to certain folders.
        canCreateRoot: { type: Boolean, default: true },
    },

    emits: ['close', 'create-subfolder', 'rename', 'details', 'duplicate', 'share', 'toggle-lock', 'change-color', 'delete', 'move', 'download', 'upload-folder'],

    data() {
        return {
            isRenaming: false,
            renameName: '',
            isMoving: false,
            moveToParent: -1,
            // Some browsers fire change on each arrow press in a closed
            // select, so from the keyboard only Enter moves the folder.
            movePickedByKey: false,
            colors: FOLDER_COLORS,
        };
    },

    computed: {
        // Without Pro these are upgrade prompts, shown only when upsells are on.
        showProItems() {
            return this.isPro || SHOW_PRO_UPSELLS;
        },

        // Opens toward the inline end (leftwards in RTL), kept on screen.
        adjustedX() {
            const menuWidth = 200;
            if (isRtl()) {
                return Math.max(10, this.x - menuWidth);
            }
            return this.x + menuWidth > window.innerWidth
                ? window.innerWidth - menuWidth - 10
                : this.x;
        },

        adjustedY() {
            const menuHeight = 395;
            return this.y + menuHeight > window.innerHeight
                ? window.innerHeight - menuHeight - 10
                : this.y;
        },

        // A folder cannot move into its own subtree. Both sides come from
        // flattenForSelect(), which casts PHP's string ids to numbers.
        moveOptions() {
            const blocked = new Set(flattenForSelect([this.folder]).map(f => f.id));

            return flattenForSelect(this.allFolders).map(option => ({
                ...option,
                disabled: blocked.has(option.id) || !option.canManage,
            }));
        },

        // Top level of this user's tree; folders whose parent is outside their
        // access are lifted there, so parent_id alone won't do.
        isTopLevel() {
            return this.allFolders.some(f => Number(f.id) === Number(this.folder.id));
        },

        hasMoveTarget() {
            return this.canCreateRoot || this.moveOptions.some(option => !option.disabled);
        },

        // Share, folder upload and ZIP download all work on files.
        isMediaFolder() {
            return (this.folder?.object_type || 'media') === 'media';
        },

        isFolderLocked() {
            return Boolean(this.folder?.is_locked);
        },

        // Locks only apply to media; on other trees an admin can still remove
        // an existing lock. A user who already unlocked has nothing to enter.
        showLockAction() {
            if ((this.folder?.object_type || 'media') !== 'media') {
                return this.isPro && this.canManageLocks && this.isFolderLocked;
            }

            if (!this.isPro) return SHOW_PRO_UPSELLS;

            return this.canManageLocks || (this.isFolderLocked && !this.folder.is_unlocked);
        },

        lockActionLabel() {
            if (!this.isPro) return this.$t('Password protect');
            if (this.canManageLocks) {
                return this.isFolderLocked ? this.$t('Remove password') : this.$t('Password protect');
            }
            return this.$t('Enter password');
        },
    },

    mounted() {
        this.$nextTick(() => this.items()[0]?.focus());
    },

    methods: {
        items() {
            return Array.from(this.$refs.menu?.querySelectorAll('[role="menuitem"], [role="menuitemradio"]') || []);
        },

        // Escape is handled by the sidebar's global shortcut; the rename input
        // and move select keep their own keys.
        onKeydown(event) {
            if (event.target.closest('input, select, .bivomedia-ml-inline-action')) return;

            if (event.key === 'Tab') {
                this.$emit('close');
                return;
            }

            const items = this.items();
            const index = items.indexOf(event.target);

            if ((event.key === 'Enter' || event.key === ' ') && index !== -1) {
                event.preventDefault();
                event.target.click();
                return;
            }

            const last = items.length - 1;
            const next = {
                ArrowDown: index >= last ? 0 : index + 1,
                ArrowUp: index <= 0 ? last : index - 1,
                Home: 0,
                End: last,
            }[event.key];

            if (next === undefined) return;

            event.preventDefault();
            items[next]?.focus();
        },

        colorName(c) {
            return FOLDER_COLOR_NAMES[c] || this.$t('Custom');
        },

        checkColor(c) {
            return contrastInk(c);
        },

        startRename() {
            this.isRenaming = true;
            this.renameName = this.folder.name;
            this.$nextTick(() => {
                this.$refs.renameInput?.focus();
                this.$refs.renameInput?.select();
            });
        },

        // Enter closes the menu, which blurs the input and calls this again;
        // the flag makes that a no-op. Escape is stopped on keydown so the
        // sidebar's shortcut can't close the menu (and commit) first.
        confirmRename() {
            if (!this.isRenaming) return;
            this.isRenaming = false;

            const name = this.renameName.trim();
            if (name && name !== this.folder.name) {
                this.$emit('rename', this.folder, name);
            } else {
                this.$emit('close');
            }
        },

        cancelRename() {
            if (!this.isRenaming) return;
            this.isRenaming = false;
            this.$emit('close');
        },

        toggleMoveMode() {
            this.isMoving = true;
            this.moveToParent = -1;
            this.$nextTick(() => {
                this.$refs.moveSelect?.focus();
            });
        },

        onMoveKeydown(event) {
            if (event.key === 'Enter') {
                event.preventDefault();
                event.stopPropagation();
                this.confirmMove();
                return;
            }

            if (event.key !== 'Escape' && event.key !== 'Tab') {
                this.movePickedByKey = true;
            }
        },

        onMoveChange() {
            if (!this.movePickedByKey) {
                this.confirmMove();
            }
        },

        confirmMove() {
            if (this.moveToParent >= 0) {
                this.$emit('move', this.folder, this.moveToParent);
            }
        },
    },
};
</script>
