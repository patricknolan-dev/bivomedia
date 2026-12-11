<template>
    <el-card class="bivomedia-panel bivomedia-health-panel" shadow="never">
        <template #header>
            <div class="bivomedia-panel-header">
                <span class="bivomedia-panel-icon"><el-icon><PieChart /></el-icon></span>
                <h3 class="bivomedia-panel-title">{{ $t('Library health') }}</h3>
                <!-- A refresh failed after a good load. -->
                <span v-if="statsError && hasStats" class="bivomedia-stale-note">
                    <el-icon><WarningFilled /></el-icon>
                    {{ $t('Showing last known numbers') }}
                </span>
                <el-button
                    class="bivomedia-refresh-button"
                    text
                    size="small"
                    :loading="loading"
                    @click="loadStats(true)"
                >
                    {{ loading ? $t('Refreshing') : $t('Refresh') }}
                </el-button>
            </div>
        </template>

        <div v-if="loading && !hasStats" class="bivomedia-health-skeleton" aria-hidden="true">
            <span class="bivomedia-skeleton-bar bivomedia-skeleton-bar--headline"></span>
            <span class="bivomedia-skeleton-bar bivomedia-skeleton-bar--meter"></span>
            <span class="bivomedia-skeleton-bar bivomedia-skeleton-bar--row"></span>
            <span class="bivomedia-skeleton-bar bivomedia-skeleton-bar--row"></span>
        </div>

        <!-- Stats never arrived; don't show a false 0% or "empty library". -->
        <div v-else-if="!hasStats" class="bivomedia-empty">
            <el-icon class="bivomedia-empty-icon is-error"><WarningFilled /></el-icon>
            <div class="bivomedia-empty-text">
                <strong>{{ $t('Library stats unavailable') }}</strong>
                <span>{{ $t('This screen couldn\'t read your library numbers. Your files and folders are unaffected — everything below still works.') }}</span>
            </div>
            <el-button @click="loadStats(true)">{{ $t('Try again') }}</el-button>
        </div>

        <!-- First run: no media at all. -->
        <div v-else-if="totalMedia === 0" class="bivomedia-empty">
            <el-icon class="bivomedia-empty-icon"><Upload /></el-icon>
            <div class="bivomedia-empty-text">
                <strong>{{ $t('Your media library is empty') }}</strong>
                <span>{{ $t('Upload a few files, then drag them into folders from the sidebar on the Media Library screen.') }}</span>
            </div>
            <a class="bivomedia-primary-link-button" :href="uploadUrl">{{ $t('Upload media') }}</a>
        </div>

        <template v-else>
            <div class="bivomedia-meter-block">
                <div class="bivomedia-meter-head">
                    <!-- translators: 1: media files in a folder, 2: all media files -->
                    <p class="bivomedia-meter-headline" v-html="$t('%1$s of %2$s media files are in a folder', `<strong>${fmt(organizedMedia)}</strong>`, fmt(totalMedia))"></p>
                    <span class="bivomedia-meter-value" :class="'is-' + organizedTone">{{ organizedPercent }}%</span>
                </div>
                <div
                    class="bivomedia-meter"
                    role="progressbar"
                    :aria-valuenow="organizedPercent"
                    aria-valuemin="0"
                    aria-valuemax="100"
                    :aria-label="$t('Share of media files that are in a folder')"
                >
                    <span
                        class="bivomedia-meter-fill"
                        :class="'is-' + organizedTone"
                        :style="{ transform: `scaleX(${meterReady ? organizedPercent / 100 : 0})` }"
                    ></span>
                </div>
                <p class="bivomedia-meter-meta">
                    <!-- translators: %s: number of folders -->
                    {{ $_n('%s folder', '%s folders', totalFolders, fmt(totalFolders)) }}
                    <span aria-hidden="true">·</span>
                    <!-- translators: %s: number of tags -->
                    {{ $_n('%s tag', '%s tags', totalTags, fmt(totalTags)) }}
                    <span aria-hidden="true">·</span>
                    <!-- translators: %s: number of posts and pages -->
                    {{ $_n('%s post or page filed', '%s posts and pages filed', organizedPosts, fmt(organizedPosts)) }}
                </p>
            </div>

            <ul class="bivomedia-attention">
                <li v-if="!attentionItems.length" class="bivomedia-attention-row is-clear">
                    <el-icon class="bivomedia-attention-clear-icon"><CircleCheckFilled /></el-icon>
                    <div class="bivomedia-attention-text">
                        <div class="bivomedia-attention-title">{{ $t('Everything is filed and described') }}</div>
                        <div class="bivomedia-attention-desc">
                            {{ $t('Every file sits in a folder and every image has alt text. Nothing needs your attention.') }}
                        </div>
                    </div>
                </li>

                <li v-for="item in attentionItems" :key="item.key" class="bivomedia-attention-row">
                    <span class="bivomedia-attention-count">{{ fmt(item.count) }}</span>
                    <div class="bivomedia-attention-text">
                        <div class="bivomedia-attention-title">{{ item.title }}</div>
                        <div class="bivomedia-attention-desc">{{ item.description }}</div>
                    </div>
                    <a class="bivomedia-attention-action" :href="item.href">
                        {{ item.action }}
                        <el-icon class="bivomedia-icon-mirror-rtl"><Right /></el-icon>
                    </a>
                </li>
            </ul>
        </template>
    </el-card>
</template>

<script>
import { CircleCheckFilled, PieChart, Right, Upload, WarningFilled } from '@element-plus/icons-vue';
import { formatCount } from '@shared/format.js';

/** Library health: one measured ratio, then only the work that's left. Loads its own stats. */
export default {
    name: 'HealthPanel',
    components: { CircleCheckFilled, PieChart, Right, Upload, WarningFilled },
    data() {
        return {
            loading: false,
            statsError: false,
            hasStats: false,
            meterReady: false,
        };
    },
    computed: {
        stats() {
            return this.$store.state.stats;
        },
        adminUrl() {
            return this.$config?.adminUrl || '/wp-admin/';
        },
        uploadUrl() {
            return this.adminUrl + 'media-new.php';
        },
        // -1 is the sidebar's "Uncategorized" pseudo-folder.
        unorganizedUrl() {
            return this.adminUrl + 'upload.php?bivomedia_folder=-1';
        },
        // The sidebar opens the bulk alt-text editor on this flag.
        altTextUrl() {
            return this.adminUrl + 'upload.php?bivomedia_alt_text=1';
        },
        totalMedia() {
            return this.num(this.stats.total_media);
        },
        // Distinct media in folders, not folder-item rows of every type.
        organizedMedia() {
            return Math.min(this.num(this.stats.organized_media), this.totalMedia);
        },
        unorganized() {
            return this.num(this.stats.unorganized);
        },
        missingAltText() {
            return this.num(this.stats.missing_alt_text);
        },
        totalFolders() {
            return this.num(this.stats.total_folders);
        },
        totalTags() {
            return this.num(this.stats.total_tags);
        },
        organizedPosts() {
            return this.num(this.stats.organized_posts);
        },
        organizedPercent() {
            if (!this.totalMedia) return 0;
            return Math.round((this.organizedMedia / this.totalMedia) * 100);
        },
        // A supporting cue only; the number and label carry the meaning.
        organizedTone() {
            if (this.organizedPercent >= 90) return 'success';
            if (this.organizedPercent >= 50) return 'neutral';
            return 'warning';
        },
        attentionItems() {
            const items = [];

            if (this.unorganized > 0) {
                items.push({
                    key: 'unorganized',
                    count: this.unorganized,
                    title: this.$_n('File not in a folder', 'Files not in a folder', this.unorganized),
                    description: this.$t('They still show in the library, but nobody will find them by browsing folders.'),
                    action: this.$t('Organize'),
                    href: this.unorganizedUrl,
                });
            }

            if (this.missingAltText > 0) {
                items.push({
                    key: 'alt-text',
                    count: this.missingAltText,
                    title: this.$_n('Image missing alt text', 'Images missing alt text', this.missingAltText),
                    description: this.$t('Screen readers and search engines have nothing to go on for these images.'),
                    action: this.$t('Fix alt text'),
                    href: this.altTextUrl,
                });
            }

            return items;
        },
    },
    created() {
        this.loadStats();
    },
    methods: {
        num(value) {
            const parsed = parseInt(value, 10);
            return Number.isFinite(parsed) && parsed > 0 ? parsed : 0;
        },

        fmt(value) {
            return formatCount(this.num(value));
        },

        /** @param {boolean} force Skip the store's one-minute cache (the Refresh button). */
        async loadStats(force = false) {
            this.loading = true;
            this.statsError = false;

            try {
                const res = await this.$store.dispatch('fetchStats', { force });
                if (!res || !res.success) {
                    this.statsError = true;
                } else {
                    this.hasStats = true;
                    // Render at zero for a frame so the fill animates in.
                    this.meterReady = false;
                    this.$nextTick(() => {
                        requestAnimationFrame(() => { this.meterReady = true; });
                    });
                }
            } catch {
                this.statsError = true;
            } finally {
                this.loading = false;
            }
        },
    },
};
</script>
