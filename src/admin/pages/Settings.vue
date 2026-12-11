<template>
    <div class="bivomedia-settings-page">
        <div class="bivomedia-page-header bivomedia-settings-header">
            <div>
                <h2 class="bivomedia-page-title">{{ $t('Settings') }}</h2>
                <p class="bivomedia-page-kicker">
                    {{ $t('Defaults for folders, browsing, and galleries. Changes apply everywhere BivoMedia appears — the Media Library sidebar, the Posts and Pages screens, and galleries.') }}
                </p>
            </div>
        </div>

        <el-alert
            v-if="loadError"
            type="error"
            show-icon
            :closable="false"
            class="bivomedia-settings-load-error"
        >
            <template #title>
                {{ $t('Couldn\'t load your saved settings. What\'s shown below is not what\'s stored — saving now would overwrite it with these defaults.') }}
            </template>
            <p class="bivomedia-settings-load-error__reason">{{ loadError }}</p>
            <el-button size="small" :loading="loading" @click="loadSettings">{{ $t('Retry') }}</el-button>
        </el-alert>

        <el-card class="bivomedia-settings-card" shadow="never" v-loading="loading">
            <!-- Folders -->
            <div class="bivomedia-settings-section">
                <div class="bivomedia-settings-section-heading">
                    <span class="bivomedia-settings-section-icon"><el-icon><FolderOpened /></el-icon></span>
                    <div class="bivomedia-settings-section-heading-text">
                        <h3 class="bivomedia-settings-section-title">{{ $t('Folders') }}</h3>
                        <small>{{ $t('Which content types use folders, and where each one starts.') }}</small>
                    </div>
                </div>

                <SettingRow
                    :title="$t('Use folders with')"
                    :description="folderTypesDescription"
                    wide
                >
                    <el-select
                        v-model="form.folder_object_types"
                        multiple
                        :placeholder="$t('Select content types')"
                        class="bivomedia-folder-types-select"
                        :aria-label="$t('Use folders with')"
                    >
                        <el-option
                            v-for="type in folderTypes"
                            :key="type.key"
                            :label="type.label"
                            :value="type.key"
                        />
                    </el-select>
                </SettingRow>

                <SettingRow
                    v-if="enabledFolderTypes.length"
                    :title="$t('Default folders')"
                    :description="$t('Where each content type opens by default. Each type has its own folders, so a picker only lists that type\'s. This only sets the starting view — existing items aren\'t moved.')"
                    wide
                >
                    <DefaultFolderPickers :types="enabledFolderTypes" :form="form" @change="patchForm" />
                </SettingRow>
            </div>

            <!-- Features -->
            <div class="bivomedia-settings-section">
                <div class="bivomedia-settings-section-heading">
                    <span class="bivomedia-settings-section-icon"><el-icon><MagicStick /></el-icon></span>
                    <div class="bivomedia-settings-section-heading-text">
                        <h3 class="bivomedia-settings-section-title">{{ $t('Features') }}</h3>
                        <small>{{ $t('Controls that change available organization tools.') }}</small>
                    </div>
                </div>

                <SettingRow
                    :title="$t('Folder colors')"
                    :description="$t('Adds a color swatch to every folder row so you can spot a folder in the tree without reading its name.')"
                >
                    <el-switch v-model="form.enable_colors" :aria-label="$t('Folder colors')" />
                </SettingRow>

                <SettingRow v-if="showPro" :title="$t('Tags')" pro>
                    <template #description>
                        <template v-if="isPro">
                            {{ $t('Shows tag chips and the tag manager in the Media Library sidebar. Turning this off hides them and stops tag filters from being applied — your tags themselves are kept.') }}
                        </template>
                        <template v-else>
                            {{ $t('Tagging requires Pro. Leaving this on means the Media Library sidebar shows an upgrade prompt where the tag list would be; any tags already created stay in the database untouched.') }}
                        </template>
                    </template>
                    <el-switch v-model="form.enable_tags" :aria-label="$t('Tags')" />
                </SettingRow>

                <SettingRow
                    v-if="aiAvailable"
                    :title="$t('AI alt text')"
                    :description="$t('Adds a Generate button to the bulk alt text editor. The provider, model, and API key live on their own screen, since a key is not part of these settings and is never sent back to the browser.')"
                >
                    <el-button @click="$router.push('/ai')">{{ $t('Open AI configuration') }}</el-button>
                </SettingRow>

                <SettingRow
                    :title="$t('Missing alt text')"
                    :description="$t('Adds a Missing alt text entry under Smart folders in the Media Library sidebar, counting images with no alt text; it opens the bulk editor. Turning this off also skips the count query on every Media Library load.')"
                >
                    <el-switch
                        v-model="form.enable_alt_text_view"
                        :aria-label="$t('Missing alt text')"
                    />
                </SettingRow>

                <SettingRow v-if="showPro" :title="$t('Smart folders')" pro>
                    <template #description>
                        <template v-if="isPro">
                            {{ $t('Adds saved searches to the Media Library sidebar — a folder that always shows whatever matches its rules, like PNGs added this year. Nothing is moved into one, so turning this off hides them and keeps the rules.') }}
                        </template>
                        <template v-else>
                            {{ $t('Saved searches require Pro. Leaving this on means the Media Library sidebar shows an upgrade prompt where they would be listed.') }}
                        </template>
                    </template>
                    <el-switch
                        v-model="form.enable_smart_folders"
                        :aria-label="$t('Smart folders')"
                    />
                </SettingRow>

                <SettingRow
                    :title="$t('Replace file')"
                    :description="$t('Adds a Replace File control to the attachment editor, so a new file can take over an existing attachment without changing its ID, folders, or anywhere it is used. The file it replaces is kept, so the swap can be undone from History.')"
                >
                    <el-switch
                        v-model="form.enable_media_replace"
                        :aria-label="$t('Replace file')"
                    />
                </SettingRow>

                <SettingRow v-if="showPro" :title="$t('Rename file')" pro>
                    <template #description>
                        <template v-if="isPro">
                            {{ $t('Adds a Rename File control to the attachment editor. It renames every generated size too, updates the places the file is used, and leaves a redirect so links already published keep working.') }}
                        </template>
                        <template v-else>
                            {{ $t('Renaming requires Pro. Files can still be replaced without it — a replacement that keeps the same name changes no URLs at all.') }}
                        </template>
                    </template>
                    <el-switch
                        v-model="form.enable_media_rename"
                        :disabled="!isPro"
                        :aria-label="$t('Rename file')"
                    />
                </SettingRow>

                <SettingRow
                    :title="$t('Upload to folder picker')"
                    :description="$t('Adds a folder chooser to the uploader in the Media Library, so uploads land in the folder you pick instead of Uncategorized.')"
                >
                    <el-switch
                        v-model="form.enable_upload_folder"
                        :aria-label="$t('Upload to folder picker')"
                    />
                </SettingRow>

                <SettingRow
                    :title="$t('Folder sidebar in the media picker')"
                    :description="$t('Shows the folder tree inside the “Select or Upload Media” dialog that opens from the block and post editors. Turning this off leaves the Media Library page untouched — only the picker goes back to WordPress\' default layout.')"
                >
                    <el-switch
                        v-model="form.enable_modal_sidebar"
                        :aria-label="$t('Folder sidebar in the media picker')"
                    />
                </SettingRow>
            </div>

            <!-- Display -->
            <div class="bivomedia-settings-section">
                <div class="bivomedia-settings-section-heading">
                    <span class="bivomedia-settings-section-icon"><el-icon><Monitor /></el-icon></span>
                    <div class="bivomedia-settings-section-heading-text">
                        <h3 class="bivomedia-settings-section-title">{{ $t('Display') }}</h3>
                        <small>{{ $t('Default browsing preferences for the admin workspace.') }}</small>
                    </div>
                </div>

                <SettingRow
                    :title="$t('Default tree view')"
                    :description="$t('Classic shows folder icons at full row height, Compact tightens row spacing and text size, Minimal hides folder icons for the leanest sidebar.')"
                >
                    <el-radio-group v-model="form.default_tree_view" :aria-label="$t('Default tree view')">
                        <el-radio-button v-for="view in treeViews" :key="view.value" :value="view.value">{{ view.label }}</el-radio-button>
                    </el-radio-group>
                </SettingRow>

                <SettingRow
                    :title="$t('Items per page')"
                    :description="$t('How many media items load at once in the folder browser.')"
                >
                    <el-input-number
                        v-model="form.items_per_page"
                        :min="10"
                        :max="100"
                        :step="10"
                        :aria-label="$t('Items per page')"
                    />
                </SettingRow>

                <SettingRow
                    :title="$t('Default sort')"
                    :description="$t('Which field folder views are sorted by until changed manually.')"
                >
                    <el-select v-model="form.default_sort" class="bivomedia-settings-select" :aria-label="$t('Default sort')">
                        <el-option v-for="option in sortOptions" :key="option.value" :label="option.label" :value="option.value" />
                    </el-select>
                </SettingRow>

                <SettingRow
                    :title="$t('Default sort order')"
                    :description="$t('Descending puts the newest dates and the end of the alphabet first; ascending is the reverse.')"
                >
                    <el-select v-model="form.default_sort_order" class="bivomedia-settings-select" :aria-label="$t('Default sort order')">
                        <el-option :label="$t('Descending')" value="desc" />
                        <el-option :label="$t('Ascending')" value="asc" />
                    </el-select>
                </SettingRow>
            </div>

            <!-- Gallery -->
            <div class="bivomedia-settings-section">
                <div class="bivomedia-settings-section-heading">
                    <span class="bivomedia-settings-section-icon"><el-icon><Picture /></el-icon></span>
                    <div class="bivomedia-settings-section-heading-text">
                        <h3 class="bivomedia-settings-section-title">{{ $t('Gallery') }}</h3>
                        <small>{{ $t('Default layout for folder galleries.') }}</small>
                    </div>
                </div>

                <SettingRow
                    :title="$t('Default gallery layout')"
                    :description="$t('Grid arranges images in even columns, Masonry preserves each image\'s natural height. Change the shortcode/block for a single gallery from the Gallery page.')"
                >
                    <el-radio-group v-model="form.gallery_layout" :aria-label="$t('Default gallery layout')">
                        <el-radio-button value="grid">{{ $t('Grid') }}</el-radio-button>
                        <el-radio-button value="masonry">{{ $t('Masonry') }}</el-radio-button>
                    </el-radio-group>
                </SettingRow>
            </div>

            <!-- Data -->
            <div class="bivomedia-settings-section">
                <div class="bivomedia-settings-section-heading">
                    <span class="bivomedia-settings-section-icon"><el-icon><Delete /></el-icon></span>
                    <div class="bivomedia-settings-section-heading-text">
                        <h3 class="bivomedia-settings-section-title">{{ $t('Data') }}</h3>
                        <small>{{ $t('What happens to your folders when the plugin is deleted.') }}</small>
                    </div>
                </div>

                <SettingRow
                    :title="$t('Clear all data on uninstall')"
                    :description="$t('Deleting the plugin normally keeps your folders, tags, history and settings so they are there again if you reinstall. Turn this on to remove all of it — including kept originals from Replace File — when the plugin is deleted. Your media files are never touched.')"
                >
                    <el-switch
                        v-model="form.clear_all_data"
                        class="bivomedia-switch--danger"
                        :before-change="confirmClearAllData"
                        :aria-label="$t('Clear all data on uninstall')"
                    />
                </SettingRow>
            </div>

            <!-- Actions -->
            <div class="bivomedia-settings-savebar">
                <el-button class="bivomedia-reset-button" type="danger" text @click="handleReset">
                    {{ $t('Reset to defaults') }}
                </el-button>
                <div class="bivomedia-settings-savebar-status" role="status" aria-live="polite">
                    <transition name="bivomedia-save-fade" mode="out-in">
                        <span v-if="justSaved" key="saved" class="bivomedia-save-confirm">
                            <el-icon class="bivomedia-save-status-icon"><Check /></el-icon>
                            {{ $t('All changes saved') }}
                        </span>
                        <span v-else-if="saveError" key="error" class="bivomedia-save-error">
                            <el-icon class="bivomedia-save-status-icon"><WarningFilled /></el-icon>
                            {{ saveError }}
                        </span>
                        <span v-else-if="isDirty" key="dirty" class="bivomedia-save-dirty">
                            {{ $t('Unsaved changes') }}
                        </span>
                        <span v-else key="idle"></span>
                    </transition>
                </div>
                <el-button type="primary" :loading="saving" :disabled="!isDirty || Boolean(loadError)" @click="save">
                    {{ $t('Save settings') }}
                </el-button>
            </div>
        </el-card>
    </div>
</template>

<script>
import { ElMessageBox } from 'element-plus';
import { Check, Delete, FolderOpened, MagicStick, Monitor, Picture, WarningFilled } from '@element-plus/icons-vue';
import DefaultFolderPickers from '../components/DefaultFolderPickers.vue';
import SettingRow from '../components/SettingRow.vue';
import unsavedChanges from '../mixins/unsavedChanges.js';
import { $t } from '../../shared/i18n.js';
import { SHOW_PRO_UPSELLS } from '../../shared/proUpsell.js';

// The form's starting values are the server's own defaults, published in
// the config, so a default changed in SettingsModel is not masked by a copy
// here. A missing config (a Node harness, say) falls back to an empty form
// that fetchSettings() fills in.
const DEFAULT_FORM = window.BivoMediaConfig?.settingsDefaults || {};

const FALLBACK_FOLDER_TYPES = [
    { key: 'media', label: $t('Media') },
    { key: 'post', label: $t('Posts') },
    { key: 'page', label: $t('Pages') },
];

export default {
    name: 'SettingsPage',
    components: {
        Check, DefaultFolderPickers, Delete, FolderOpened, MagicStick, Monitor, Picture, SettingRow, WarningFilled,
    },
    mixins: [unsavedChanges],
    data() {
        return {
            // PHP enumerates the registered post types; the three below are
            // only a fallback for an absent config object.
            folderTypes: this.$config?.folderTypes?.length
                ? this.$config.folderTypes
                : FALLBACK_FOLDER_TYPES,
            isPro: Boolean(this.$config?.isPro),
            sortOptions: this.$config?.sortOptions || [],
            treeViews: this.$config?.treeViews || [],
            form: { ...DEFAULT_FORM },
            saving: false,
            loading: false,
            // Why the stored settings didn't load ('' once they have).
            loadError: '',
        };
    },
    computed: {
        aiAvailable() {
            return Boolean(this.$config?.altTextAI?.available);
        },

        // Pro rows: the real setting with Pro, an upsell row only when upsells are on.
        showPro() {
            return this.isPro || SHOW_PRO_UPSELLS;
        },

        folderTypesDescription() {
            if (this.isPro) {
                return this.$t('Media, Posts, Pages, and any custom post types this site registers. Turning a type off hides its folders everywhere in BivoMedia, including the folder tree and default-folder picker below.');
            }
            return SHOW_PRO_UPSELLS
                ? this.$t('Media, Posts and Pages. Turning a type off hides its folders everywhere in BivoMedia, including the folder tree and default-folder picker below. Folders for custom post types come with BivoMedia Pro.')
                : this.$t('Media, Posts and Pages. Turning a type off hides its folders everywhere in BivoMedia, including the folder tree and default-folder picker below.');
        },

        enabledFolderTypes() {
            return this.folderTypes.filter((type) => this.form.folder_object_types.includes(type.key));
        },
    },
    watch: {
        'form.folder_object_types'(val, oldVal) {
            if (!val.length && oldVal?.length) {
                this.form.folder_object_types = oldVal;
                this.$message.warning(this.$t('At least one content type must stay enabled.'));
            }
        },
    },
    async created() {
        this.$store.dispatch('fetchFolders').catch(() => {});
        await this.loadSettings();
    },
    beforeRouteLeave(to, from, next) {
        this.confirmDiscardIfDirty(this.$t('You have unsaved settings changes. Leave without saving?'))
            .then((ok) => next(ok ? undefined : false));
    },
    methods: {
        // DefaultFolderPickers reports the fields it changed.
        patchForm(patch) {
            Object.assign(this.form, patch);
        },

        async loadSettings() {
            this.loading = true;
            this.loadError = '';
            const res = await this.$store.dispatch('fetchSettings');

            if (res && res.success) {
                const settings = this.$store.state.settings;
                if (settings && Object.keys(settings).length) {
                    this.form = { ...this.form, ...settings };
                }
                // A stored type this site no longer offers (a removed plugin's
                // CPT, or any CPT without Pro) would show as a bare slug; saving
                // drops it anyway, so the form leaves it out from the start.
                const offered = this.folderTypes.map((type) => type.key);
                this.form.folder_object_types = (this.form.folder_object_types || [])
                    .filter((key) => offered.includes(key));
            } else if (!res?.denied) {
                // Nothing loaded, so the form is still just DEFAULT_FORM — saving
                // it now would overwrite whatever is actually stored.
                // The alert keeps the server's reason on screen, so no toast.
                this.loadError = res?.data?.message || this.$t('The request could not be completed.');
            }

            // Whatever this ended up with is the baseline; the mask must not
            // outlive a failure, and a failed load must not read as dirty.
            this.snapshotSaved();
            this.loading = false;
        },

        async save() {
            if (!this.isDirty || this.saving || this.loadError) return;
            this.saving = true;
            this.saveError = '';
            const res = await this.$store.dispatch('saveSettings', this.form);
            this.saving = false;

            if (res && res.success) {
                this.markSaved();
                this.$message.success(this.$t('Settings saved'));
            } else if (!res?.denied) {
                this.saveError = res?.data?.message || this.$t('Couldn\'t save. Try again.');
                this.$message.error(res?.data?.message || this.$t('Failed to save settings'));
            }
        },

        // Turning this on arms an irreversible wipe, so it confirms; turning it off doesn't.
        async confirmClearAllData() {
            if (this.form.clear_all_data) return true;
            try {
                await ElMessageBox.confirm(
                    this.$t('When BivoMedia is deleted, its folders, tags, history, settings and the originals kept by Replace File are removed for good. Your media files are not touched. This takes effect when you save.'),
                    this.$t('Clear all data on uninstall?'),
                    {
                        confirmButtonText: this.$t('Turn on'),
                        cancelButtonText: this.$t('Cancel'),
                        type: 'warning',
                        confirmButtonClass: 'el-button--danger',
                    }
                );
                return true;
            } catch {
                return false;
            }
        },

        async handleReset() {
            // The dialog's own rejection is a cancel; a rejection from the
            // request is not, so the two are kept apart.
            try {
                await ElMessageBox.confirm(
                    this.$t('Reset all settings to their default values? This cannot be undone.'),
                    this.$t('Reset settings'),
                    {
                        confirmButtonText: this.$t('Reset'),
                        cancelButtonText: this.$t('Cancel'),
                        type: 'warning',
                        confirmButtonClass: 'el-button--danger',
                    }
                );
            } catch {
                return; // cancelled
            }

            this.loading = true;
            try {
                const res = await this.$store.dispatch('resetSettings');
                if (res?.denied) return;

                if (res && res.success) {
                    this.form = { ...this.form, ...res.data.settings };
                    this.markSaved();
                    this.$message.success(res.data?.message || this.$t('Settings reset to defaults'));
                } else {
                    this.$message.error(res?.data?.message || this.$t('Failed to reset settings'));
                }
            } catch (error) {
                this.$message.error(error.message || this.$t('Failed to reset settings'));
            } finally {
                this.loading = false;
            }
        },
    },
};
</script>

