<template>
    <el-card class="bivomedia-panel bivomedia-panel--flush" shadow="never">
        <template #header>
            <div class="bivomedia-panel-header">
                <span class="bivomedia-panel-icon"><el-icon><Compass /></el-icon></span>
                <h3 class="bivomedia-panel-title">{{ $t('Where to work') }}</h3>
                <small>{{ $t('BivoMedia lives inside these screens') }}</small>
            </div>
        </template>
        <div class="bivomedia-rows">
            <component
                :is="destination.to ? 'button' : 'a'"
                v-for="destination in destinations"
                :key="destination.key"
                class="bivomedia-jump"
                :type="destination.to ? 'button' : null"
                :href="destination.href || null"
                @click="destination.to && $router.push(destination.to)"
            >
                <span class="bivomedia-jump-icon"><el-icon><component :is="destination.icon" /></el-icon></span>
                <span class="bivomedia-jump-text">
                    <strong>{{ destination.label }}</strong>
                    <span>{{ destination.description }}</span>
                </span>
                <el-icon class="bivomedia-jump-arrow bivomedia-icon-mirror-rtl"><Right /></el-icon>
            </component>
        </div>
    </el-card>
</template>

<script>
import { Compass, Document, Files, Memo, Picture, Right } from '@element-plus/icons-vue';

/**
 * Folders live on WordPress's own screens; this is how you find them, for
 * the content types enabled in Settings.
 */
export default {
    name: 'DestinationsPanel',
    // Document, Files, Memo and Picture are resolved by name from `destinations`.
    components: { Compass, Document, Files, Memo, Picture, Right },
    computed: {
        settings() {
            return this.$store.state.settings;
        },
        adminUrl() {
            return this.$config?.adminUrl || '/wp-admin/';
        },
        // Folders only exist for the content types the user enabled in Settings,
        // so this list never points at a screen that has no BivoMedia UI on it.
        enabledFolderTypes() {
            const types = this.settings.folder_object_types;
            return Array.isArray(types) ? types : ['media', 'post', 'page'];
        },
        destinations() {
            const list = [
                {
                    key: 'media',
                    label: this.$t('Media Library'),
                    description: this.$t('Folder tree, drag and drop, tags, and bulk moves.'),
                    icon: 'Files',
                    href: this.adminUrl + 'upload.php',
                },
            ];

            if (this.enabledFolderTypes.includes('post')) {
                list.push({
                    key: 'posts',
                    label: this.$t('Posts'),
                    description: this.$t('Same folder sidebar, plus a folder column and filter.'),
                    icon: 'Memo',
                    href: this.adminUrl + 'edit.php',
                });
            }

            if (this.enabledFolderTypes.includes('page')) {
                list.push({
                    key: 'pages',
                    label: this.$t('Pages'),
                    description: this.$t('Organize pages into the same folder tree as your media.'),
                    icon: 'Document',
                    href: this.adminUrl + 'edit.php?post_type=page',
                });
            }

            list.push({
                key: 'gallery',
                label: this.$t('Gallery Builder'),
                description: this.$t('Turn a folder into a shortcode gallery for any post or page.'),
                icon: 'Picture',
                to: '/gallery',
            });

            return list;
        },
    },
    created() {
        // Resolves to a failure envelope rather than rejecting; the list falls
        // back to the default types if settings fail to load.
        this.$store.dispatch('fetchSettings');
    },
};
</script>
