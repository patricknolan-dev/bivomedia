<template>
    <teleport to="body">
        <div class="bivomedia-modal-overlay" @click.self="$emit('close')">
            <div class="bivomedia-modal bivomedia-tag-manager-modal" ref="dialog" role="dialog" aria-modal="true" :aria-labelledby="dialogTitleId" tabindex="-1">
                <div class="bivomedia-modal-header">
                    <div class="bivomedia-modal-title-wrap">
                        <span class="bivomedia-modal-title-icon">
                            <ModernIcon name="tag" />
                        </span>
                        <h3 :id="dialogTitleId">{{ $t('Manage tags') }}</h3>
                    </div>
                    <button class="bivomedia-modal-close" type="button" :aria-label="$t('Close')" @click="$emit('close')">
                        <ModernIcon name="close" />
                    </button>
                </div>

                <div class="bivomedia-modal-body bivomedia-tag-manager-body">
                    <div v-if="selectedIds.length" class="bivomedia-tag-assign-section">
                        <p class="bivomedia-tag-assign-label">
                            <!-- translators: %s: number of selected items -->
                            {{ $_n('Assign or remove a tag on %s selected item', 'Assign or remove a tag on %s selected items', selectedIds.length, $formatCount(selectedIds.length)) }}
                        </p>
                        <div class="bivomedia-tag-assign-row">
                            <select v-model="assignTagId" class="bivomedia-tag-assign-select" :aria-label="$t('Tag to assign or remove')">
                                <option :value="0" disabled>{{ $t('Choose a tag…') }}</option>
                                <option v-for="tag in tags" :key="tag.id" :value="safeInt(tag.id)">{{ tag.name }}</option>
                            </select>
                            <button
                                type="button"
                                class="bivomedia-modal-btn primary"
                                :disabled="!assignTagId || !!tagging"
                                @click="applyToSelection('assign')"
                            >
                                <ModernIcon v-if="tagging === 'assign'" name="loader" class="bivomedia-spin" />
                                <span>{{ $t('Assign') }}</span>
                            </button>
                            <button
                                type="button"
                                class="bivomedia-modal-btn secondary"
                                :disabled="!assignTagId || !!tagging"
                                @click="applyToSelection('remove')"
                            >
                                <ModernIcon v-if="tagging === 'remove'" name="loader" class="bivomedia-spin" />
                                <span>{{ $t('Remove') }}</span>
                            </button>
                        </div>
                    </div>

                    <div v-if="loading" class="bivomedia-tag-manager-loading">
                        <ModernIcon name="loader" class="bivomedia-spin" />
                        <span>{{ $t('Loading tags…') }}</span>
                    </div>

                    <div v-else-if="!tags.length" class="bivomedia-tag-manager-empty">
                        <ModernIcon name="tag" />
                        <p>{{ $t('No tags yet. Create one below.') }}</p>
                    </div>

                    <div v-else class="bivomedia-tag-manager-list">
                        <div v-for="tag in tags" :key="tag.id" class="bivomedia-tag-manager-row">
                            <template v-if="editingId === safeInt(tag.id)">
                                <!-- translators: %s: tag name -->
                                <input
                                    ref="renameInput"
                                    v-model="editName"
                                    type="text"
                                    class="bivomedia-tag-manager-edit-input"
                                    maxlength="255"
                                    :aria-label="$t('New name for %s', tag.name)"
                                    @keyup.enter="saveRename(tag)"
                                    @keydown.esc.stop="cancelRename"
                                />
                                <button type="button" class="bivomedia-modal-btn primary" :disabled="savingId === safeInt(tag.id)" @click="saveRename(tag)">
                                    {{ $t('Save') }}
                                </button>
                                <button type="button" class="bivomedia-modal-btn secondary" @click="cancelRename">{{ $t('Cancel') }}</button>
                            </template>
                            <template v-else>
                                <span class="bivomedia-tag-manager-name">{{ tag.name }}</span>
                                <span class="bivomedia-tag-manager-count">{{ $formatCount(countFor(tag)) }}</span>
                                <!-- translators: %s: tag name -->
                                <button v-if="canDelete" type="button" class="bivomedia-tag-manager-icon-btn" :title="$t('Rename')" :aria-label="$t('Rename %s', tag.name)" :data-rename-for="safeInt(tag.id)" @click="startRename(tag)">
                                    <ModernIcon name="edit" />
                                </button>
                                <!-- translators: %s: name of what is deleted, e.g. a tag -->
                                <button
                                    v-if="canDelete"
                                    type="button"
                                    class="bivomedia-tag-manager-icon-btn danger"
                                    :title="$t('Delete')"
                                    :aria-label="$t('Delete %s', tag.name)"
                                    :disabled="deletingId === safeInt(tag.id)"
                                    @click="deleteTag(tag)"
                                >
                                    <ModernIcon name="trash" />
                                </button>
                            </template>
                        </div>
                    </div>
                </div>

                <div class="bivomedia-modal-footer bivomedia-tag-manager-footer">
                    <input
                        v-model="newTagName"
                        type="text"
                        :placeholder="$t('New tag name…')"
                        :aria-label="$t('New tag name')"
                        maxlength="255"
                        class="bivomedia-tag-manager-new-input"
                        @keyup.enter="createTag"
                    />
                    <button type="button" class="bivomedia-modal-btn primary" :disabled="!newTagName.trim() || creating" @click="createTag">
                        <ModernIcon v-if="creating" name="loader" class="bivomedia-spin" />
                        <span>{{ $t('Create') }}</span>
                    </button>
                </div>
            </div>
        </div>
    </teleport>
</template>

<script>
import ModernIcon from './ModernIcon.vue';
import { safeInt, restRequest } from '../utils.js';
import { showToast } from '../toast.js';
import closeOnEscape from '@shared/closeOnEscape.js';

export default {
    name: 'TagManagerModal',

    components: { ModernIcon },

    mixins: [closeOnEscape],

    props: {
        selectedIds: { type: Array, default: () => [] },
        objectType: { type: String, default: 'media' },
        // Renaming and deleting change the tag on every type, so both need
        // manage_categories (the server enforces it too).
        canDelete: { type: Boolean, default: false },
    },

    emits: ['close', 'updated', 'tagged'],

    data() {
        return {
            tags: [],
            loading: false,
            creating: false,
            newTagName: '',
            editingId: 0,
            editName: '',
            savingId: 0,
            deletingId: 0,
            assignTagId: 0,
            // 'assign' or 'remove' while that request is out.
            tagging: '',
        };
    },

    mounted() {
        this.fetchTags();
    },

    methods: {
        safeInt,

        // See tagCountFor() in mixins/sidebar/tagsAndViews.js.
        countFor(tag) {
            return safeInt(tag.active_count);
        },

        request(url, options = {}) {
            return restRequest(url, options, this.objectType);
        },

        async fetchTags() {
            this.loading = true;
            try {
                const data = await this.request('tags');
                if (data.success) {
                    this.tags = data.tags;
                }
            } catch {
                // Leave current list in place; user can retry by reopening.
            } finally {
                this.loading = false;
            }
        },

        async createTag() {
            const name = this.newTagName.trim();
            if (!name || this.creating) return;

            this.creating = true;
            try {
                const data = await this.request('tags', {
                    method: 'POST',
                    body: JSON.stringify({ name }),
                });
                if (data.success) {
                    this.newTagName = '';
                    if (data.tags) this.tags = data.tags;
                    this.$emit('updated', this.tags);
                } else {
                    showToast(data.message || this.$t('Failed to create tag.'), { type: 'error' });
                }
            } finally {
                this.creating = false;
            }
        },

        // The Rename button gives way to the field, so focus follows it there,
        // and back to the row's Rename button when the edit ends.
        startRename(tag) {
            if (!this.canDelete) return;
            this.editingId = safeInt(tag.id);
            this.editName = tag.name;
            this.$nextTick(() => {
                const input = this.$refs.renameInput;
                (Array.isArray(input) ? input[0] : input)?.focus();
            });
        },

        cancelRename() {
            const id = this.editingId;
            this.editingId = 0;
            this.editName = '';
            this.$nextTick(() => {
                this.$refs.dialog?.querySelector(`[data-rename-for="${id}"]`)?.focus();
            });
        },

        async saveRename(tag) {
            const id = safeInt(tag.id);
            const name = this.editName.trim();
            if (!name || this.savingId === id) return;

            this.savingId = id;
            try {
                const data = await this.request('tags/' + id, {
                    method: 'PUT',
                    body: JSON.stringify({ name }),
                });
                if (data.success) {
                    this.cancelRename();
                    if (data.tags) this.tags = data.tags;
                    this.$emit('updated', this.tags);
                } else {
                    showToast(data.message || this.$t('Failed to rename tag.'), { type: 'error' });
                }
            } finally {
                this.savingId = 0;
            }
        },

        async deleteTag(tag) {
            if (!this.canDelete) return;
            const id = safeInt(tag.id);
            /* translators: %s: tag name */
            if (!confirm(this.$t('Delete tag "%s"? Items tagged with it will keep their other tags — only this one is removed.', tag.name))) {
                return;
            }

            this.deletingId = id;
            try {
                const data = await this.request('tags/' + id, { method: 'DELETE' });
                if (data.success) {
                    if (data.tags) this.tags = data.tags;
                    this.$emit('updated', this.tags);
                } else {
                    showToast(data.message || this.$t('Failed to delete tag.'), { type: 'error' });
                }
            } finally {
                this.deletingId = 0;
            }
        },

        /** @param {'assign'|'remove'} action */
        async applyToSelection(action) {
            const tagId = this.assignTagId;
            if (!tagId || !this.selectedIds.length || this.tagging) return;

            this.tagging = action;
            try {
                const data = await this.request('tags/' + action, {
                    method: 'POST',
                    body: JSON.stringify({ tag_id: tagId, object_ids: this.selectedIds }),
                });
                if (data.success) {
                    this.assignTagId = 0;
                    if (data.tags) this.tags = data.tags;
                    this.$emit('updated', this.tags);
                    this.$emit('tagged', tagId);
                    if (data.message) showToast(data.message, { type: 'success' });
                } else {
                    const fallback = action === 'assign' ? this.$t('Failed to assign tag.') : this.$t('Failed to remove tag.');
                    showToast(data.message || fallback, { type: 'error' });
                }
            } catch {
                showToast(action === 'assign' ? this.$t('Failed to assign tag.') : this.$t('Failed to remove tag.'), { type: 'error' });
            } finally {
                this.tagging = '';
            }
        },
    },
};
</script>

<style lang="scss" src="../scss/components/tag-manager-modal.scss"></style>
