<template>
    <Teleport to="body">
        <div
            v-if="visible"
            class="bivomedia-quick-switch-overlay"
            @click.self="close"
        >
            <div
                ref="panel"
                class="bivomedia-quick-switch"
                role="dialog"
                aria-modal="true"
                :aria-label="$t('Quick folder switch')"
            >
                <div class="bivomedia-quick-switch-header">
                    <div class="bivomedia-quick-switch-header-copy">
                        <h3>{{ title }}</h3>
                        <p>{{ subtitle }}</p>
                    </div>
                    <div class="bivomedia-quick-switch-header-meta">
                        <!-- translators: %s: number of results -->
                        <span class="bivomedia-quick-switch-meta-pill" role="status">{{ $_n('%s result', '%s results', visibleItems.length, $formatCount(visibleItems.length)) }}</span>
                        <span v-if="activeColor" class="bivomedia-quick-switch-meta-pill bivomedia-quick-switch-meta-pill-soft">{{ $t('Filtered') }}</span>
                    </div>
                    <button
                        type="button"
                        class="bivomedia-quick-switch-close"
                        :aria-label="$t('Close quick folder switch')"
                        @click="close"
                    >
                        <ModernIcon name="close" />
                    </button>
                </div>

                <div class="bivomedia-quick-switch-search">
                    <div class="bivomedia-quick-switch-search-shell">
                        <span class="bivomedia-quick-switch-search-icon" aria-hidden="true"><ModernIcon name="search" /></span>
                        <!-- A combobox: focus stays here while the arrows move the
                             highlighted folder, which screen readers follow through
                             aria-activedescendant. The keys are handled in
                             handleModalKeydown. -->
                        <input
                            ref="searchInput"
                            v-model="query"
                            type="text"
                            role="combobox"
                            :aria-label="$t('Search folders')"
                            aria-autocomplete="list"
                            aria-expanded="true"
                            :aria-controls="listIds"
                            :aria-activedescendant="activeOptionId"
                            :placeholder="placeholder"
                        />
                        <span class="bivomedia-quick-switch-search-hint">{{ $t('Search by name or path') }}</span>
                    </div>
                </div>

                <div v-if="colorFilters.length" class="bivomedia-quick-switch-filters">
                    <span class="bivomedia-quick-switch-filter-label">{{ $t('Colors') }}</span>
                    <button
                        type="button"
                        class="bivomedia-quick-switch-filter"
                        :class="{ active: activeColor === '' }"
                        :aria-pressed="activeColor === ''"
                        @click="setColorFilter('')"
                    >
                        {{ $t('All') }}
                    </button>
                    <!-- translators: %s: colour name -->
                    <button
                        v-for="color in colorFilters"
                        :key="color"
                        type="button"
                        class="bivomedia-quick-switch-filter bivomedia-quick-switch-filter-color"
                        :class="{ active: activeColor === color }"
                        :aria-pressed="activeColor === color"
                        :aria-label="$t('%s folders', colorName(color))"
                        :title="colorName(color)"
                        @click="setColorFilter(color)"
                    >
                        <span class="bivomedia-quick-switch-color-dot" :style="{ background: color }"></span>
                    </button>
                </div>

                <div class="bivomedia-quick-switch-body">
                    <div v-if="recentItems.length && !query && activeColor === ''" class="bivomedia-quick-switch-section">
                        <div class="bivomedia-quick-switch-section-title">{{ $t('Recent folders') }}</div>
                        <div id="bivomedia-qs-recent" class="bivomedia-quick-switch-list" role="listbox" :aria-label="$t('Recent folders')">
                            <button
                                v-for="item in recentItems"
                                :id="'bivomedia-qs-recent-' + item.id"
                                :key="'recent-' + item.id"
                                type="button"
                                role="option"
                                tabindex="-1"
                                :aria-selected="activeOptionId === 'bivomedia-qs-recent-' + item.id"
                                class="bivomedia-quick-switch-item"
                                :class="{ active: activeItemId === item.id }"
                                @mouseenter="activeItemId = item.id"
                                @click="selectItem(item)"
                            >
                                <span class="bivomedia-quick-switch-color-dot" :style="{ background: item.color }"></span>
                                <span class="bivomedia-quick-switch-item-main">
                                    <span class="bivomedia-quick-switch-item-name">{{ item.name }}</span>
                                    <span class="bivomedia-quick-switch-item-path">{{ item.pathLabel }}</span>
                                </span>
                                <span class="bivomedia-quick-switch-pill">{{ $t('Recent') }}</span>
                                <span class="bivomedia-quick-switch-item-arrow" aria-hidden="true"><ModernIcon name="chevronRight" class="bivomedia-icon-mirror-rtl" /></span>
                            </button>
                        </div>
                    </div>

                    <div class="bivomedia-quick-switch-section">
                        <div class="bivomedia-quick-switch-section-title">{{ $t('Folders') }}</div>
                        <div v-if="filteredItems.length" id="bivomedia-qs-folders" class="bivomedia-quick-switch-list" role="listbox" :aria-label="$t('Folders')">
                            <button
                                v-for="item in filteredItems"
                                :id="'bivomedia-qs-folder-' + item.id"
                                :key="item.id"
                                type="button"
                                role="option"
                                tabindex="-1"
                                :aria-selected="activeOptionId === 'bivomedia-qs-folder-' + item.id"
                                class="bivomedia-quick-switch-item"
                                :class="{ active: activeItemId === item.id, current: item.id === activeFolderId }"
                                @mouseenter="activeItemId = item.id"
                                @click="selectItem(item)"
                            >
                                <span class="bivomedia-quick-switch-color-dot" :style="{ background: item.color }"></span>
                                <span class="bivomedia-quick-switch-item-main">
                                    <span class="bivomedia-quick-switch-item-name">{{ item.name }}</span>
                                    <span class="bivomedia-quick-switch-item-path">{{ item.pathLabel }}</span>
                                </span>
                                <span v-if="item.id === activeFolderId" class="bivomedia-quick-switch-pill bivomedia-quick-switch-pill-current">{{ $t('Current') }}</span>
                                <span class="bivomedia-quick-switch-item-arrow" aria-hidden="true"><ModernIcon name="chevronRight" class="bivomedia-icon-mirror-rtl" /></span>
                            </button>
                        </div>
                        <div v-else class="bivomedia-quick-switch-empty">
                            {{ $t('No folders match your search.') }}
                        </div>
                    </div>
                </div>

                <div class="bivomedia-quick-switch-footer">
                    <span class="bivomedia-quick-switch-shortcut"><kbd>↑</kbd><kbd>↓</kbd> {{ $t('navigate') }}</span>
                    <span class="bivomedia-quick-switch-shortcut"><kbd>Enter</kbd> {{ $t('open') }}</span>
                    <span class="bivomedia-quick-switch-shortcut"><kbd>Esc</kbd> {{ $t('close') }}</span>
                </div>
            </div>
        </div>
    </Teleport>
</template>

<script>
import { buildFolderQuickSwitchItems, getAvailableColorFilters } from '@shared/folderQuickSwitch.js';
import { FOLDER_COLOR_NAMES } from '../constants.js';
import { $t } from '../../shared/i18n.js';
import ModernIcon from './ModernIcon.vue';

const FOCUSABLE = 'a[href], button:not([disabled]):not([tabindex="-1"]), input:not([disabled]), [tabindex]:not([tabindex="-1"])';

export default {
    name: 'QuickFolderSwitch',
    components: { ModernIcon },
    props: {
        modelValue: { type: Boolean, default: false },
        folders: { type: Array, default: () => [] },
        recentFolderIds: { type: Array, default: () => [] },
        activeFolderId: { type: Number, default: 0 },
        title: { type: String, default: () => $t('Quick folder switch') },
        subtitle: { type: String, default: () => $t('Jump to a folder with search, colors, and recents.') },
        placeholder: { type: String, default: () => $t('Search folders or paths…') },
    },
    emits: ['update:modelValue', 'select'],
    data() {
        return {
            query: '',
            activeColor: '',
            activeItemId: 0,
        };
    },
    computed: {
        visible: {
            get() {
                return this.modelValue;
            },
            set(value) {
                this.$emit('update:modelValue', value);
            },
        },
        items() {
            return buildFolderQuickSwitchItems(this.folders);
        },
        colorFilters() {
            return getAvailableColorFilters(this.items);
        },
        recentItems() {
            return this.recentFolderIds
                .map(id => this.items.find(item => item.id === id))
                .filter(Boolean);
        },
        filteredItems() {
            const query = this.query.trim().toLowerCase();
            return this.items.filter((item) => {
                const matchesQuery = !query || item.searchText.includes(query);
                const matchesColor = !this.activeColor || item.color === this.activeColor;
                return matchesQuery && matchesColor;
            });
        },
        visibleItems() {
            const merged = [];
            const seen = new Set();

            if (this.recentItems.length && !this.query && this.activeColor === '') {
                this.recentItems.forEach((item) => {
                    if (!seen.has(item.id)) {
                        seen.add(item.id);
                        merged.push(item);
                    }
                });
            }

            this.filteredItems.forEach((item) => {
                if (!seen.has(item.id)) {
                    seen.add(item.id);
                    merged.push(item);
                }
            });

            return merged;
        },
        showRecents() {
            return this.recentItems.length > 0 && !this.query && this.activeColor === '';
        },
        listIds() {
            return this.showRecents ? 'bivomedia-qs-recent bivomedia-qs-folders' : 'bivomedia-qs-folders';
        },
        // The option screen readers are pointed at. A recent folder is listed
        // twice; the Recent copy comes first, so it is the one highlighted.
        activeOptionId() {
            if (!this.activeItemId) return null;
            if (this.showRecents && this.recentItems.some(item => item.id === this.activeItemId)) {
                return `bivomedia-qs-recent-${this.activeItemId}`;
            }
            return this.filteredItems.some(item => item.id === this.activeItemId)
                ? `bivomedia-qs-folder-${this.activeItemId}`
                : null;
        },
    },
    watch: {
        visible(value) {
            if (value) {
                this.opener = document.activeElement;
                this.resetState();
                document.addEventListener('keydown', this.handleModalKeydown, true);
                this.$nextTick(() => {
                    this.$refs.searchInput?.focus();
                });
            } else {
                document.removeEventListener('keydown', this.handleModalKeydown, true);
                // Back to what opened it, unless the chosen folder already
                // moved focus somewhere else on the page. This runs before the
                // panel unmounts, so focus still inside it counts as "nowhere".
                const opener = this.opener;
                this.opener = null;
                const active = document.activeElement;
                if (opener?.isConnected && opener !== document.body
                    && (!active || active === document.body || this.$refs.panel?.contains(active))) {
                    opener.focus();
                }
            }
        },
        filteredItems: {
            immediate: true,
            handler(items) {
                if (!items.length) {
                    this.activeItemId = 0;
                    return;
                }
                const stillVisible = items.some(item => item.id === this.activeItemId);
                if (!stillVisible) {
                    this.activeItemId = items[0].id;
                }
            },
        },
    },
    beforeUnmount() {
        document.removeEventListener('keydown', this.handleModalKeydown, true);
    },
    methods: {
        resetState() {
            this.query = '';
            this.activeColor = '';
            this.activeItemId = this.visibleItems[0]?.id || 0;
        },
        close() {
            this.visible = false;
        },
        setColorFilter(color) {
            this.activeColor = color;
        },
        colorName(color) {
            return FOLDER_COLOR_NAMES[color] || this.$t('Custom color');
        },
        handleModalKeydown(event) {
            if (!this.visible) return;

            if (event.key === 'Escape') {
                event.preventDefault();
                event.stopPropagation();
                this.close();
                return;
            }

            if (event.key === 'Tab') {
                this.keepFocusInPanel(event);
                return;
            }

            // Enter and the arrows drive the list only from the search box.
            // Anywhere else (Close, a color filter) they keep their own meaning.
            if (event.target !== this.$refs.searchInput) return;

            if (event.key === 'Enter') {
                event.preventDefault();
                event.stopPropagation();
                this.selectActive();
                return;
            }

            if (event.key === 'ArrowDown') {
                event.preventDefault();
                event.stopPropagation();
                this.moveActive(1);
                return;
            }

            if (event.key === 'ArrowUp') {
                event.preventDefault();
                event.stopPropagation();
                this.moveActive(-1);
            }
        },
        keepFocusInPanel(event) {
            const panel = this.$refs.panel;
            if (!panel) return;

            const items = Array.from(panel.querySelectorAll(FOCUSABLE));
            if (!items.length) return;

            const first = items[0];
            const last = items[items.length - 1];
            const active = document.activeElement;

            if (!panel.contains(active)) {
                event.preventDefault();
                first.focus();
            } else if (event.shiftKey && active === first) {
                event.preventDefault();
                last.focus();
            } else if (!event.shiftKey && active === last) {
                event.preventDefault();
                first.focus();
            }
        },
        moveActive(direction) {
            if (!this.visibleItems.length) return;
            const currentIndex = this.visibleItems.findIndex(item => item.id === this.activeItemId);
            const baseIndex = currentIndex === -1 ? 0 : currentIndex;
            const nextIndex = Math.max(0, Math.min(this.visibleItems.length - 1, baseIndex + direction));
            this.activeItemId = this.visibleItems[nextIndex].id;
        },
        selectActive() {
            const item = this.visibleItems.find(entry => entry.id === this.activeItemId) || this.visibleItems[0];
            if (item) this.selectItem(item);
        },
        selectItem(item) {
            this.$emit('select', item);
            this.close();
        },
    },
};
</script>

<style lang="scss" src="../scss/components/quick-folder-switch.scss"></style>
