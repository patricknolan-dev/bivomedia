<template>
    <teleport to="body">
        <div class="bivomedia-modal-overlay" @click.self="$emit('close')">
            <div class="bivomedia-modal" ref="dialog" role="dialog" aria-modal="true" :aria-labelledby="dialogTitleId" tabindex="-1">
                <div class="bivomedia-modal-header">
                    <div class="bivomedia-modal-title-wrap">
                        <span class="bivomedia-modal-title-icon">
                            <ModernIcon name="info" />
                        </span>
                        <h3 :id="dialogTitleId">{{ $t('Folder details') }}</h3>
                    </div>
                    <button class="bivomedia-modal-close" type="button" :aria-label="$t('Close')" @click="$emit('close')">
                        <ModernIcon name="close" />
                    </button>
                </div>

                <div class="bivomedia-modal-body">
                    <div class="bivomedia-folder-details-head">
                        <span class="bivomedia-folder-details-icon" :style="{ color: folder.color || defaultColor }">
                            <ModernIcon name="folder" />
                        </span>
                        <div>
                            <strong>{{ folder.name }}</strong>
                            <span>{{ folderPath }}</span>
                        </div>
                    </div>

                    <dl class="bivomedia-folder-details-list">
                        <div>
                            <dt>{{ $t('Folder ID') }}</dt>
                            <dd>#{{ folder.id }}</dd>
                        </div>
                        <div>
                            <dt>{{ $t('Parent') }}</dt>
                            <dd>{{ parentName }}</dd>
                        </div>
                        <div>
                            <dt>{{ $t('Media') }}</dt>
                            <dd>{{ $formatCount(mediaCount) }}</dd>
                        </div>
                        <div>
                            <dt>{{ $t('Subfolders') }}</dt>
                            <dd>{{ $formatCount(childCount) }}</dd>
                        </div>
                        <div>
                            <dt>{{ $t('Status') }}</dt>
                            <dd>{{ statusLabel }}</dd>
                        </div>
                        <div>
                            <dt>{{ $t('Color') }}</dt>
                            <dd>
                                <span class="bivomedia-folder-details-color" :style="{ backgroundColor: folder.color || defaultColor }"></span>
                                {{ folder.color || defaultColor }}
                            </dd>
                        </div>
                        <div v-if="createdAt">
                            <dt>{{ $t('Created') }}</dt>
                            <dd>{{ createdAt }}</dd>
                        </div>
                    </dl>
                </div>

                <div class="bivomedia-modal-footer">
                    <button class="bivomedia-modal-btn primary" type="button" @click="$emit('close')">{{ $t('Close') }}</button>
                </div>
            </div>
        </div>
    </teleport>
</template>

<script>
import ModernIcon from './ModernIcon.vue';
import closeOnEscape from '@shared/closeOnEscape.js';
import { safeInt } from '../utils.js';
import { DEFAULT_FOLDER_COLOR } from '../constants.js';
import { indexTree, ancestorsOf } from '../../shared/folderTree.js';
import { formatDateTime } from '../../shared/format.js';

export default {
    name: 'FolderDetailsModal',

    mixins: [closeOnEscape],

    components: { ModernIcon },

    props: {
        folder: { type: Object, required: true },
        folders: { type: Array, default: () => [] },
    },

    emits: ['close'],

    computed: {
        defaultColor: () => DEFAULT_FOLDER_COLOR,

        folderIndex() {
            return indexTree(this.folders);
        },

        ancestors() {
            // The modal's folder is a copy handed in by the parent, so its
            // chain starts from its own parent_id rather than from the index.
            const parentId = safeInt(this.folder.parent_id);
            const parent = parentId > 0 ? this.folderIndex.get(parentId) : null;
            return parent ? ancestorsOf(parent.id, this.folderIndex).concat(parent) : [];
        },

        parentFolder() {
            return this.ancestors.length ? this.ancestors[this.ancestors.length - 1] : null;
        },

        parentName() {
            return this.parentFolder?.name || this.$t('Root level');
        },

        mediaCount() {
            return safeInt(this.folder.item_count);
        },

        childCount() {
            return Array.isArray(this.folder.children) ? this.folder.children.length : 0;
        },

        statusLabel() {
            if (this.folder.is_locked) {
                return this.folder.is_unlocked ? this.$t('Password protected, unlocked') : this.$t('Password protected');
            }
            return this.$t('Open');
        },

        createdAt() {
            return formatDateTime(this.folder.created_at) || this.folder.created_at || '';
        },

        folderPath() {
            const names = this.ancestors.map(folder => folder.name).concat(this.folder.name);

            return names.join(' / ');
        },
    },
};
</script>
