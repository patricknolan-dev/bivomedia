<template>
    <div class="bivomedia-history-page">
        <div class="bivomedia-page-header">
            <div>
                <h2 class="bivomedia-page-title">{{ $t('History') }}</h2>
                <p class="bivomedia-page-kicker">
                    {{ $t('Bulk and destructive media operations, newest first. Anything still reversible can be undone from here — long after the toast has gone.') }}
                </p>
            </div>
            <div class="bivomedia-page-header-actions">
                <el-button
                    v-if="total"
                    type="danger"
                    text
                    size="small"
                    :loading="clearing"
                    @click="clear"
                >
                    {{ clearLabel }}
                </el-button>
                <el-radio-group v-model="status" size="small" :aria-label="$t('Filter by status')" @change="reload">
                    <el-radio-button value="">{{ $t('All') }}</el-radio-button>
                    <el-radio-button value="recorded">{{ $t('Not undone') }}</el-radio-button>
                    <el-radio-button value="reverted">{{ $t('Undone') }}</el-radio-button>
                </el-radio-group>
            </div>
        </div>

        <el-alert
            v-if="error"
            type="error"
            :title="error"
            :closable="false"
            show-icon
            class="bivomedia-history-alert"
        />

        <el-card class="bivomedia-panel bivomedia-panel--flush" shadow="never">
            <template #header>
                <div class="bivomedia-panel-header">
                    <span class="bivomedia-panel-icon"><el-icon><Clock /></el-icon></span>
                    <h3 ref="listHeading" class="bivomedia-panel-title" tabindex="-1">{{ $t('Recent operations') }}</h3>
                    <span v-if="!loading && total" class="bivomedia-panel-meta">{{ rangeLabel }}</span>
                </div>
            </template>

            <p v-if="loading" class="screen-reader-text" role="status">{{ $t('Loading history…') }}</p>

            <div v-if="loading" class="bivomedia-rows" aria-hidden="true">
                <div v-for="n in 5" :key="n" class="bivomedia-setting-row bivomedia-history-row">
                    <span class="bivomedia-history-icon bivomedia-history-skeleton-chip"></span>
                    <div class="bivomedia-setting-row-text">
                        <div class="bivomedia-history-skeleton-line" style="width: 42%"></div>
                        <div class="bivomedia-history-skeleton-line bivomedia-history-skeleton-line--sub" style="width: 26%"></div>
                    </div>
                </div>
            </div>

            <ul v-else-if="items.length" class="bivomedia-rows bivomedia-history-list">
                <li v-for="item in items" :key="item.id" class="bivomedia-setting-row bivomedia-history-row">
                    <span class="bivomedia-history-icon" :class="'bivomedia-history-icon--' + toneOf(item)">
                        <el-icon><component :is="iconOf(item)" /></el-icon>
                    </span>

                    <div class="bivomedia-setting-row-text">
                        <div class="bivomedia-setting-row-title">{{ titleOf(item) }}</div>
                        <div v-if="namesOf(item)" class="bivomedia-setting-row-desc bivomedia-history-names">
                            {{ namesOf(item) }}
                        </div>
                        <div class="bivomedia-history-meta">{{ metaOf(item) }}</div>
                    </div>

                    <div class="bivomedia-setting-row-control">
                        <!-- translators: %s: operation, e.g. "Moved 3 media items" -->
                        <el-button
                            v-if="canUndo(item)"
                            size="small"
                            :loading="undoing === item.id"
                            :aria-label="$t('Undo: %s', titleOf(item))"
                            :data-history-undo="item.id"
                            @click="undo(item)"
                        >
                            <el-icon class="bivomedia-history-undo-icon"><RefreshLeft /></el-icon>
                            {{ $t('Undo') }}
                        </el-button>
                        <span
                            v-else-if="item.status === 'reverted'"
                            class="bivomedia-history-state bivomedia-history-state--undone"
                            :data-history-state="item.id"
                            tabindex="-1"
                        >
                            {{ $t('Undone') }}
                        </span>
                        <span v-else class="bivomedia-history-state" :data-history-state="item.id" tabindex="-1">{{ $t('Can\'t be undone') }}</span>
                    </div>
                </li>
            </ul>

            <div v-else class="bivomedia-history-empty">
                <span class="bivomedia-history-empty-icon"><el-icon><Clock /></el-icon></span>
                <p class="bivomedia-history-empty-title">{{ emptyTitle }}</p>
                <p class="bivomedia-history-empty-text">{{ emptyText }}</p>
            </div>
        </el-card>

        <nav v-if="totalPages > 1" class="bivomedia-history-pager" :aria-label="$t('History pages')">
            <el-button size="small" :disabled="page <= 1 || loading" @click="goTo(page - 1)">
                <el-icon class="bivomedia-icon-mirror-rtl"><ArrowLeft /></el-icon>
                {{ $t('Newer') }}
            </el-button>
            <!-- translators: 1: current page, 2: number of pages -->
            <span class="bivomedia-history-pager-label">{{ $t('Page %1$s of %2$s', page, totalPages) }}</span>
            <el-button size="small" :disabled="page >= totalPages || loading" @click="goTo(page + 1)">
                {{ $t('Older') }}
                <el-icon class="bivomedia-icon-mirror-rtl"><ArrowRight /></el-icon>
            </el-button>
        </nav>
    </div>
</template>

<script>
import { h } from 'vue';
import { ElMessageBox } from 'element-plus';
import { ArrowLeft, ArrowRight, Clock, Delete, EditPen, FolderOpened, MagicStick, Refresh, RefreshLeft } from '@element-plus/icons-vue';
import { formatCount, formatDateTime } from '@shared/format.js';
import { adminRequest } from '../api.js';

const PER_PAGE = 25;

// How each known operation looks; titles are built in titleOf().
const OPERATIONS = {
    folder_move: { icon: 'FolderOpened', tone: 'neutral' },
    media_delete: { icon: 'Delete', tone: 'danger' },
    media_replace: { icon: 'Refresh', tone: 'neutral' },
    media_rename: { icon: 'EditPen', tone: 'neutral' },
    folder_delete: { icon: 'Delete', tone: 'danger' },
};

export default {
    name: 'HistoryPage',
    components: { ArrowLeft, ArrowRight, Clock, Delete, EditPen, FolderOpened, MagicStick, Refresh, RefreshLeft },

    data() {
        return {
            items: [],
            total: 0,
            page: 1,
            status: '',
            loading: true,
            error: '',
            undoing: 0,
            clearing: false,
            // Bumped per fetch() so a superseded response is dropped.
            fetchSeq: 0,
        };
    },

    computed: {
        totalPages() {
            return Math.max(1, Math.ceil(this.total / PER_PAGE));
        },

        rangeLabel() {
            const first = (this.page - 1) * PER_PAGE + 1;
            const last = Math.min(this.total, first + this.items.length - 1);

            return this.total <= PER_PAGE
                /* translators: %s: number of operations */
                ? this.$_n('%s operation', '%s operations', this.total)
                /* translators: 1: first row shown, 2: last row shown, 3: number of operations */
                : this.$t('%1$s–%2$s of %3$s', first, last, this.total);
        },

        clearLabel() {
            if (this.status === 'reverted') return this.$t('Clear undone');
            if (this.status === 'recorded') return this.$t('Clear not undone');

            return this.$t('Clear history');
        },

        undoableCount() {
            return this.items.filter(item => this.canUndo(item)).length;
        },

        emptyTitle() {
            if (this.status === 'reverted') return this.$t('Nothing has been undone');
            if (this.status === 'recorded') return this.$t('Nothing left to undo');

            return this.$t('No operations yet');
        },

        emptyText() {
            if (this.status) return this.$t('Switch to All to see the full history.');

            return this.$t('Bulk folder moves and cleanup deletions are recorded here, with an Undo for the ones that can be reversed.');
        },
    },

    created() {
        this.fetch();
    },

    methods: {
        /**
         * @param {boolean} quiet Keep the rows on screen, preserving focus and scroll.
         */
        async fetch(quiet = false) {
            const seq = ++this.fetchSeq;
            if (!quiet) this.loading = true;
            this.error = '';

            try {
                const data = await adminRequest('get_operations', {
                    limit: PER_PAGE,
                    offset: (this.page - 1) * PER_PAGE,
                    status: this.status,
                });

                if (seq !== this.fetchSeq) return;

                this.items = data.items || [];
                this.total = Number(data.total) || 0;

                // Past the end after the last entry went; step back a page.
                if (!this.items.length && this.page > 1) {
                    this.page = Math.min(this.page - 1, this.totalPages);
                    await this.fetch();
                    return;
                }
            } catch (e) {
                if (seq !== this.fetchSeq) return;
                /* translators: %s: error message */
                this.error = this.$t('Couldn\'t load the history: %s', e.message);
                this.items = [];
                this.total = 0;
            } finally {
                if (seq === this.fetchSeq) this.loading = false;
            }
        },

        reload() {
            this.page = 1;
            this.fetch();
        },

        goTo(page) {
            this.page = Math.min(Math.max(1, page), this.totalPages);
            this.fetch();
        },

        canUndo(item) {
            return item.reversible && item.status === 'recorded';
        },

        async undo(item) {
            // Name newer operations this undo also reverses. A failed check
            // falls back to the plain confirmation.
            let later = [];
            try {
                later = (await adminRequest('operation_conflicts', { id: item.id }))?.later || [];
            } catch (e) {
                if (e.denied) return;
            }

            try {
                await ElMessageBox.confirm(
                    later.length ? this.conflictMessage(later) : this.$t('This puts everything back the way it was before this operation.'),
                    this.titleOf(item),
                    {
                        confirmButtonText: later.length ? this.$t('Undo anyway') : this.$t('Undo'),
                        cancelButtonText: this.$t('Cancel'),
                        type: 'warning',
                    }
                );
            } catch {
                return;
            }

            this.undoing = item.id;

            try {
                const result = await adminRequest('revert_operation', { id: item.id });
                // A message means a partial undo.
                if (result?.message) {
                    this.$message.warning(result.message);
                } else {
                    this.$message.success(this.$t('Operation undone'));
                }
                await this.fetch(true);
            } catch (e) {
                if (e.denied) return;
                this.$message.error(e.message);
                // Another admin may have undone it meanwhile.
                await this.fetch(true);
            } finally {
                this.undoing = 0;
                this.focusAfterUndo(item.id);
            }
        },

        conflictMessage(later) {
            const n = later.length;
            const intro = this.$_n('A newer operation changed the same files. Undoing this one also reverses it:', 'Newer operations changed the same files. Undoing this one also reverses them:', n);
            const advice = this.$_n('To keep it, undo it first.', 'To keep them, undo them first, newest first.', n);

            return h('div', { class: 'bivomedia-history-conflicts' }, [
                h('p', intro),
                /* translators: 1: an operation, such as "Renamed 1 media item", 2: when it ran */
                h('ul', later.map(entry => h('li', this.$t('%1$s (%2$s)', this.titleOf(entry), formatDateTime(entry.createdAt))))),
                h('p', advice),
            ]);
        },

        // The Undo button is gone; focus the row's new state or the heading.
        async focusAfterUndo(id) {
            await this.$nextTick();
            const state = this.$el.querySelector(`[data-history-state="${id}"]`);
            const button = this.$el.querySelector(`[data-history-undo="${id}"]`);
            (state || button || this.$refs.listHeading)?.focus();
        },

        async clear() {
            const removes = this.status
                /* translators: %s: number of history entries */
                ? this.$_n('This removes %s entry in this view from the history.', 'This removes %s entries in this view from the history.', this.total)
                /* translators: %s: number of history entries */
                : this.$_n('This removes %s entry from the history.', 'This removes all %s entries from the history.', this.total);

            // "At least": only the loaded page can be counted.
            const losing = this.undoableCount
                /* translators: %s: number of entries that can still be undone */
                ? ' ' + this.$_n('At least %s of them can still be undone, and that is lost.', 'At least %s of them can still be undone, and that is lost.', this.undoableCount)
                : '';

            try {
                await ElMessageBox.confirm(
                    `${removes}${losing} ${this.$t('The media itself is not touched.')}`,
                    this.clearLabel,
                    { confirmButtonText: this.$t('Clear'), cancelButtonText: this.$t('Cancel'), type: 'warning' }
                );
            } catch {
                return;
            }

            this.clearing = true;

            try {
                const data = await adminRequest('clear_operations', { status: this.status });

                this.page = 1;
                /* translators: %s: number of history entries removed */
                this.$message.success(this.$_n('Removed %s entry', 'Removed %s entries', data.removed));
                await this.fetch();
            } catch (e) {
                if (e.denied) return;
                this.$message.error(e.message);
            } finally {
                this.clearing = false;
            }
        },

        definitionOf(item) {
            return OPERATIONS[item.operation] || null;
        },

        iconOf(item) {
            return this.definitionOf(item)?.icon || 'MagicStick';
        },

        toneOf(item) {
            return this.definitionOf(item)?.tone || 'neutral';
        },

        // One whole sentence per case, for translators.
        titleOf(item) {
            const n = Number(item.itemCount) || 0;
            const count = formatCount(n);

            switch (item.operation) {
                case 'folder_move':
                    return this.moveTitle(item, n, count);
                case 'media_delete':
                    /* translators: %s: number of media items */
                    return this.$_n('Deleted %s media item', 'Deleted %s media items', n, count);
                case 'media_replace':
                    /* translators: %s: number of media items */
                    return this.$_n('Replaced %s media item', 'Replaced %s media items', n, count);
                case 'media_rename':
                    /* translators: %s: number of media items */
                    return this.$_n('Renamed %s media item', 'Renamed %s media items', n, count);
                case 'folder_delete':
                    /* translators: %s: number of folders */
                    return this.$_n('Deleted %s folder', 'Deleted %s folders', n, count);
            }

            // An extension's operation: show its slug.
            /* translators: 1: operation name, 2: number of items */
            return this.$_n('%1$s: %2$s item', '%1$s: %2$s items', n, this.humanize(item.operation), count);
        },

        // Entries logged before the destination was recorded have no target.
        moveTitle(item, n, count) {
            const to = item.target;

            switch (item.objectType) {
                case 'media':
                    return to
                        /* translators: 1: number of media items, 2: folder name */
                        ? this.$_n('Moved %1$s media item to %2$s', 'Moved %1$s media items to %2$s', n, count, to)
                        /* translators: %s: number of media items */
                        : this.$_n('Moved %s media item', 'Moved %s media items', n, count);
                case 'post':
                    return to
                        /* translators: 1: number of posts, 2: folder name */
                        ? this.$_n('Moved %1$s post to %2$s', 'Moved %1$s posts to %2$s', n, count, to)
                        /* translators: %s: number of posts */
                        : this.$_n('Moved %s post', 'Moved %s posts', n, count);
                case 'page':
                    return to
                        /* translators: 1: number of pages, 2: folder name */
                        ? this.$_n('Moved %1$s page to %2$s', 'Moved %1$s pages to %2$s', n, count, to)
                        /* translators: %s: number of pages */
                        : this.$_n('Moved %s page', 'Moved %s pages', n, count);
            }

            return to
                /* translators: 1: number of items, 2: content type slug, 3: folder name */
                ? this.$_n('Moved %1$s %2$s item to %3$s', 'Moved %1$s %2$s items to %3$s', n, count, item.objectType, to)
                /* translators: 1: number of items, 2: content type slug */
                : this.$_n('Moved %1$s %2$s item', 'Moved %1$s %2$s items', n, count, item.objectType);
        },

        namesOf(item) {
            const names = item.names || [];

            if (!names.length) return '';

            const extra = Number(item.extraNames) || 0;

            /* translators: 1: list of file names, 2: number of further files */
            return extra > 0 ? this.$t('%1$s and %2$s more', names.join(', '), extra) : names.join(', ');
        },

        metaOf(item) {
            const parts = [];

            if (item.user) parts.push(item.user);

            parts.push(this.formatDate(item.createdAt));

            if (item.status === 'reverted' && item.revertedAt) {
                /* translators: %s: date and time */
                parts.push(this.$t('Undone %s', this.formatDate(item.revertedAt)));
            }

            return parts.join(' · ');
        },

        humanize(slug) {
            const words = String(slug).replace(/[_-]+/g, ' ').trim();

            return words.charAt(0).toUpperCase() + words.slice(1);
        },

        formatDate: formatDateTime,
    },
};
</script>

<style lang="scss" scoped src="../scss/pages/history.scss"></style>
