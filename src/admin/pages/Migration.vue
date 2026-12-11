<template>
    <div class="bivomedia-migration-page">
        <div class="bivomedia-page-header">
            <div>
                <h2 class="bivomedia-page-title">{{ $t('Import & Export') }}</h2>
                <p class="bivomedia-page-kicker">
                    {{ $t('Bring folders over from another plugin, or back up and restore BivoMedia\'s own folder structure as a portable file. Nothing here ever changes the other plugin\'s own data — it is only ever read.') }}
                </p>
            </div>
            <div class="bivomedia-page-header-actions">
                <el-select v-model="objectType" size="small" style="width: 160px" :aria-label="$t('Content type')" @change="onObjectTypeChange">
                    <el-option v-for="type in folderTypes" :key="type.key" :label="type.label" :value="type.key" />
                </el-select>
            </div>
        </div>

        <!-- ── Browse: pick a source ──────────────────── -->
        <template v-if="step === 'browse'">
            <el-alert v-if="adaptersError" type="error" :title="adaptersError" show-icon :closable="false" class="bivomedia-migration-alert" />
            <!-- A failed preview stays on this step. -->
            <el-alert v-if="previewError" type="error" :title="previewError" show-icon :closable="false" class="bivomedia-migration-alert" />

            <el-card class="bivomedia-panel" shadow="never">
                <template #header>
                    <div class="bivomedia-panel-header">
                        <span class="bivomedia-panel-icon"><el-icon><Upload /></el-icon></span>
                        <h3 ref="stepHeading" class="bivomedia-panel-title" tabindex="-1">{{ $t('Import from other plugins') }}</h3>
                    </div>
                </template>

                <p v-if="loadingAdapters" class="bivomedia-migration-empty-text">{{ $t('Checking what\'s installed…') }}</p>

                <p v-else-if="!adaptersForType.length" class="bivomedia-migration-empty-text">
                    {{ $t('None of the plugins BivoMedia knows how to read from have folders for this content type.') }}
                </p>

                <ul v-else class="bivomedia-rows bivomedia-migration-sources">
                    <li v-for="adapter in adaptersForType" :key="adapter.slug" class="bivomedia-setting-row bivomedia-migration-source-row">
                        <div class="bivomedia-setting-row-text">
                            <div class="bivomedia-setting-row-title bivomedia-migration-source-title">
                                {{ adapter.label }}
                                <el-tag size="small" :type="adapter.verification === 'verified' ? 'success' : 'warning'" effect="plain">
                                    {{ adapter.verification === 'verified' ? $t('Verified') : $t('Not verified') }}
                                </el-tag>
                            </div>
                            <div class="bivomedia-setting-row-desc">
                                <template v-if="!adapter.active">{{ $t('Not found on this site.') }}</template>
                                <template v-else-if="!adapter.hasData">{{ $t('Found, but it has no folders yet.') }}</template>
                                <template v-else>{{ $t('Ready to preview.') }}</template>
                                <span v-for="(note, i) in adapter.caveats" :key="i" class="bivomedia-migration-caveat"> {{ note }}</span>
                            </div>
                        </div>
                        <div class="bivomedia-setting-row-control">
                            <!-- translators: %s: plugin name -->
                            <el-button
                                size="small"
                                type="primary"
                                :disabled="!adapter.active || !adapter.hasData"
                                :loading="previewing && activeSource === adapter.slug"
                                :aria-label="$t('Preview import from %s', adapter.label)"
                                :data-migration-source="adapter.slug"
                                @click="startPluginPreview(adapter)"
                            >
                                {{ $t('Preview import') }}
                            </el-button>
                        </div>
                    </li>
                </ul>
            </el-card>

            <el-card class="bivomedia-panel" shadow="never">
                <template #header>
                    <div class="bivomedia-panel-header">
                        <span class="bivomedia-panel-icon"><el-icon><FolderOpened /></el-icon></span>
                        <h3 class="bivomedia-panel-title">{{ $t('Folder backup (JSON)') }}</h3>
                    </div>
                </template>

                <div class="bivomedia-setting-row bivomedia-migration-source-row">
                    <div class="bivomedia-setting-row-text">
                        <div class="bivomedia-setting-row-title">{{ $t('Export this content type\'s folders') }}</div>
                        <div class="bivomedia-setting-row-desc">
                            {{ $t('A single JSON file with every folder, its colour, and what\'s filed in it — for a backup, or to move this structure to another BivoMedia site.') }}
                        </div>
                    </div>
                    <div class="bivomedia-setting-row-control">
                        <el-button size="small" :loading="exporting" @click="exportJson">{{ $t('Export') }}</el-button>
                    </div>
                </div>

                <div class="bivomedia-setting-row bivomedia-migration-source-row">
                    <div class="bivomedia-setting-row-text">
                        <div class="bivomedia-setting-row-title">{{ $t('Restore from a backup file') }}</div>
                        <div class="bivomedia-setting-row-desc">
                            {{ $t('Pick a BivoMedia export (.json). Attachments are matched by their stored path first, then by filename, type and exact size — never by filename alone.') }}
                        </div>
                        <div v-if="jsonFile" class="bivomedia-migration-chosen-file">{{ jsonFile.name }}</div>
                    </div>
                    <div class="bivomedia-setting-row-control bivomedia-migration-json-controls">
                        <input ref="fileInput" type="file" accept=".json,application/json" class="bivomedia-migration-file-input" @change="onFileChange" />
                        <el-button size="small" @click="$refs.fileInput.click()">{{ $t('Choose file') }}</el-button>
                        <el-button
                            size="small"
                            type="primary"
                            :disabled="!jsonFile"
                            :loading="previewing && activeSource === 'json'"
                            :aria-label="$t('Preview import from backup file')"
                            data-migration-source="json"
                            @click="startJsonPreview"
                        >
                            {{ $t('Preview import') }}
                        </el-button>
                    </div>
                </div>

                <el-alert v-if="jsonError" type="error" :title="jsonError" show-icon :closable="false" class="bivomedia-migration-alert" />
            </el-card>
        </template>

        <!-- ── Preview: counts, conflicts, policy ─────── -->
        <el-card v-else-if="step === 'preview'" class="bivomedia-panel" shadow="never">
            <template #header>
                <div class="bivomedia-panel-header">
                    <span class="bivomedia-panel-icon"><el-icon><View /></el-icon></span>
                    <!-- translators: %s: import source, e.g. a plugin name -->
                    <h3 ref="stepHeading" class="bivomedia-panel-title" tabindex="-1">{{ $t('Preview — %s', activeLabel) }}</h3>
                </div>
            </template>

            <template v-if="preview">
                <ul v-if="preview.caveats && preview.caveats.length" class="bivomedia-migration-caveat-list">
                    <li v-for="(note, i) in preview.caveats" :key="i">{{ note }}</li>
                </ul>

                <div class="bivomedia-migration-counts">
                    <!-- translators: %s: number of folders -->
                    <div v-html="$_n('%s folder read', '%s folders read', preview.counts.folders, bold(preview.counts.folders))"></div>
                    <!-- translators: %s: number of folders -->
                    <div v-html="$_n('%s folder would be created', '%s folders would be created', preview.counts.willCreate, bold(preview.counts.willCreate))"></div>
                    <!-- translators: %s: number of folders -->
                    <div v-html="$_n('%s folder already matches by identity', '%s folders already match by identity', preview.counts.willMatch, bold(preview.counts.willMatch))"></div>
                    <!-- translators: %s: number of items -->
                    <div v-html="$_n('%s item would be filed', '%s items would be filed', preview.counts.items, bold(preview.counts.items))"></div>
                    <!-- translators: %s: number of items -->
                    <div v-if="preview.counts.unresolvedItems" v-html="$_n('%s item couldn\'t be matched and will be skipped', '%s items couldn\'t be matched and will be skipped', preview.counts.unresolvedItems, bold(preview.counts.unresolvedItems))"></div>
                </div>

                <template v-if="preview.conflicts.length">
                    <p id="bivomedia-migration-conflicts-heading" class="bivomedia-migration-conflicts-heading">
                        <template v-if="preview.conflicts.length === 1">
                            {{ $t('1 name already exists under the same parent. Choose how to resolve it:') }}
                        </template>
                        <template v-else>
                            <!-- translators: %s: number of conflicting names -->
                            {{ $_n('%s name already exists under the same parent. Choose how to resolve each, or pick one rule for all of them:', '%s names already exist under the same parent. Choose how to resolve each, or pick one rule for all of them:', preview.conflicts.length) }}
                        </template>
                    </p>

                    <el-radio-group
                        v-model="policy"
                        class="bivomedia-migration-policy"
                        aria-labelledby="bivomedia-migration-conflicts-heading"
                    >
                        <el-radio v-for="(label, slug) in preview.policies" :key="slug" :value="slug">{{ label }}</el-radio>
                    </el-radio-group>

                    <ul v-if="policy === 'manual'" class="bivomedia-rows bivomedia-migration-conflicts">
                        <li v-for="conflict in preview.conflicts" :key="conflict.source_ref" class="bivomedia-setting-row">
                            <div class="bivomedia-setting-row-text">
                                <div class="bivomedia-setting-row-title">{{ conflict.name }}</div>
                                <!-- translators: %s: folder name -->
                                <div class="bivomedia-setting-row-desc">{{ $t('Matches an existing folder, "%s".', conflict.existingFolderName) }}</div>
                            </div>
                            <div class="bivomedia-setting-row-control">
                                <!-- translators: %s: folder name -->
                                <el-select
                                    v-model="manualChoices[conflict.source_ref]"
                                    size="small"
                                    style="width: 180px"
                                    :aria-label="$t('How to import “%s”', conflict.name)"
                                >
                                    <el-option :label="$t('Skip existing')" value="skip" />
                                    <el-option :label="$t('Reuse matching folder')" value="reuse" />
                                    <el-option :label="$t('Create separate folder')" value="create_separate" />
                                </el-select>
                            </div>
                        </li>
                    </ul>
                </template>

                <ul v-if="preview.errors.length" class="bivomedia-migration-errors">
                    <li v-for="(err, i) in preview.errors" :key="i">
                        {{ errorLine(err) }}
                    </li>
                </ul>

                <el-alert v-if="runError" type="error" :title="runError" show-icon :closable="false" class="bivomedia-migration-alert" />

                <div class="bivomedia-migration-actions">
                    <el-button @click="cancelPreview">{{ $t('Cancel') }}</el-button>
                    <el-button type="primary" :loading="running" @click="runImport">{{ $t('Start import') }}</el-button>
                </div>
            </template>
        </el-card>

        <!-- ── Result ──────────────────────────────────── -->
        <el-card v-else class="bivomedia-panel" shadow="never">
            <template #header>
                <div class="bivomedia-panel-header">
                    <span class="bivomedia-panel-icon"><el-icon><CircleCheck /></el-icon></span>
                    <!-- translators: %s: import source, e.g. a plugin name -->
                    <h3 ref="stepHeading" class="bivomedia-panel-title" tabindex="-1">{{ $t('Import complete — %s', activeLabel) }}</h3>
                </div>
            </template>

            <div v-if="result" class="bivomedia-migration-counts">
                <!-- translators: %s: number of folders -->
                <div v-html="$_n('%s folder created', '%s folders created', result.summary.created, bold(result.summary.created))"></div>
                <!-- translators: %s: number of folders -->
                <div v-html="$_n('%s folder matched or reused', '%s folders matched or reused', result.summary.matched, bold(result.summary.matched))"></div>
                <!-- translators: %s: number of folders -->
                <div v-html="$_n('%s folder skipped', '%s folders skipped', result.summary.skipped, bold(result.summary.skipped))"></div>
                <!-- translators: %s: number of items -->
                <div v-if="result.summary.unresolvedItems" v-html="$_n('%s item couldn\'t be matched', '%s items couldn\'t be matched', result.summary.unresolvedItems, bold(result.summary.unresolvedItems))"></div>
            </div>

            <ul v-if="result && result.summary.errors.length" class="bivomedia-migration-errors">
                <li v-for="(err, i) in result.summary.errors" :key="i">
                    {{ errorLine(err) }}
                </li>
            </ul>

            <div class="bivomedia-migration-actions">
                <el-button type="primary" @click="startOver">{{ $t('Done') }}</el-button>
            </div>
        </el-card>
    </div>
</template>

<script>
import { CircleCheck, FolderOpened, Upload, View } from '@element-plus/icons-vue';
import { adminRequest, adminUpload } from '../api.js';
import { formatBytes, formatCount } from '@shared/format.js';

export default {
    name: 'MigrationPage',
    components: { CircleCheck, FolderOpened, Upload, View },

    data() {
        return {
            objectType: 'media',

            adapters: [],
            loadingAdapters: true,
            adaptersError: '',

            jsonFile: null,
            jsonError: '',
            exporting: false,

            step: 'browse',
            activeSource: '',
            activeLabel: '',

            previewing: false,
            previewError: '',
            preview: null,
            policy: 'skip',
            manualChoices: {},

            running: false,
            runError: '',
            result: null,
        };
    },

    computed: {
        folderTypes() {
            return this.$config?.folderTypes?.length ? this.$config.folderTypes : [{ key: 'media', label: this.$t('Media') }];
        },

        adaptersForType() {
            return this.adapters.filter((adapter) => adapter.objectTypes.includes(this.objectType));
        },
    },

    watch: {
        // Each step replaces the pressed button. Refocus the previewed source
        // on browse, otherwise the step heading so it is announced.
        async step(to) {
            await this.$nextTick();

            const source = to === 'browse' && this.activeSource
                ? this.$el.querySelector(`[data-migration-source="${this.activeSource}"]:not([disabled])`)
                : null;

            (source || this.$refs.stepHeading)?.focus();
        },
    },

    created() {
        this.loadAdapters();
    },

    methods: {
        async loadAdapters() {
            this.loadingAdapters = true;
            this.adaptersError = '';

            try {
                const data = await adminRequest('migration_detect');
                this.adapters = data.adapters || [];
            } catch (e) {
                /* translators: %s: error message */
                this.adaptersError = this.$t('Couldn\'t check for importable plugins: %s', e.message);
            } finally {
                this.loadingAdapters = false;
            }
        },

        onObjectTypeChange() {
            this.previewError = '';
            this.loadAdapters();
        },

        onFileChange(event) {
            const file = event.target.files && event.target.files[0] ? event.target.files[0] : null;
            const max = Number(this.$config?.jsonImportMaxBytes) || 0;

            this.jsonError = '';

            // Over the limit the server answers with a bare 413 or an empty request.
            if (file && max > 0 && file.size > max) {
                this.jsonFile = null;
                event.target.value = '';
                /* translators: 1: the file's size, 2: the largest upload this site accepts, e.g. "9.1 MB" and "2 MB" */
                this.jsonError = this.$t('This file is %1$s, but this site accepts uploads of up to %2$s. Ask your host to raise the upload limit, then try again.', formatBytes(file.size), formatBytes(max));
                return;
            }

            this.jsonFile = file;
        },

        async startPluginPreview(adapter) {
            this.activeSource = adapter.slug;
            this.activeLabel = adapter.label;
            this.previewing = true;
            this.previewError = '';

            try {
                const data = await adminRequest('migration_preview', { source: adapter.slug, object_type: this.objectType });
                this.applyPreview(data);
            } catch (e) {
                /* translators: %s: error message */
                this.previewError = this.$t('Couldn\'t preview this import: %s', e.message);
            } finally {
                this.previewing = false;
            }
        },

        // adminUpload(), since a File can't go URL-encoded.
        async startJsonPreview() {
            if (!this.jsonFile) return;

            this.activeSource = 'json';
            this.activeLabel = this.$t('Folder backup (JSON)');
            this.previewing = true;
            this.previewError = '';
            this.jsonError = '';

            try {
                this.applyPreview(await adminUpload('migration_preview', {
                    source: 'json',
                    object_type: this.objectType,
                    file: this.jsonFile,
                }));
            } catch (e) {
                /* translators: %s: error message */
                this.previewError = this.$t('Couldn\'t preview this import: %s', e.message);
            } finally {
                this.previewing = false;
            }
        },

        applyPreview(data) {
            this.preview = data;
            this.policy = 'skip';
            this.manualChoices = {};
            (data.conflicts || []).forEach((conflict) => {
                this.manualChoices[conflict.source_ref] = 'skip';
            });
            this.step = 'preview';
        },

        cancelPreview() {
            this.step = 'browse';
            this.preview = null;
            this.previewError = '';
            this.runError = '';
        },

        async runImport() {
            this.running = true;
            this.runError = '';

            try {
                const data = await adminRequest('migration_run', {
                    object_type: this.objectType,
                    policy: this.policy,
                    resolutions: this.policy === 'manual' ? this.manualChoices : {},
                });

                this.result = data;
                this.step = 'result';
            } catch (e) {
                /* translators: %s: error message */
                this.runError = this.$t('Couldn\'t run this import: %s', e.message);
            } finally {
                this.running = false;
            }
        },

        startOver() {
            this.step = 'browse';
            this.preview = null;
            this.result = null;
            this.jsonFile = null;
            if (this.$refs.fileInput) this.$refs.fileInput.value = '';
            this.loadAdapters();
        },

        async exportJson() {
            this.exporting = true;

            try {
                const data = await adminRequest('migration_export_url', { object_type: this.objectType });
                window.open(data.url, '_blank');
            } catch (e) {
                /* translators: %s: error message */
                this.jsonError = this.$t('Couldn\'t prepare the export: %s', e.message);
            } finally {
                this.exporting = false;
            }
        },

        // A whole sentence per failure, the folder named inside it.
        errorLine(err) {
            const name = err.name || err.source_ref;

            if (err.message) {
                /* translators: 1: folder name, 2: why it failed (a full sentence) */
                return this.$t('%1$s: %2$s', name, err.message);
            }

            if (err.classification === 'invalid_parent') {
                /* translators: %s: folder name */
                return this.$t('“%s” was skipped: its parent folder could not be found in the source.', name);
            }

            if (err.classification === 'cycle') {
                /* translators: %s: folder name */
                return this.$t('“%s” was skipped: its source folder is part of a circular reference.', name);
            }

            /* translators: %s: folder name */
            return this.$t('“%s” could not be imported.', name);
        },

        // For count lines rendered with v-html.
        bold(count) {
            return `<strong>${formatCount(count)}</strong>`;
        },
    },
};
</script>

<style lang="scss" scoped src="../scss/pages/migration.scss"></style>
