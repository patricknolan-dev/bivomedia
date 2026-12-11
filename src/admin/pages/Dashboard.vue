<template>
    <div class="bivomedia-dashboard">
        <div class="bivomedia-page-header">
            <div>
                <h2 class="bivomedia-page-title">{{ $t('Dashboard') }}</h2>
                <p class="bivomedia-page-kicker">{{ $t('Where your library stands, and what still needs organizing.') }}</p>
            </div>
            <a class="bivomedia-primary-link-button" :href="mediaLibraryUrl">
                <el-icon><FolderOpened /></el-icon>
                {{ $t('Open Media Library') }}
            </a>
        </div>

        <!-- Library health: one measured ratio, then only the work that's left. -->
        <HealthPanel />

        <!-- Folders live on WordPress's own screens now; this is how you find them. -->
        <DestinationsPanel />

        <!-- Free installs only. Licensed users don't need a list of what they bought. -->
        <ProFeaturesPanel v-if="!isPro && showProUpsells" />

        <div class="bivomedia-support">
            <span class="bivomedia-support-text">{{ $t('Enjoying BivoMedia? A review helps other site owners find it.') }}</span>
            <div class="bivomedia-support-actions">
                <a class="bivomedia-support-link" :href="reviewUrl" target="_blank" rel="noopener noreferrer">
                    <el-icon><StarFilled /></el-icon>
                    {{ $t('Leave a review') }}
                </a>
                <a class="bivomedia-support-link" :href="supportUrl" target="_blank" rel="noopener noreferrer">
                    <el-icon><Service /></el-icon>
                    {{ $t('Get support') }}
                </a>
            </div>
        </div>
    </div>
</template>

<script>
import { FolderOpened, Service, StarFilled } from '@element-plus/icons-vue';
import DestinationsPanel from '../components/dashboard/DestinationsPanel.vue';
import HealthPanel from '../components/dashboard/HealthPanel.vue';
import ProFeaturesPanel from '../components/dashboard/ProFeaturesPanel.vue';
import { SHOW_PRO_UPSELLS } from '../../shared/proUpsell.js';

export default {
    name: 'DashboardPage',
    components: {
        DestinationsPanel,
        FolderOpened,
        HealthPanel,
        ProFeaturesPanel,
        Service,
        StarFilled,
    },
    computed: {
        isPro() {
            return this.$config?.isPro || false;
        },
        showProUpsells() {
            return SHOW_PRO_UPSELLS;
        },
        mediaLibraryUrl() {
            return (this.$config?.adminUrl || '/wp-admin/') + 'upload.php';
        },
        reviewUrl() {
            return this.$config?.reviewUrl || 'https://wordpress.org/support/plugin/bivomedia/reviews/#new-post';
        },
        supportUrl() {
            return this.$config?.supportUrl || 'https://wordpress.org/support/plugin/bivomedia/';
        },
    },
};
</script>

<style lang="scss" src="../scss/pages/dashboard.scss"></style>
