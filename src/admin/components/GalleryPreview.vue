<template>
    <div class="bivomedia-gallery-preview">
        <div class="bivomedia-gallery-preview-header">
            <div class="bivomedia-gallery-preview-heading">
                <span class="bivomedia-panel-icon"><el-icon><Picture /></el-icon></span>
                <h3>{{ $t('Gallery Preview') }}</h3>
                <span v-if="activeFolderId && !loading && !loadError" class="bivomedia-gallery-preview-tally">
                    <!-- translators: %s: number of images -->
                    {{ $_n('%s image', '%s images', items.length) }}
                </span>
            </div>

            <div v-if="activeFolderId" class="bivomedia-gallery-shortcode">
                <code class="bivomedia-gallery-shortcode__code" :title="shortcode">{{ shortcode }}</code>
                <el-tooltip
                    :content="$t('Paste it into any post, page, or widget. The gallery stays in sync with the folder.')"
                    placement="bottom-end"
                >
                    <el-button size="small" @click="copyShortcode">
                        <el-icon class="bivomedia-gallery-shortcode__icon"><CopyDocument /></el-icon>
                        {{ $t('Copy shortcode') }}
                    </el-button>
                </el-tooltip>
            </div>
        </div>

        <!-- Controls -->
        <div class="bivomedia-gallery-toolbar">
            <div class="bivomedia-field bivomedia-field--folder">
                <label class="bivomedia-field__label" for="bivomedia-gallery-folder">{{ $t('Folder') }}</label>
                <el-select
                    id="bivomedia-gallery-folder"
                    v-model="selectedFolderId"
                    :placeholder="$t('Choose a folder to preview')"
                    size="default"
                    filterable
                    clearable
                    :filter-method="filterFolders"
                    popper-class="bivomedia-folder-popper"
                    class="bivomedia-field__control"
                    @change="loadPreview"
                    @visible-change="onDropdownToggle"
                >
                    <el-option
                        v-for="folder in visibleFolders"
                        :key="folder.id"
                        :label="folder.name"
                        :value="folder.id"
                        :disabled="!folder.item_count"
                    >
                        <span class="bivomedia-folder-option" :style="{ paddingInlineStart: folder.depth * 16 + 'px' }">
                            <span class="bivomedia-folder-option__dot" :style="{ background: folder.color || '#94a3b8' }"></span>
                            <span class="bivomedia-folder-option__name">{{ folder.name }}</span>
                            <span class="bivomedia-folder-option__count">{{ folder.item_count || 0 }}</span>
                        </span>
                    </el-option>
                    <template #empty>
                        <p class="bivomedia-folder-option__empty">
                            {{ folderQuery ? $t('No folder matches that name.') : $t('No media folders yet.') }}
                        </p>
                    </template>
                </el-select>
            </div>

            <div class="bivomedia-field">
                <label class="bivomedia-field__label" for="bivomedia-gallery-layout">{{ $t('Layout') }}</label>
                <el-select id="bivomedia-gallery-layout" v-model="layout" size="default" class="bivomedia-field__control" @change="loadPreview">
                    <el-option :label="$t('Grid')" value="grid" />
                    <el-option :label="$t('Masonry')" value="masonry" />
                </el-select>
            </div>

            <div class="bivomedia-field">
                <label class="bivomedia-field__label" for="bivomedia-gallery-columns">{{ $t('Columns') }}</label>
                <el-select id="bivomedia-gallery-columns" v-model="columns" size="default" class="bivomedia-field__control">
                    <el-option v-for="n in [2, 3, 4, 5, 6]" :key="n" :label="n" :value="n" />
                </el-select>
            </div>

            <div class="bivomedia-field">
                <label class="bivomedia-field__label" for="bivomedia-gallery-size">{{ $t('Image size') }}</label>
                <el-select id="bivomedia-gallery-size" v-model="size" size="default" class="bivomedia-field__control" @change="loadPreview">
                    <el-option :label="$t('Thumbnail')" value="thumbnail" />
                    <el-option :label="$t('Medium')" value="medium" />
                    <el-option :label="$t('Large')" value="large" />
                    <el-option :label="$t('Full')" value="full" />
                </el-select>
            </div>

            <div class="bivomedia-field">
                <label class="bivomedia-field__label" for="bivomedia-gallery-link">{{ $t('Click opens') }}</label>
                <el-select id="bivomedia-gallery-link" v-model="link" size="default" class="bivomedia-field__control">
                    <el-option :label="$t('Lightbox')" value="lightbox" />
                    <el-option :label="$t('File')" value="file" />
                    <el-option :label="$t('Nothing')" value="none" />
                </el-select>
            </div>

            <div class="bivomedia-field bivomedia-field--switch">
                <label class="bivomedia-field__label" for="bivomedia-gallery-filters">{{ $t('Tag tabs') }}</label>
                <el-switch id="bivomedia-gallery-filters" v-model="showFilters" @change="loadPreview" />
            </div>
        </div>

        <!-- Preview -->
        <div class="bivomedia-gallery-preview-area" :class="{ 'is-empty': !activeFolderId || (!loading && !items.length) }">
            <div v-if="loading" class="bivomedia-gallery-preview-grid" :style="gridStyle">
                <span v-for="n in columns * 2" :key="n" class="bivomedia-gallery-preview-skeleton" />
            </div>

            <template v-else-if="items.length">
                <div v-if="showFilters && filters.length" class="bivomedia-preview-filters">
                    <button
                        type="button"
                        class="bivomedia-preview-filters__btn"
                        :class="{ 'is-active': activeFilter === 'all' }"
                        :aria-pressed="activeFilter === 'all'"
                        @click="activeFilter = 'all'"
                    >
                        {{ $t('All') }} <span class="bivomedia-preview-filters__count">{{ items.length }}</span>
                    </button>
                    <button
                        v-for="filter in filters"
                        :key="filter.id"
                        type="button"
                        class="bivomedia-preview-filters__btn"
                        :class="{ 'is-active': activeFilter === filter.id }"
                        :aria-pressed="activeFilter === filter.id"
                        @click="activeFilter = filter.id"
                    >
                        {{ filter.name }} <span class="bivomedia-preview-filters__count">{{ filter.count }}</span>
                    </button>
                </div>

                <div class="bivomedia-gallery-preview-grid" :class="'bivomedia-layout-' + layout" :style="gridStyle">
                    <figure
                        v-for="item in visibleItems"
                        :key="item.id"
                        class="bivomedia-gallery-preview-item"
                        :class="{ 'is-masonry': layout === 'masonry' }"
                    >
                        <img
                            :src="item.src"
                            :alt="item.alt || item.title"
                            loading="lazy"
                            :class="{ 'bivomedia-grid-img': layout === 'grid' }"
                        />
                        <figcaption v-if="item.caption" class="bivomedia-gallery-preview-caption">
                            {{ item.caption }}
                        </figcaption>
                    </figure>
                </div>

                <p v-if="!visibleItems.length" class="bivomedia-gallery-preview-note">
                    {{ $t('No images with this tag.') }}
                </p>
                <p v-else-if="showFilters && !filters.length" class="bivomedia-gallery-preview-note">
                    <template v-if="tagsEnabled">{{ $t('No tag tabs yet — tag these images in the Media Library and they appear here.') }}</template>
                    <template v-else>{{ $t('Tag tabs need tagging switched on in Settings.') }}</template>
                </p>
            </template>

            <div v-else-if="activeFolderId && loadError" class="bivomedia-gallery-preview-state" role="alert">
                <el-icon class="bivomedia-gallery-preview-state__icon"><WarningFilled /></el-icon>
                <p class="bivomedia-gallery-preview-state__title">{{ $t('Could not load the preview.') }}</p>
                <p class="bivomedia-gallery-preview-state__hint">{{ loadError }}</p>
                <el-button size="small" @click="loadPreview">{{ $t('Retry') }}</el-button>
            </div>

            <div v-else-if="activeFolderId" class="bivomedia-gallery-preview-state">
                <el-icon class="bivomedia-gallery-preview-state__icon"><PictureFilled /></el-icon>
                <p class="bivomedia-gallery-preview-state__title">{{ $t('This folder has no images') }}</p>
                <p class="bivomedia-gallery-preview-state__hint">
                    {{ $t('Add images to it from the Media Library and they appear here — and in the gallery — automatically.') }}
                </p>
            </div>

            <div v-else class="bivomedia-gallery-preview-state">
                <el-icon class="bivomedia-gallery-preview-state__icon"><FolderOpened /></el-icon>
                <p class="bivomedia-gallery-preview-state__title">{{ $t('Choose a folder to build a gallery') }}</p>
                <p class="bivomedia-gallery-preview-state__hint">
                    {{ $t('Tags on the images become filter tabs, so one gallery can carry several sets.') }}
                </p>
            </div>
        </div>

    </div>
</template>

<script>
import { Picture, PictureFilled, FolderOpened, CopyDocument, WarningFilled } from '@element-plus/icons-vue';
import { ajaxRequest } from '../api.js';

export default {
    name: 'GalleryPreview',
    components: { Picture, PictureFilled, FolderOpened, CopyDocument, WarningFilled },
    data() {
        return {
            selectedFolderId: null,
            layout: 'grid',
            columns: 3,
            size: 'medium',
            link: 'lightbox',
            gap: 10,
            showFilters: true,
            tagsEnabled: true,
            items: [],
            filters: [],
            activeFilter: 'all',
            folderQuery: '',
            loading: false,
            // Bumped on every loadPreview() call; a response is only applied
            // while it is still current, so a slow request superseded by a
            // newer one (switching folder/layout/size while the old one is
            // still loading) can never overwrite what the newer one found.
            previewSeq: 0,
            // Why the last preview failed, so it isn't shown as an empty folder.
            loadError: '',
        };
    },
    computed: {
        flatFolders() {
            return this.$store.getters.flatFolders;
        },
        visibleFolders() {
            if (!this.folderQuery) {
                return this.flatFolders;
            }
            const needle = this.folderQuery.toLowerCase();
            return this.flatFolders.filter((folder) => folder.name.toLowerCase().includes(needle));
        },
        activeFolderId() {
            return this.selectedFolderId;
        },
        visibleItems() {
            if (this.activeFilter === 'all') {
                return this.items;
            }
            return this.items.filter((item) => (item.tags || []).some((tag) => Number(tag.id) === Number(this.activeFilter)));
        },
        gridStyle() {
            if (this.layout === 'grid') {
                return {
                    display: 'grid',
                    gridTemplateColumns: `repeat(${this.columns}, minmax(0, 1fr))`,
                    gap: this.gap + 'px',
                };
            }
            return {
                columns: this.columns,
                columnGap: this.gap + 'px',
            };
        },
        // layout is the one shortcode attribute with a site setting behind
        // its default (GalleryService::defaults()); the others below are
        // fixed code defaults that never vary per site, so they stay
        // compared against their literal.
        siteDefaultLayout() {
            return this.$store.state.settings.gallery_layout || 'grid';
        },
        shortcode() {
            let sc = `[bivomedia_gallery folder="${this.activeFolderId}"`;
            // Comparing against the site's actual default, not the literal
            // "grid": the preview's own layout picker starts at "grid" before
            // settings load and the user may pick it back deliberately, so
            // this is the only way to tell "matches the site default, can
            // stay implicit" apart from "chosen on purpose, must be explicit"
            // when the site's real default is something else (e.g. masonry).
            if (this.layout !== this.siteDefaultLayout) sc += ` layout="${this.layout}"`;
            if (this.columns !== 3) sc += ` columns="${this.columns}"`;
            if (this.size !== 'medium') sc += ` size="${this.size}"`;
            if (this.link !== 'lightbox') sc += ` link="${this.link}"`;
            if (!this.showFilters) sc += ' filters="no"';
            sc += ']';
            return sc;
        },
    },
    async mounted() {
        // Neither fetch may leave the page without its controls: the folder
        // list and layout just fall back to what the store already holds.
        this.$store.dispatch('fetchFolders').catch(() => {});
        try {
            await this.$store.dispatch('fetchSettings');
        } catch {
            // Settings are a default; the preview still works without them.
        }
        this.layout = this.$store.state.settings.gallery_layout || 'grid';
        if (this.activeFolderId) {
            this.loadPreview();
        }
    },
    methods: {
        // el-select's own filter would match against the plain label and lose the
        // tree order, so the list is filtered here and rendered in place.
        filterFolders(query) {
            this.folderQuery = query || '';
        },

        onDropdownToggle(open) {
            if (!open) {
                this.folderQuery = '';
            }
        },

        async loadPreview() {
            const seq = ++this.previewSeq;
            this.loadError = '';

            if (!this.activeFolderId) {
                this.items = [];
                this.filters = [];
                return;
            }

            this.loading = true;
            try {
                // Straight to the transport: nothing in the store needs the preview.
                const res = await ajaxRequest('gallery_preview', {
                    folder_id: this.activeFolderId,
                    size: this.size,
                    orderby: 'date',
                    order: 'DESC',
                    filters: this.showFilters ? 'yes' : 'no',
                });

                // A newer loadPreview() has started since this one was sent;
                // its own result is what the grid and the shortcode's folder
                // must reflect, not this one.
                if (seq !== this.previewSeq) return;

                if (res.success) {
                    this.items = res.data.items;
                    this.filters = res.data.filters || [];
                    this.tagsEnabled = res.data.tagsEnabled !== false;
                } else {
                    this.items = [];
                    this.filters = [];
                    this.loadError = res.data?.message || this.$t('Could not load the preview.');
                }
            } catch (error) {
                if (seq !== this.previewSeq) return;
                this.items = [];
                this.filters = [];
                this.loadError = error.message || this.$t('Could not load the preview.');
            } finally {
                if (seq === this.previewSeq) {
                    this.activeFilter = 'all';
                    this.loading = false;
                }
            }
        },

        // navigator.clipboard needs a secure context, which a site served over
        // plain http is not — and an unhandled rejection there means the user
        // clicks Copy and gets no feedback at all.
        async copyShortcode() {
            try {
                if (navigator.clipboard?.writeText) {
                    await navigator.clipboard.writeText(this.shortcode);
                } else {
                    this.copyViaTextarea();
                }
                this.$message.success(this.$t('Shortcode copied'));
            } catch (e) {
                try {
                    this.copyViaTextarea();
                    this.$message.success(this.$t('Shortcode copied'));
                } catch (fallbackError) {
                    this.$message.error(this.$t('Could not copy — select the shortcode and copy it manually.'));
                }
            }
        },

        copyViaTextarea() {
            const field = document.createElement('textarea');

            field.value = this.shortcode;
            field.setAttribute('readonly', '');
            field.style.position = 'fixed';
            field.style.opacity = '0';
            document.body.appendChild(field);
            field.select();

            const copied = document.execCommand('copy');

            document.body.removeChild(field);

            if (!copied) {
                throw new Error('execCommand copy rejected');
            }
        },
    },
};
</script>

<style lang="scss" src="../scss/components/gallery-preview.scss"></style>
