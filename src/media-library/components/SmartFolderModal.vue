<template>
    <teleport to="body">
        <div class="bivomedia-modal-overlay" @click.self="$emit('close')">
            <div class="bivomedia-modal bivomedia-smart-modal" ref="dialog" role="dialog" aria-modal="true" :aria-labelledby="dialogTitleId" tabindex="-1">
                <div class="bivomedia-modal-header">
                    <div class="bivomedia-modal-title-wrap">
                        <span class="bivomedia-modal-title-icon">
                            <ModernIcon name="filter" />
                        </span>
                        <h3 :id="dialogTitleId">{{ $t('Smart folders') }}</h3>
                    </div>
                    <button class="bivomedia-modal-close" type="button" :aria-label="$t('Close')" @click="$emit('close')">
                        <ModernIcon name="close" />
                    </button>
                </div>

                <div class="bivomedia-modal-body bivomedia-smart-body">
                    <!-- Markup in a translation: the strings are the plugin's own, translated in PHP. -->
                    <p class="bivomedia-smart-intro" v-html="$t('A smart folder is a saved search, not a container. Nothing is moved into one — it always shows whatever currently matches its rules, like <em>PNGs added this year</em> or <em>anything with “invoice” in the name</em>.')"></p>

                    <p v-if="error" class="bivomedia-smart-error" role="alert">{{ error }}</p>

                    <div v-if="loading" class="bivomedia-smart-loading">
                        <ModernIcon name="loader" class="bivomedia-spin" />
                        <span>{{ $t('Loading…') }}</span>
                    </div>

                    <template v-else>
                        <div v-if="folders.length" class="bivomedia-smart-list">
                            <div v-for="folder in folders" :key="folder.id" class="bivomedia-smart-row">
                                <span class="bivomedia-smart-row-icon" :style="{ color: folder.color }">
                                    <ModernIcon name="filter" />
                                </span>
                                <div class="bivomedia-smart-row-main">
                                    <div class="bivomedia-smart-row-name">{{ folder.name }}</div>
                                    <div class="bivomedia-smart-row-rules">{{ describe(folder.rules, folder.match) }}</div>
                                </div>
                                <!-- translators: %s: smart folder name -->
                                <button type="button" class="bivomedia-modal-btn secondary" :aria-label="$t('Edit %s', folder.name)" @click="edit(folder)">
                                    {{ $t('Edit') }}
                                </button>
                                <!-- translators: %s: smart folder name -->
                                <button
                                    type="button"
                                    class="bivomedia-modal-btn danger"
                                    :aria-label="$t('Delete %s', folder.name)"
                                    :disabled="deletingId === folder.id"
                                    @click="remove(folder)"
                                >
                                    <ModernIcon v-if="deletingId === folder.id" name="loader" class="bivomedia-spin" />
                                    <span>{{ $t('Delete') }}</span>
                                </button>
                            </div>
                        </div>

                        <p v-else class="bivomedia-smart-empty">{{ $t('No smart folders yet — the first one starts below.') }}</p>

                        <!-- Editor -->
                        <div class="bivomedia-smart-editor">
                            <h4>{{ editingId ? $t('Edit smart folder') : $t('New smart folder') }}</h4>

                            <label class="bivomedia-smart-field">
                                <span>{{ $t('Name') }}</span>
                                <input ref="nameInput" v-model="form.name" type="text" maxlength="255" :placeholder="$t('Large PNGs')" />
                            </label>

                            <div class="bivomedia-smart-field">
                                <span :id="dialogTitleId + '-color'">{{ $t('Color') }}</span>
                                <div class="bivomedia-smart-colors" role="group" :aria-labelledby="dialogTitleId + '-color'">
                                    <button
                                        v-for="color in colors"
                                        :key="color"
                                        type="button"
                                        class="bivomedia-smart-color"
                                        :class="{ 'is-active': form.color === color }"
                                        :style="{ background: color }"
                                        :aria-label="colorName(color)"
                                        :title="colorName(color)"
                                        :aria-pressed="form.color === color"
                                        @click="form.color = color"
                                    ></button>
                                </div>
                            </div>

                            <div class="bivomedia-smart-field">
                                <span>{{ $t('Rules') }}</span>
                                <div class="bivomedia-smart-match">
                                    <label>
                                        <input v-model="form.match" type="radio" value="all" />
                                        {{ $t('Match all rules') }}
                                    </label>
                                    <label>
                                        <input v-model="form.match" type="radio" value="any" />
                                        {{ $t('Match any rule') }}
                                    </label>
                                </div>

                                <div v-for="(rule, index) in form.rules" :key="rule.uid" class="bivomedia-smart-rule">
                                    <!-- translators: %s: rule number -->
                                    <select v-model="rule.type" :aria-label="$t('Rule %s type', index + 1)" @change="rule.value = ''">
                                        <option v-for="type in ruleTypes" :key="type.value" :value="type.value">
                                            {{ type.label }}
                                        </option>
                                    </select>

                                    <!-- translators: %s: rule number -->
                                    <select v-if="rule.type === 'mime_type'" v-model="rule.value" :aria-label="$t('Rule %s value', index + 1)">
                                        <option value="" disabled>{{ $t('Choose a type…') }}</option>
                                        <option v-for="mime in mimeTypes" :key="mime.value" :value="mime.value">
                                            {{ mime.label }}
                                        </option>
                                    </select>
                                    <!-- translators: %s: rule number -->
                                    <input
                                        v-else
                                        v-model="rule.value"
                                        :aria-label="$t('Rule %s value', index + 1)"
                                        :type="rule.type.startsWith('date') ? 'date' : 'text'"
                                        :placeholder="rule.type === 'filename' ? $t('invoice') : ''"
                                    />

                                    <!-- translators: %s: rule number -->
                                    <button
                                        type="button"
                                        class="bivomedia-smart-rule-remove"
                                        :aria-label="$t('Remove rule %s', index + 1)"
                                        @click="form.rules.splice(index, 1)"
                                    >
                                        <ModernIcon name="close" />
                                    </button>
                                </div>

                                <button type="button" class="bivomedia-modal-btn secondary bivomedia-smart-add-rule" @click="addRule">
                                    <ModernIcon name="plus" />
                                    <span>{{ $t('Add rule') }}</span>
                                </button>
                            </div>
                        </div>
                    </template>
                </div>

                <div class="bivomedia-modal-footer bivomedia-smart-footer">
                    <button v-if="editingId" type="button" class="bivomedia-modal-btn secondary" @click="reset">
                        {{ $t('Cancel edit') }}
                    </button>
                    <span class="bivomedia-smart-footer-spacer"></span>
                    <button
                        type="button"
                        class="bivomedia-modal-btn primary"
                        :disabled="!canSave || saving"
                        @click="save"
                    >
                        <ModernIcon v-if="saving" name="loader" class="bivomedia-spin" />
                        <span>{{ editingId ? $t('Save changes') : $t('Create smart folder') }}</span>
                    </button>
                </div>
            </div>
        </div>
    </teleport>
</template>

<script>
import ModernIcon from './ModernIcon.vue';
import closeOnEscape from '@shared/closeOnEscape.js';
import { FOLDER_COLORS, FOLDER_COLOR_NAMES } from '../constants';
import { proRequest, safeInt } from '../utils';
import { $t } from '../../shared/i18n.js';

const RULE_TYPES = [
    { value: 'mime_type', label: $t('File type is') },
    { value: 'filename', label: $t('Name contains') },
    { value: 'date_after', label: $t('Added after') },
    { value: 'date_before', label: $t('Added before') },
];

const MIME_TYPES = [
    { value: 'image', label: $t('Images') },
    { value: 'image/jpeg', label: 'JPEG' },
    { value: 'image/png', label: 'PNG' },
    { value: 'image/gif', label: 'GIF' },
    { value: 'image/webp', label: 'WebP' },
    { value: 'video', label: $t('Video') },
    { value: 'audio', label: $t('Audio') },
    { value: 'application/pdf', label: 'PDF' },
];

// Rules are edited in place and removed mid-list, so each row needs a key
// that survives a splice — an index would hand one row's input state to the
// next.
let ruleUid = 0;
const withUid = (rule) => ({ ...rule, uid: ++ruleUid });

export default {
    name: 'SmartFolderModal',

    mixins: [closeOnEscape],

    components: { ModernIcon },

    emits: ['close', 'updated'],

    data() {
        return {
            folders: [],
            loading: true,
            saving: false,
            deletingId: 0,
            error: '',
            editingId: 0,
            colors: FOLDER_COLORS,
            ruleTypes: RULE_TYPES,
            mimeTypes: MIME_TYPES,
            form: this.blankForm(),
        };
    },

    computed: {
        canSave() {
            return this.form.name.trim() !== ''
                && this.form.rules.length > 0
                && this.form.rules.every(rule => String(rule.value).trim() !== '');
        },
    },

    created() {
        this.load();
    },

    methods: {
        // Overrides the mixin: not while a save is in flight.
        onEscapeKeydown(event) {
            if (event.key === 'Escape' && !this.saving) {
                this.$emit('close');
            }
        },

        blankForm() {
            return {
                name: '',
                color: FOLDER_COLORS[0],
                match: 'all',
                rules: [withUid({ type: 'mime_type', value: 'image' })],
            };
        },

        /** @returns {Promise<boolean>} Whether the list loaded. */
        async load() {
            this.loading = true;
            this.error = '';

            try {
                const data = await proRequest('pro_smart_folders_list');
                this.folders = (data.folders || []).map(folder => ({
                    ...folder,
                    id: safeInt(folder.id),
                }));
                return true;
            } catch (e) {
                /* translators: %s: error message */
                this.error = this.$t('Couldn\'t load smart folders: %s', e.message);
                return false;
            } finally {
                this.loading = false;
            }
        },

        // Hands the sidebar the fresh list so it need not fetch it again;
        // null asks it to refetch.
        async emitUpdated() {
            const loaded = await this.load();
            this.$emit('updated', loaded ? this.folders : null);
        },

        addRule() {
            this.form.rules.push(withUid({ type: 'filename', value: '' }));
        },

        edit(folder) {
            this.editingId = folder.id;
            this.form = {
                name: folder.name,
                color: folder.color || FOLDER_COLORS[0],
                match: folder.match === 'any' ? 'any' : 'all',
                // Copied, not referenced: cancelling an edit must not have
                // already rewritten the row behind it.
                rules: (folder.rules || []).map(rule => withUid({ ...rule })),
            };
            // The editor is below the list; take the keyboard there with it.
            this.$nextTick(() => this.$refs.nameInput?.focus());
        },

        colorName(color) {
            return FOLDER_COLOR_NAMES[color] || this.$t('Custom color');
        },

        reset() {
            this.editingId = 0;
            this.form = this.blankForm();
        },

        async save() {
            this.saving = true;
            this.error = '';

            try {
                await proRequest('pro_smart_folders_save', {
                    id: this.editingId,
                    name: this.form.name.trim(),
                    color: this.form.color,
                    match: this.form.match,
                    // uid is the list key only; the server never sees it.
                    rules: JSON.stringify(this.form.rules.map(({ uid, ...rule }) => rule)),
                });

                this.reset();
                await this.emitUpdated();
            } catch (e) {
                this.error = e.message;
            } finally {
                this.saving = false;
            }
        },

        async remove(folder) {
            // eslint-disable-next-line no-alert
            /* translators: %s: smart folder name */
            if (!window.confirm(this.$t('Delete “%s”? The files it matches are not touched.', folder.name))) {
                return;
            }

            this.deletingId = folder.id;
            this.error = '';

            try {
                await proRequest('pro_smart_folders_delete', { id: folder.id });

                if (this.editingId === folder.id) {
                    this.reset();
                }

                await this.emitUpdated();
            } catch (e) {
                this.error = e.message;
            } finally {
                this.deletingId = 0;
            }
        },

        /**
         * A plain-language summary of the rules, so the list says what a
         * folder does without opening it.
         */
        describe(rules, match = 'all') {
            if (!rules || !rules.length) return this.$t('No rules');

            const parts = rules.map((rule) => {
                const type = RULE_TYPES.find(t => t.value === rule.type);
                const mime = MIME_TYPES.find(m => m.value === rule.value);

                return `${type ? type.label : rule.type} ${mime ? mime.label : rule.value}`;
            });

            // The separator carries the meaning, so "any" does not read as a
            // list of conditions that all hold.
            return parts.join(match === 'any' ? ` ${this.$t('or')} ` : ' · ');
        },
    },
};
</script>

<style lang="scss" src="../scss/components/smart-folder-modal.scss"></style>
