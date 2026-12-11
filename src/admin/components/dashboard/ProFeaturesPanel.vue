<template>
    <el-card class="bivomedia-panel bivomedia-panel--flush bivomedia-pro-panel" shadow="never">
        <template #header>
            <div class="bivomedia-panel-header">
                <span class="bivomedia-panel-icon"><el-icon><Lock /></el-icon></span>
                <h3 class="bivomedia-panel-title">{{ $t('Not included in your plan') }}</h3>
                <!-- translators: %s: number of features -->
                <small>{{ $_n('%s feature', '%s features', proFeatures.length) }}</small>
            </div>
        </template>
        <div class="bivomedia-pro-list">
            <component
                :is="feature.route ? 'button' : 'div'"
                v-for="feature in proFeatures"
                :key="feature.key"
                class="bivomedia-pro-item"
                :class="{ 'is-linked': !!feature.route }"
                :type="feature.route ? 'button' : null"
                @click="feature.route && $router.push(feature.route)"
            >
                <span class="bivomedia-pro-item-text">
                    <span class="bivomedia-pro-item-title">{{ feature.label }}</span>
                    <span class="bivomedia-pro-item-desc">{{ feature.description }}</span>
                </span>
                <el-icon v-if="feature.route" class="bivomedia-pro-item-arrow bivomedia-icon-mirror-rtl"><Right /></el-icon>
            </component>
        </div>
        <div class="bivomedia-pro-cta">
            <div class="bivomedia-pro-cta-text">
                <strong>BivoMedia Pro</strong>
                <span>{{ $t('Cleanup, usage tracking, and folder permissions for teams that can\'t afford a wrong delete.') }}</span>
            </div>
            <a class="bivomedia-primary-link-button" :href="upgradeUrl" target="_blank" rel="noopener noreferrer">
                {{ $t('See what\'s in Pro') }}
            </a>
        </div>
    </el-card>
</template>

<script>
import { Lock, Right } from '@element-plus/icons-vue';
import { $t } from '../../../shared/i18n.js';

// Locked capabilities, shown to Free installs only. Six named things, not a
// fourteen-row brochure — the ones a route can actually take you to lead.
const PRO_FEATURES = [
    { key: 'cleanup', label: $t('Media cleanup'), description: $t('Scan for unused, duplicate, oversized, and loose files before deleting.'), route: '/cleanup' },
    { key: 'usage', label: $t('Usage tracker'), description: $t('See every post and page that references a file.'), route: '/usage' },
    { key: 'permissions', label: $t('Folder permissions'), description: $t('Control folder access per WordPress role.'), route: '/permissions' },
    { key: 'locking', label: $t('Folder locking and sharing'), description: $t('Lock folders against changes, share them by link.') },
    { key: 'download', label: $t('Folder download and import'), description: $t('Export a folder as a ZIP, or upload a whole tree at once.') },
    { key: 'duplicate', label: $t('Folder duplication'), description: $t('Copy a folder structure to reuse for new content.') },
];

/** What Pro adds, for Free installs. */
export default {
    name: 'ProFeaturesPanel',
    components: { Lock, Right },
    computed: {
        proFeatures() {
            return PRO_FEATURES;
        },
        upgradeUrl() {
            return this.$config?.upgradeUrl || 'https://bivomedia.com/pricing/';
        },
    },
};
</script>
