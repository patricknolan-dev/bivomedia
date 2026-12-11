<template>
    <teleport to="body">
        <div class="bivomedia-modal-overlay" @click.self="requestClose">
            <div class="bivomedia-modal bivomedia-alt-text-modal" ref="dialog" role="dialog" aria-modal="true" :aria-labelledby="dialogTitleId" tabindex="-1">
                <div class="bivomedia-modal-header">
                    <div class="bivomedia-modal-title-wrap">
                        <span class="bivomedia-modal-title-icon">
                            <ModernIcon name="edit" />
                        </span>
                        <h3 :id="dialogTitleId">{{ $t('Bulk alt text editor') }}</h3>
                    </div>
                    <button class="bivomedia-modal-close" type="button" :aria-label="$t('Close')" @click="requestClose">
                        <ModernIcon name="close" />
                    </button>
                </div>

                <div v-if="aiEnabled || aiNeedsSetup || showAiUpsell" class="bivomedia-alt-text-ai-bar">
                    <template v-if="aiEnabled">
                        <button
                            v-if="!bulkRunning"
                            type="button"
                            class="bivomedia-modal-btn secondary"
                            :disabled="loading || !emptyItems.length || !!aiHalt"
                            @click="generateAll"
                        >
                            <ModernIcon name="sparkles" />
                            <!-- translators: %s: number of images without alt text -->
                            <span>{{ $t('Generate %s on this page', emptyItems.length || '') }}</span>
                        </button>

                        <template v-else>
                            <span class="bivomedia-alt-text-ai-progress">
                                <ModernIcon name="loader" class="bivomedia-spin" />
                                <!-- translators: 1: current image, 2: total images -->
                                {{ $t('Generating %1$s of %2$s…', bulkDone + 1, bulkTotal) }}
                            </span>
                            <button type="button" class="bivomedia-modal-btn secondary" @click="cancelBulk">
                                {{ bulkCancelling ? $t('Stopping…') : $t('Cancel') }}
                            </button>
                        </template>

                        <span v-if="aiHalt" class="bivomedia-alt-text-ai-hint is-halted" role="status">{{ aiHalt }}</span>
                        <span v-else class="bivomedia-alt-text-ai-hint">
                            {{ $t('Suggestions land in the field — read them, then save.') }}
                        </span>
                    </template>

                    <template v-else-if="aiNeedsSetup">
                        <ModernIcon name="sparkles" />
                        <span class="bivomedia-alt-text-ai-hint">
                            {{ $t('Pick a provider under BivoMedia → AI to generate alt text here.') }}
                        </span>
                    </template>

                    <!-- Free: the same button, locked. -->
                    <template v-else>
                        <button type="button" class="bivomedia-modal-btn secondary" @click="$emit('upgrade')">
                            <ModernIcon name="sparkles" />
                            <span>{{ $t('Generate with AI') }}</span>
                            <span class="bivomedia-ml-pro-badge">Pro</span>
                        </button>
                        <span class="bivomedia-alt-text-ai-hint">
                            {{ $t('Alt text from the picture itself, reviewed before it saves.') }}
                        </span>
                    </template>
                </div>

                <div class="bivomedia-modal-body bivomedia-alt-text-body">
                    <!-- A refresh keeps the rows on screen so focus isn't lost. -->
                    <div v-if="loading && !items.length" class="bivomedia-alt-text-loading" role="status">
                        <ModernIcon name="loader" class="bivomedia-spin" />
                        <span>{{ $t('Loading images…') }}</span>
                    </div>

                    <div v-else-if="loadError" class="bivomedia-modal-error" role="alert">{{ loadError }}</div>

                    <div v-else-if="!items.length" class="bivomedia-alt-text-empty">
                        <ModernIcon name="check" />
                        <p>{{ $t('All images have alt text. Nice work!') }}</p>
                    </div>

                    <div v-else class="bivomedia-alt-text-list">
                        <div v-for="item in items" :key="item.id" class="bivomedia-alt-text-row">
                            <!-- Decorative: the file name beside it labels the field. -->
                            <img
                                v-if="item.thumbnail"
                                :src="item.thumbnail"
                                alt=""
                                loading="lazy"
                                class="bivomedia-alt-text-thumb"
                            />
                            <div v-else class="bivomedia-alt-text-thumb bivomedia-alt-text-thumb--empty">
                                <ModernIcon name="images" />
                            </div>

                            <div class="bivomedia-alt-text-row-main">
                                <div class="bivomedia-alt-text-filename" :title="item.title">{{ item.title }}</div>

                                <div class="bivomedia-alt-text-input-row">
                                    <!-- translators: %s: image file name -->
                                    <input
                                        v-model="item.alt"
                                        type="text"
                                        :placeholder="$t('Enter alt text…')"
                                        maxlength="1000"
                                        :aria-label="$t('Alt text for %s', item.title)"
                                        :aria-invalid="errors[item.id] ? 'true' : null"
                                        :aria-describedby="errors[item.id] ? 'bivomedia-alt-error-' + item.id : null"
                                        @keyup.enter="saveRow(item)"
                                        @keydown.esc.stop="$event.target.blur()"
                                    />

                                    <!-- translators: %s: image file name -->
                                    <button
                                        v-if="aiEnabled"
                                        type="button"
                                        class="bivomedia-modal-btn secondary bivomedia-alt-text-row-generate"
                                        :disabled="generatingIds.has(item.id) || bulkRunning || !!aiHalt"
                                        :title="item.alt ? $t('Replace with an AI suggestion') : $t('Suggest alt text with AI')"
                                        :aria-label="$t('Generate alt text for %s', item.title)"
                                        @click="generateRow(item)"
                                    >
                                        <ModernIcon v-if="generatingIds.has(item.id)" name="loader" class="bivomedia-spin" />
                                        <ModernIcon v-else name="sparkles" />
                                        <span>{{ generatingIds.has(item.id) ? $t('Generating') : $t('Generate') }}</span>
                                    </button>

                                    <!-- translators: %s: image file name -->
                                    <button
                                        type="button"
                                        class="bivomedia-modal-btn primary bivomedia-alt-text-row-save"
                                        :disabled="savingIds.has(item.id) || !hasText(item)"
                                        :aria-label="$t('Save alt text for %s', item.title)"
                                        @click="saveRow(item)"
                                    >
                                        <ModernIcon v-if="savingIds.has(item.id)" name="loader" class="bivomedia-spin" />
                                        <span>{{ $t('Save') }}</span>
                                    </button>
                                </div>

                                <p v-if="errors[item.id]" :id="'bivomedia-alt-error-' + item.id" class="bivomedia-alt-text-row-error" role="alert">
                                    {{ errors[item.id] }}
                                </p>
                            </div>
                        </div>
                    </div>
                </div>

                <div v-if="saveAllError" class="bivomedia-modal-error" role="alert">{{ saveAllError }}</div>

                <div class="bivomedia-modal-footer bivomedia-alt-text-footer">
                    <div class="bivomedia-alt-text-pager">
                        <button
                            type="button"
                            class="bivomedia-modal-btn secondary"
                            :disabled="page <= 1 || loading"
                            @click="goPage(page - 1)"
                        >
                            <ModernIcon name="chevronLeft" class="bivomedia-icon-mirror-rtl" />
                            {{ $t('Prev') }}
                        </button>

                        <span class="bivomedia-alt-text-page-info">
                            <!-- translators: 1: current page, 2: number of pages, 3: number of images -->
                            {{ $_n('Page %1$s of %2$s (%3$s image)', 'Page %1$s of %2$s (%3$s images)', total, $formatCount(page), $formatCount(totalPages), $formatCount(total)) }}
                        </span>

                        <button
                            type="button"
                            class="bivomedia-modal-btn secondary"
                            :disabled="page >= totalPages || loading"
                            @click="goPage(page + 1)"
                        >
                            {{ $t('Next') }}
                            <ModernIcon name="chevronRight" class="bivomedia-icon-mirror-rtl" />
                        </button>
                    </div>

                    <button
                        type="button"
                        class="bivomedia-modal-btn primary bivomedia-alt-text-save-all"
                        :disabled="!modifiedItems.length || savingAll"
                        @click="saveAllModified"
                    >
                        <ModernIcon v-if="savingAll" name="loader" class="bivomedia-spin" />
                        <span>{{ $t('Save all modified') }}{{ modifiedItems.length ? ` (${modifiedItems.length})` : '' }}</span>
                    </button>
                </div>
            </div>
        </div>
    </teleport>
</template>

<script>
import ModernIcon from './ModernIcon.vue';
import { proRequest, restRequest } from '../utils';
import closeOnEscape from '@shared/closeOnEscape.js';
import { SHOW_PRO_UPSELLS } from '@shared/proUpsell.js';

// Failures that will repeat for every remaining image in a bulk run.
const FATAL_AI_CODES = ['auth', 'rate_limited', 'unsupported', 'unavailable', 'forbidden', 'stale_session', 'pro_required'];

export default {
    name: 'AltTextEditorModal',

    components: { ModernIcon },

    mixins: [closeOnEscape],

    emits: ['close', 'updated', 'upgrade'],

    data() {
        return {
            items: [],
            page: 1,
            perPage: 20,
            total: 0,
            totalPages: 1,
            loading: false,
            loadError: '',
            saveAllError: '',
            savingAll: false,
            savingIds: new Set(),
            generatingIds: new Set(),
            errors: {},
            bulkRunning: false,
            bulkCancelling: false,
            bulkDone: 0,
            bulkTotal: 0,
            // Why AI stopped; Generate stays off until the editor is reopened.
            aiHalt: '',
        };
    },

    computed: {
        // Blank or whitespace-only fields have nothing to save.
        modifiedItems() {
            return this.items.filter(item => item.alt !== item._originalAlt && this.hasText(item));
        },

        emptyItems() {
            return this.items.filter(item => !this.hasText(item));
        },

        isPro() {
            return Boolean(window.BivoMediaML?.isPro);
        },

        showAiUpsell() {
            return SHOW_PRO_UPSELLS && !this.isPro;
        },

        // An older Pro sends no `allowed`, which counts as allowed.
        aiEnabled() {
            const ai = window.BivoMediaML?.altTextAI;
            return !!(ai && ai.available && ai.allowed !== false && ai.configured);
        },

        aiNeedsSetup() {
            const ai = window.BivoMediaML?.altTextAI;
            return !!(ai && ai.available && ai.allowed !== false && !ai.configured);
        },
    },

    mounted() {
        this.fetchPage(1);
    },

    methods: {
        async fetchPage(page) {
            this.loading = true;

            try {
                this.loadError = '';
                const data = await restRequest(`alt-text/missing?page=${page}&per_page=${this.perPage}`);

                if (!data.success) {
                    this.loadError = data.message || this.$t('Could not load the images.');
                    this.loading = false;
                    return;
                }

                // A save emptied the last page; step back.
                if (data.items.length === 0 && page > 1) {
                    this.loading = false;
                    return this.fetchPage(page - 1);
                }

                // Keep unsaved text and AI suggestions in rows still on the page.
                const edits = new Map(this.modifiedItems.map(item => [item.id, item.alt]));
                this.items = data.items.map(item => ({
                    ...item,
                    _originalAlt: item.alt,
                    alt: edits.has(item.id) ? edits.get(item.id) : item.alt,
                }));
                this.errors = {};
                this.page = data.page;
                this.total = data.total;
                this.totalPages = data.totalPages;
            } catch (error) {
                // The current items stay; the user can retry via pagination.
                this.loadError = error.message || this.$t('Could not load the images.');
            } finally {
                this.loading = false;
            }
        },

        goPage(page) {
            if (page < 1 || page > this.totalPages || page === this.page || this.loading) return;
            if (!this.confirmDiscard()) return;
            this.fetchPage(page);
        },

        // Leaving this page (another page, or closing) drops unsaved text.
        confirmDiscard() {
            const count = this.modifiedItems.length;
            if (!count) return true;

            /* translators: %s: number of unsaved alt texts */
            return window.confirm(this.$_n('One alt text on this page isn\'t saved. Leave it?', '%s alt texts on this page aren\'t saved. Leave them?', count, this.$formatCount(count)));
        },

        requestClose() {
            if (this.confirmDiscard()) this.$emit('close');
        },

        // Overrides the mixin's: Escape asks first, like the close button.
        onEscapeKeydown(event) {
            if (event.key === 'Escape') this.requestClose();
        },

        saveItems(items) {
            return restRequest('alt-text', {
                method: 'POST',
                body: JSON.stringify({
                    items: items.map(item => ({ id: item.id, alt: item.alt })),
                }),
            });
        },

        hasText(item) {
            return Boolean(item.alt && item.alt.trim());
        },

        async saveRow(item) {
            if (this.savingIds.has(item.id) || !this.hasText(item)) return;
            this.savingIds.add(item.id);
            delete this.errors[item.id];

            try {
                const data = await this.saveItems([item]);

                if (!data.success) {
                    this.errors[item.id] = data.message || this.$t('Could not save the alt text.');
                    return;
                }

                // `updated: 0` means no edit right on this attachment. Don't
                // refetch, or the typed text would be overwritten.
                if (!data.updated) {
                    this.errors[item.id] = this.$t('Could not save — you may not have permission to edit this image.');
                    return;
                }

                this.$emit('updated', data.missingCount);
                await this.fetchPage(this.page);
            } catch (error) {
                this.errors[item.id] = error.message || this.$t('Could not save the alt text.');
            } finally {
                this.savingIds.delete(item.id);
            }
        },

        async saveAllModified() {
            const modified = this.modifiedItems;
            if (!modified.length || this.savingAll) return;

            this.savingAll = true;
            this.saveAllError = '';

            try {
                const data = await this.saveItems(modified);

                if (!data.success) {
                    this.saveAllError = data.message || this.$t('Could not save the alt text.');
                    return;
                }

                // A partial count means some items lacked an edit right.
                if (data.updated < modified.length) {
                    const skipped = modified.length - data.updated;
                    this.saveAllError = data.updated
                        /* translators: 1: saved, 2: attempted, 3: not saved */
                        ? this.$t('Saved %1$s of %2$s; %3$s could not be saved — you may not have permission to edit them.', data.updated, modified.length, skipped)
                        : this.$t('Could not save any of these — you may not have permission to edit them.');
                }

                if (data.updated > 0) {
                    this.$emit('updated', data.missingCount);
                    await this.fetchPage(this.page);
                }
            } catch (error) {
                this.saveAllError = error.message || this.$t('Could not save the alt text.');
            } finally {
                this.savingAll = false;
            }
        },


        // Fills the field only; Save persists it. Resolves to the error, or null.
        async generateRow(item) {
            if (this.generatingIds.has(item.id)) return;

            this.generatingIds.add(item.id);
            delete this.errors[item.id];

            try {
                const data = await proRequest('pro_alt_text_generate', { attachment_id: item.id });
                item.alt = data.alt;
                return null;
            } catch (e) {
                this.errors[item.id] = e.message;
                if (this.isFatal(e)) this.aiHalt = e.message;
                return e;
            } finally {
                this.generatingIds.delete(item.id);
            }
        },

        // Sequential to stay under provider rate limits and stay cancellable.
        async generateAll() {
            const targets = this.emptyItems;

            if (this.bulkRunning || !targets.length) return;

            this.bulkRunning = true;
            this.bulkCancelling = false;
            this.bulkDone = 0;
            this.bulkTotal = targets.length;

            try {
                for (const item of targets) {
                    if (this.bulkCancelling) break;

                    const error = await this.generateRow(item);
                    this.bulkDone += 1;

                    if (error && this.isFatal(error)) {
                        break;
                    }
                }
            } finally {
                this.bulkRunning = false;
                this.bulkCancelling = false;
            }
        },

        cancelBulk() {
            this.bulkCancelling = true;
        },

        isFatal(error) {
            if (error.code) {
                return FATAL_AI_CODES.includes(error.code);
            }

            // An older Pro sends no codes, only English messages.
            return /API key|not allowed|does not exist|Permission|Too many AI requests/i.test(error.message);
        },
    },
};
</script>

<style lang="scss" src="../scss/components/alt-text-editor-modal.scss"></style>
