<template>
    <div class="bivomedia-pro-upgrade-page">
        <div class="bivomedia-page-header">
            <div>
                <div class="bivomedia-pro-title-row">
                    <h2 class="bivomedia-page-title">{{ feature.title }}</h2>
                    <span class="bivomedia-pro-tag">Pro</span>
                </div>
                <p class="bivomedia-page-kicker">{{ feature.summary }}</p>
            </div>
            <a class="bivomedia-pro-upgrade-button" :href="upgradeUrl" target="_blank" rel="noopener noreferrer">
                {{ $t('Upgrade to Pro') }}
            </a>
        </div>

        <!-- The user landed here expecting this specific tool, so the page
             explains this tool — not a generic three-card pitch shared by every
             locked route. -->
        <el-card class="bivomedia-panel bivomedia-panel--flush bivomedia-pro-upgrade-panel" shadow="never">
            <template #header>
                <div class="bivomedia-panel-header">
                    <span class="bivomedia-panel-icon"><el-icon><component :is="feature.icon" /></el-icon></span>
                    <!-- translators: %s: feature name, e.g. "Media Cleanup" -->
                    <span class="bivomedia-panel-title">{{ $t('What %s does', feature.title) }}</span>
                    <small>{{ $t('Locked on this install') }}</small>
                </div>
            </template>

            <div class="bivomedia-rows">
                <div v-for="capability in feature.capabilities" :key="capability.title" class="bivomedia-setting-row">
                    <div class="bivomedia-setting-row-text">
                        <div class="bivomedia-setting-row-title">{{ capability.title }}</div>
                        <div class="bivomedia-setting-row-desc">{{ capability.description }}</div>
                    </div>
                </div>
            </div>

            <div class="bivomedia-pro-upgrade-foot">
                <p class="bivomedia-pro-upgrade-foot-text">{{ feature.stake }}</p>
                <a class="bivomedia-primary-link-button" :href="upgradeUrl" target="_blank" rel="noopener noreferrer">
                    {{ $t('See pricing') }}
                </a>
            </div>
        </el-card>

        <p class="bivomedia-pro-upgrade-note">
            {{ $t('Already bought Pro? Install and activate the BivoMedia Pro add-on — this screen unlocks itself as soon as the license is active.') }}
        </p>
    </div>
</template>

<script>
import { DataAnalysis, Delete, Lock, MagicStick } from '@element-plus/icons-vue';
import { $t } from '../../shared/i18n.js';

const FEATURES = {
    ai: {
        title: $t('AI Configuration'),
        icon: 'MagicStick',
        summary: $t('Let a vision model write your alt text, using your own provider account.'),
        stake: $t('Alt text is the accessibility work everyone skips because it is one sentence times four thousand images.'),
        capabilities: [
            {
                title: $t('Alt text from the image itself'),
                description: $t('A vision model looks at each image and writes one sentence describing it, in the bulk alt text editor.'),
            },
            {
                title: $t('Your provider, your key'),
                description: $t('WordPress AI, OpenAI, Anthropic Claude, or Google Gemini. The provider bills you directly — BivoMedia takes no cut and adds no quota.'),
            },
            {
                title: $t('Bulk generation with review'),
                description: $t('Generate for a whole selection one image at a time, watch the progress, cancel mid-run, and read every line before anything is saved.'),
            },
            {
                title: $t('Nothing leaves without a click'),
                description: $t('No image is sent anywhere until you press Generate, and the key is never returned to the browser once saved.'),
            },
        ],
    },
    cleanup: {
        title: $t('Media Cleanup'),
        icon: 'Delete',
        summary: $t('Scan the library and the uploads folder, and delete what is left over without guessing.'),
        stake: $t('Most libraries carry years of files nobody can account for. A scan tells you which ones are safe to remove, and why.'),
        capabilities: [
            {
                title: $t('Unused file detection'),
                description: $t('Scans content, custom fields, page-builder layouts, term meta, and options to find files nothing references anymore.'),
            },
            {
                title: $t('Loose files on disk'),
                description: $t('Compares your uploads folder against the library and finds files no media item claims — the ones WordPress cannot show you at all.'),
            },
            {
                title: $t('Duplicate detection'),
                description: $t('Matches files by content, so the same image uploaded four times shows up once, with the original kept.'),
            },
            {
                title: $t('Scans you can walk away from'),
                description: $t('Runs in batches and saves as it goes, so a hundred-thousand-file library survives a closed tab. Every result stays available to review later.'),
            },
            {
                title: $t('Safe delete guard'),
                description: $t('Re-checks every file at the moment of deletion and keeps anything that has come back into use since the scan.'),
            },
        ],
    },
    usage: {
        title: $t('Media Usage Tracker'),
        icon: 'DataAnalysis',
        summary: $t('See every place a file appears before you replace, move, or delete it.'),
        stake: $t('A file that looks unused is the one most likely to break a page. Usage tracking removes the doubt.'),
        capabilities: [
            {
                title: $t('Per-file usage list'),
                description: $t('Every post, page, and template that references a file, with a direct link to each one.'),
            },
            {
                title: $t('Usage column in the library'),
                description: $t('A "used in 12 posts" count next to each file, without opening anything.'),
            },
            {
                title: $t('Orphan filter'),
                description: $t('Narrow the library down to files no content references at all.'),
            },
            {
                title: $t('Pre-delete warnings'),
                description: $t('A clear warning before you remove a file something is still pointing at.'),
            },
        ],
    },
    permissions: {
        title: $t('Folder Permissions'),
        icon: 'Lock',
        summary: $t('Decide which roles can see, edit, and upload into each folder.'),
        stake: $t('Client and contributor accounts do not need the whole library. Permissions keep their view to their own work.'),
        capabilities: [
            {
                title: $t('Per-role folder access'),
                description: $t('Grant view, edit, or upload rights on any folder, one WordPress role at a time.'),
            },
            {
                title: $t('Folder visibility'),
                description: $t('Hide a folder entirely from roles that have no business seeing it.'),
            },
            {
                title: $t('Inherited permissions'),
                description: $t('Child folders follow their parent by default, so you set the rule once.'),
            },
            {
                title: $t('Locked folders'),
                description: $t('Freeze a folder so its contents cannot be moved or renamed by accident.'),
            },
        ],
    },
};

export default {
    name: 'ProUpgrade',
    components: { DataAnalysis, Delete, Lock, MagicStick },

    computed: {
        feature() {
            return FEATURES[this.$route.meta?.feature] || FEATURES.cleanup;
        },

        upgradeUrl() {
            return this.$config?.upgradeUrl || 'https://bivomedia.com/pricing/';
        },
    },
};
</script>

<style lang="scss" src="../scss/pages/pro-upgrade.scss"></style>
