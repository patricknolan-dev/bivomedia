<template>
    <teleport to="body">
        <div class="bivomedia-modal-overlay" @click.self="$emit('close')">
            <div class="bivomedia-modal" ref="dialog" role="dialog" aria-modal="true" :aria-labelledby="dialogTitleId" tabindex="-1">
                <div class="bivomedia-modal-header">
                    <div class="bivomedia-modal-title-wrap">
                        <span class="bivomedia-modal-title-icon" :style="titleIconStyle">
                            <ModernIcon name="folder" />
                        </span>
                        <h3 :id="dialogTitleId">{{ title }}</h3>
                    </div>
                    <button class="bivomedia-modal-close" type="button" :aria-label="$t('Close')" @click="$emit('close')">
                        <ModernIcon name="close" />
                    </button>
                </div>

                <div class="bivomedia-modal-body">
                    <!-- Folder Name -->
                    <div class="bivomedia-modal-field">
                        <label :for="dialogTitleId + '-name'">{{ $t('Folder name') }}</label>
                        <input
                            :id="dialogTitleId + '-name'"
                            ref="nameInput"
                            v-model="folderName"
                            type="text"
                            :placeholder="$t('Enter folder name…')"
                            maxlength="255"
                            @keyup.enter="submit"
                        />
                    </div>

                    <!-- Parent Folder -->
                    <div class="bivomedia-modal-field">
                        <label for="bivomedia-parent-select">{{ $t('Parent folder') }}</label>
                        <div class="bivomedia-modal-select-wrap">
                            <select id="bivomedia-parent-select" v-model="parentId">
                                <option v-if="allowRoot" :value="0">{{ $t('None (top level)') }}</option>
                                <option
                                    v-for="opt in flatFolderOptions"
                                    :key="opt.id"
                                    :value="opt.id"
                                    :disabled="!opt.canManage"
                                >{{ opt.prefix }}{{ opt.name }}</option>
                            </select>
                            <ModernIcon name="chevronRight" class="bivomedia-modal-select-caret" />
                        </div>
                    </div>

                    <!-- Color -->
                    <div class="bivomedia-modal-field">
                        <label id="bivomedia-color-label">{{ $t('Color') }}</label>
                        <div class="bivomedia-modal-colors" role="radiogroup" aria-labelledby="bivomedia-color-label" @keydown="radioGroupKeydown">
                            <button
                                v-for="c in colors"
                                :key="c"
                                type="button"
                                class="bivomedia-modal-color-dot"
                                :class="{ selected: color === c }"
                                :style="{ backgroundColor: c }"
                                role="radio"
                                :aria-checked="color === c"
                                :tabindex="color === c ? 0 : -1"
                                :aria-label="colorName(c)"
                                :title="colorName(c)"
                                @click="color = c"
                            >
                                <ModernIcon
                                    v-if="color === c"
                                    name="check"
                                    class="bivomedia-modal-color-check"
                                    :style="{ color: checkColor(c) }"
                                />
                            </button>
                        </div>
                    </div>

                    <!-- Error -->
                    <div v-if="error" class="bivomedia-modal-error" role="alert">{{ error }}</div>
                </div>

                <div class="bivomedia-modal-footer">
                    <button class="bivomedia-modal-btn secondary" @click="$emit('close')">{{ $t('Cancel') }}</button>
                    <button class="bivomedia-modal-btn primary" :disabled="!folderName.trim() || loading" @click="submit">
                        <ModernIcon v-if="loading" name="loader" class="bivomedia-spin" />
                        <ModernIcon v-else name="plus" />
                        {{ loading ? $t('Creating…') : $t('Create folder') }}
                    </button>
                </div>
            </div>
        </div>
    </teleport>
</template>

<script>
import { DEFAULT_FOLDER_COLOR, FOLDER_COLORS, FOLDER_COLOR_NAMES } from '../constants.js';
import { flattenForSelect, contrastInk, restRequest } from '../utils.js';
import ModernIcon from './ModernIcon.vue';
import closeOnEscape from '@shared/closeOnEscape.js';
import { radioGroupKeydown } from '@shared/radioGroup.js';

export default {
    name: 'NewFolderModal',

    components: { ModernIcon },

    mixins: [closeOnEscape],

    props: {
        folders: { type: Array, default: () => [] },
        defaultParentId: { type: Number, default: 0 },
        // A user limited to certain folders may only create inside them.
        allowRoot: { type: Boolean, default: true },
    },

    emits: ['close', 'create'],

    data() {
        return {
            folderName: '',
            parentId: this.allowRoot || this.defaultParentId ? this.defaultParentId : (flattenForSelect(this.folders).find(f => f.canManage)?.id ?? 0),
            color: DEFAULT_FOLDER_COLOR,
            loading: false,
            error: '',
            colors: FOLDER_COLORS,
        };
    },

    computed: {
        title() {
            return this.defaultParentId > 0 ? this.$t('Create subfolder') : this.$t('New folder');
        },

        flatFolderOptions() {
            return flattenForSelect(this.folders);
        },

        // The header chip is a live preview: it takes on the chosen folder color
        // so picking a swatch immediately shows how the folder will read.
        titleIconStyle() {
            const c = this.color;
            const n = parseInt(c.slice(1), 16);
            const rgb = `${(n >> 16) & 255}, ${(n >> 8) & 255}, ${n & 255}`;
            return {
                color: c,
                background: `rgba(${rgb}, 0.12)`,
            };
        },
    },

    mounted() {
        this.$nextTick(() => {
            this.$refs.nameInput?.focus();
        });
    },

    methods: {
        radioGroupKeydown,

        colorName(c) {
            return FOLDER_COLOR_NAMES[c] || this.$t('Custom');
        },

        checkColor(c) {
            return contrastInk(c);
        },

        async submit() {
            const name = this.folderName.trim();
            if (!name) return;

            this.loading = true;
            this.error = '';

            try {
                // restRequest stamps the object type, which decides which
                // tree the folder joins.
                const data = await restRequest('folders', {
                    method: 'POST',
                    body: JSON.stringify({ name, parent_id: this.parentId, color: this.color }),
                });

                if (data.success) {
                    this.$emit('create', data);
                } else {
                    this.error = data.message || this.$t('Failed to create folder.');
                }
            } catch (e) {
                this.error = this.$t('Network error. Please try again.');
            } finally {
                this.loading = false;
            }
        },
    },
};
</script>
