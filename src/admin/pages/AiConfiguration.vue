<template>
    <ProUpgrade v-if="!aiAvailable" />

    <div v-else class="bivomedia-settings-page bivomedia-ai-page">
        <div class="bivomedia-page-header bivomedia-settings-header">
            <div>
                <h2 class="bivomedia-page-title">{{ $t('AI Configuration') }}</h2>
                <p class="bivomedia-page-kicker">
                    {{ $t('Which AI service BivoMedia uses to write alt text, and the account it bills. Nothing is sent anywhere until you press Generate in the bulk alt text editor.') }}
                </p>
            </div>
            <el-tag v-if="configured" type="success" round>{{ $t('Ready') }}</el-tag>
            <el-tag v-else type="info" round>{{ $t('Not set up') }}</el-tag>
        </div>

        <el-card class="bivomedia-settings-card" shadow="never" v-loading="loading">
            <el-alert
                v-if="loadError"
                type="error"
                :title="loadError"
                :closable="false"
                show-icon
                class="bivomedia-ai-alert bivomedia-settings-load-error"
            >
                {{ $t('Saving is off until they load, so these defaults can\'t overwrite what\'s stored.') }}
                <el-button size="small" :loading="loading" @click="fetchConfig">{{ $t('Retry') }}</el-button>
            </el-alert>

            <!-- Switch -->
            <div class="bivomedia-settings-section">
                <SettingRow
                    :title="$t('Enable AI')"
                    :description="$t('Adds a Generate button to the bulk alt text editor. Turning this off hides it everywhere and leaves the settings below untouched.')"
                >
                    <el-switch v-model="form.enabled" :aria-label="$t('Enable AI')" />
                </SettingRow>
            </div>

            <!-- Model setup -->
            <div class="bivomedia-settings-section" :class="{ 'is-muted': !form.enabled }">
                <div class="bivomedia-settings-section-heading">
                    <span class="bivomedia-settings-section-icon"><el-icon><MagicStick /></el-icon></span>
                    <div class="bivomedia-settings-section-heading-text">
                        <h3 class="bivomedia-settings-section-title">{{ $t('AI model setup') }}</h3>
                        <small>{{ $t('The service that reads your images, and which of its models does it.') }}</small>
                    </div>
                </div>

                <SettingRow :title="$t('Provider')" :description="$t('Select the AI service you want to use.')">
                    <el-select
                        v-model="form.provider"
                        class="bivomedia-ai-select"
                        :disabled="!form.enabled"
                        :aria-label="$t('Provider')"
                        @change="onProviderChange"
                    >
                        <el-option
                            v-for="provider in providers"
                            :key="provider.id"
                            :label="provider.label"
                            :value="provider.id"
                        />
                    </el-select>
                </SettingRow>

                <SettingRow
                    :title="$t('Model')"
                    :description="hasModelChoice
                        ? $t('Bigger models describe complicated images more accurately and cost more per image.')
                        : $t('WordPress picks the model from whatever provider the site is connected to.')"
                >
                    <el-select
                        v-if="hasModelChoice"
                        v-model="form.model"
                        class="bivomedia-ai-select"
                        :disabled="!form.enabled"
                        :aria-label="$t('Model')"
                    >
                        <el-option
                            v-for="(label, value) in currentProvider.models"
                            :key="value"
                            :label="label"
                            :value="value"
                        />
                    </el-select>
                    <el-select
                        v-else
                        class="bivomedia-ai-select"
                        disabled
                        :placeholder="$t('WordPress default model')"
                        :aria-label="$t('Model')"
                    />
                </SettingRow>

                <SettingRow
                    :title="$t('Output language')"
                    :description="$t('The language AI writes alt text and suggested titles in. File names stay in plain letters.')"
                >
                    <el-select
                        v-model="form.language"
                        class="bivomedia-ai-select"
                        filterable
                        :disabled="!form.enabled"
                        :aria-label="$t('Output language')"
                    >
                        <!-- translators: %s: the site's language, such as "German (de_DE)" -->
                        <el-option :label="$t('Same as the site: %s', siteLanguage)" value="site" />
                        <el-option
                            v-for="(label, value) in languages"
                            :key="value"
                            :label="label"
                            :value="value"
                        />
                    </el-select>
                </SettingRow>

                <SettingRow
                    :title="$t('Use SEO focus keyphrase')"
                    :description="$t('When an image is attached to a post, AI is told that post\'s focus keyphrase from Yoast SEO, Rank Math, All in One SEO, SEOPress or SmartCrawl, and uses it only where it describes the picture.')"
                >
                    <el-switch v-model="form.useSeoKeyphrase" :disabled="!form.enabled" :aria-label="$t('Use SEO focus keyphrase')" />
                </SettingRow>

                <SettingRow
                    :title="$t('Use WooCommerce product names')"
                    :description="$t('For a product\'s main image, gallery images and variation images, AI is told the product\'s name so the alt text can name it.')"
                >
                    <el-switch v-model="form.useProductContext" :disabled="!form.enabled" :aria-label="$t('Use WooCommerce product names')" />
                </SettingRow>
            </div>

            <!-- Provider configuration -->
            <div v-if="currentProvider" class="bivomedia-settings-section" :class="{ 'is-muted': !form.enabled }">
                <div class="bivomedia-settings-section-heading">
                    <span class="bivomedia-settings-section-icon"><el-icon><Key /></el-icon></span>
                    <div class="bivomedia-settings-section-heading-text">
                        <!-- translators: %s: AI provider name -->
                        <h3 class="bivomedia-settings-section-title">{{ $t('%s configuration', currentProvider.label) }}</h3>
                        <small>{{ currentProvider.description }}</small>
                    </div>
                </div>

                <el-alert
                    v-if="!currentProvider.available"
                    type="warning"
                    :title="currentProvider.unavailable"
                    :closable="false"
                    show-icon
                    class="bivomedia-ai-alert"
                />

                <SettingRow v-if="currentProvider.requiresKey" :title="$t('API key')" wide>
                    <template #badge>
                        <el-tag v-if="currentProvider.hasKey && !clearKey" type="success" size="small" round>
                            {{ $t('Saved') }}
                        </el-tag>
                    </template>
                    <template #description>
                        {{ $t('Stored on this site and never sent back to the browser, so this field stays empty even once a key is saved.') }}
                        <a v-if="currentProvider.keyUrl" :href="currentProvider.keyUrl" target="_blank" rel="noopener">
                            {{ $t('Get a key') }}<span class="screen-reader-text"> {{ $t('(opens in a new tab)') }}</span>
                        </a>
                    </template>
                    <div class="bivomedia-ai-key-field">
                        <el-input
                            v-model="apiKey"
                            type="password"
                            show-password
                            :disabled="!form.enabled || clearKey"
                            :placeholder="currentProvider.hasKey ? $t('Saved — type to replace') : $t('Paste your API key')"
                            :aria-label="$t('API key')"
                            @input="clearKey = false"
                        />
                        <div v-if="clearKey" class="bivomedia-ai-key-note">
                            {{ $t('The saved key is removed when you save.') }}
                            <el-button link type="primary" @click="clearKey = false">{{ $t('Keep it') }}</el-button>
                        </div>
                        <el-button
                            v-else-if="currentProvider.hasKey"
                            link
                            type="danger"
                            :disabled="!form.enabled"
                            @click="removeKey"
                        >
                            {{ $t('Remove saved key') }}
                        </el-button>
                    </div>
                </SettingRow>

                <div v-else class="bivomedia-setting-row bivomedia-setting-row--wide">
                    <div class="bivomedia-setting-row-text">
                        <div class="bivomedia-setting-row-title">{{ $t('No key needed') }}</div>
                        <div class="bivomedia-setting-row-desc">
                            {{ $t('This provider uses the credentials WordPress itself holds, so BivoMedia never stores a key. Set the site up once and every plugin using the WordPress AI Client shares it.') }}
                            <a v-if="currentProvider.keyUrl" :href="currentProvider.keyUrl">{{ $t('Set up AI in Settings → Connectors') }}</a>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Usage limits -->
            <div class="bivomedia-settings-section" :class="{ 'is-muted': !form.enabled }">
                <div class="bivomedia-settings-section-heading">
                    <span class="bivomedia-settings-section-icon"><el-icon><Odometer /></el-icon></span>
                    <div class="bivomedia-settings-section-heading-text">
                        <h3 class="bivomedia-settings-section-title">{{ $t('Usage limits') }}</h3>
                        <small>{{ $t('Every Generate and Suggest is billed to this site\'s AI account.') }}</small>
                    </div>
                </div>

                <SettingRow
                    :title="$t('Who can use AI')"
                    :description="$t('People below this role don\'t see the Generate and Suggest buttons, and their requests are refused.')"
                >
                    <el-select
                        v-model="form.role"
                        class="bivomedia-ai-select"
                        :disabled="!form.enabled"
                        :aria-label="$t('Who can use AI')"
                    >
                        <el-option :label="$t('Administrators only')" value="administrator" />
                        <el-option :label="$t('Editors and above')" value="editor" />
                        <el-option :label="$t('Authors and above')" value="author" />
                    </el-select>
                </SettingRow>

                <SettingRow :title="$t('Daily limit')">
                    <template #description>
                        {{ $t('The most AI requests the whole site can make in 24 hours, on top of each person\'s own limit. 0 means no daily limit.') }}
                        <!-- translators: %s: number of AI requests made in the current 24-hour window -->
                        <span class="bivomedia-ai-usage">{{ $t('Used so far: %s', formatCount(usedToday)) }}</span>
                    </template>
                    <el-input-number
                        v-model="form.dailyLimit"
                        :min="0"
                        :max="100000"
                        :step="50"
                        :disabled="!form.enabled"
                        :aria-label="$t('Daily limit')"
                    />
                </SettingRow>
            </div>

            <!-- Actions -->
            <div class="bivomedia-settings-savebar">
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
                        <span v-else-if="isDirty" key="dirty" class="bivomedia-save-dirty">{{ $t('Unsaved changes') }}</span>
                        <span v-else key="idle"></span>
                    </transition>
                </div>
                <el-button type="primary" :loading="saving" :disabled="!isDirty || Boolean(loadError)" @click="save">
                    {{ $t('Save AI Settings') }}
                </el-button>
            </div>
        </el-card>
    </div>
</template>

<script>
import { Check, Key, MagicStick, Odometer, WarningFilled } from '@element-plus/icons-vue';
import ProUpgrade from './ProUpgrade.vue';
import SettingRow from '../components/SettingRow.vue';
import { adminRequest } from '../api.js';
import unsavedChanges from '../mixins/unsavedChanges.js';
import { formatCount } from '@shared/format.js';

export default {
    name: 'AiConfiguration',
    components: { Check, Key, MagicStick, Odometer, ProUpgrade, SettingRow, WarningFilled },

    mixins: [unsavedChanges],

    data() {
        return {
            providers: [],
            configured: false,
            // Credentials live in their own option rather than the settings
            // blob, so this page talks to its own routes instead of the store.
            form: { enabled: true, provider: '', model: '', role: 'editor', dailyLimit: 500, language: 'site', useSeoKeyphrase: false, useProductContext: true },
            // locale => name. The form says 'site' for the site's language, which
            // the server stores as '': el-select treats '' as no value at all.
            languages: {},
            siteLanguage: '',
            usedToday: 0,
            // Never populated from the server: a saved key is not returned.
            apiKey: '',
            clearKey: false,
            loading: false,
            loadError: '',
            saving: false,
        };
    },

    computed: {
        aiAvailable() {
            return Boolean(this.$config?.altTextAI?.available);
        },

        currentProvider() {
            return this.providers.find(provider => provider.id === this.form.provider) || null;
        },

        hasModelChoice() {
            return Object.keys(this.currentProvider?.models || {}).length > 0;
        },
    },

    created() {
        // Without Pro the page is the upgrade panel; there is nothing to load,
        // and the route would only answer "requires Pro".
        if (this.aiAvailable) this.fetchConfig();
    },

    beforeRouteLeave(to, from, next) {
        this.confirmDiscardIfDirty().then((ok) => next(ok ? undefined : false));
    },

    methods: {
        formatCount,

        // A typed or cleared key is unsaved work too, though it never sits
        // in the form.
        dirtyState() {
            return { form: this.form, apiKey: this.apiKey, clearKey: this.clearKey };
        },

        applyConfig(data) {
            this.providers = data.providers || [];
            this.configured = Boolean(data.configured);
            this.form = {
                enabled: Boolean(data.enabled),
                provider: data.provider || this.providers[0]?.id || '',
                model: data.model || '',
                role: data.role || 'editor',
                dailyLimit: Number(data.dailyLimit ?? 500),
                language: data.language || 'site',
                useSeoKeyphrase: Boolean(data.useSeoKeyphrase),
                useProductContext: data.useProductContext !== false,
            };
            this.languages = data.languages || {};
            this.siteLanguage = data.siteLanguage || '';
            this.usedToday = Number(data.usedToday || 0);
            this.apiKey = '';
            this.clearKey = false;
            this.snapshotSaved();
        },

        async fetchConfig() {
            this.loading = true;
            this.loadError = '';

            try {
                this.applyConfig(await adminRequest('pro_ai_config'));
            } catch (error) {
                /* translators: %s: error message */
                this.loadError = this.$t('Couldn\'t load the AI settings: %s', error.message);
            } finally {
                this.loading = false;
            }
        },

        onProviderChange() {
            this.form.model = this.currentProvider?.defaultModel || '';
            // Each provider keeps its own key, so a half-typed one belongs to
            // the provider it was typed under, not this one.
            this.apiKey = '';
            this.clearKey = false;
        },

        removeKey() {
            this.apiKey = '';
            this.clearKey = true;
        },

        async save() {
            // A failed load leaves the hard-coded defaults in the form.
            if (!this.isDirty || this.saving || this.loadError) return;
            this.saving = true;
            this.saveError = '';

            try {
                const payload = {
                    enabled: this.form.enabled ? '1' : '0',
                    provider: this.form.provider,
                    model: this.form.model,
                    role: this.form.role,
                    // The number input sends null when emptied.
                    daily_limit: String(this.form.dailyLimit ?? 0),
                    language: this.form.language === 'site' ? '' : this.form.language,
                    use_seo_keyphrase: this.form.useSeoKeyphrase ? '1' : '0',
                    use_product_context: this.form.useProductContext ? '1' : '0',
                };

                // Absent means "keep the stored key"; empty string clears it.
                if (this.clearKey) {
                    payload.api_key = '';
                } else if (this.apiKey !== '') {
                    payload.api_key = this.apiKey;
                }

                this.applyConfig(await adminRequest('pro_ai_save', payload));
                this.markSaved(4000);
            } catch (error) {
                this.saveError = error.message;
            } finally {
                this.saving = false;
            }
        },
    },
};
</script>

<style lang="scss" scoped src="../scss/pages/ai-configuration.scss"></style>
