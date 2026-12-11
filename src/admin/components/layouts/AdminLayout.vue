<template>
    <div class="bivomedia-admin-layout">
        <div class="bivomedia-shell-topbar">
            <div class="bivomedia-shell-brand">
                <div class="bivomedia-shell-logo-mark" aria-hidden="true">
                    <!-- Same path as the WP menu icon (Core/Menu.php) and ModernIcon's brand. -->
                    <svg viewBox="0 0 20 20" fill="currentColor">
                        <path
                            fill-rule="evenodd"
                            d="M4.5 1.5A1.5 1.5 0 0 1 6 3v4h7.5A3.5 3.5 0 0 1 17 10.5v4a3.5 3.5 0 0 1-3.5 3.5h-9A1.5 1.5 0 0 1 3 16.5V3a1.5 1.5 0 0 1 1.5-1.5ZM6 15.6h8.6l-2.7-3.5-1.6 1.9-1.9-2.6ZM12.3 10.2a1.15 1.15 0 1 0 2.3 0a1.15 1.15 0 1 0-2.3 0Z"
                        />
                    </svg>
                </div>
                <h1 class="bivomedia-shell-logo">BivoMedia</h1>
                <span v-if="isPro" class="bivomedia-pro-tag bivomedia-shell-pro-tag">Pro</span>
            </div>
            <div class="bivomedia-shell-topbar-actions">
                <el-tooltip :content="$t('Keyboard shortcuts (?)')" placement="bottom">
                    <button
                        type="button"
                        class="bivomedia-shell-icon-button"
                        :aria-label="$t('Keyboard shortcuts')"
                        @click="openShortcutsHelp"
                    >
                        <el-icon><Operation /></el-icon>
                    </button>
                </el-tooltip>
            </div>
        </div>

        <div class="bivomedia-shell-body">
            <nav class="bivomedia-shell-sidebar" :aria-label="$t('BivoMedia navigation')">
                <router-link
                    v-for="item in visibleNavItems"
                    :key="item.path"
                    v-slot="{ href, navigate, isExactActive }"
                    :to="item.path"
                    custom
                >
                    <a
                        :href="href"
                        class="bivomedia-shell-nav-item"
                        :class="{ active: isExactActive }"
                        :aria-current="isExactActive ? 'page' : null"
                        @click="navigate"
                    >
                        <el-icon><component :is="item.icon" /></el-icon>
                        <span>{{ item.label }}</span>
                        <small v-if="item.pro && !isPro" class="bivomedia-pro-tag bivomedia-pro-tag--compact bivomedia-shell-nav-pro-pill">Pro</small>
                    </a>
                </router-link>
            </nav>

            <main class="bivomedia-main">
                <slot />
            </main>
        </div>
    </div>
</template>

<script>
import {
    Clock,
    DataBoard,
    DataAnalysis,
    Delete,
    Lock,
    MagicStick,
    Operation,
    PictureFilled,
    Setting,
    Upload,
} from '@element-plus/icons-vue';
import { canAccess } from '../../access.js';
import { $t } from '../../../shared/i18n.js';
import { SHOW_PRO_UPSELLS } from '../../../shared/proUpsell.js';

// Who may open each screen is the route's `meta.access` (router/index.js);
// the nav asks the router rather than keeping a copy.
const NAV_ITEMS = [
    { path: '/', label: $t('Dashboard'), icon: 'DataBoard' },
    { path: '/gallery', label: $t('Gallery'), icon: 'PictureFilled' },
    { path: '/settings', label: $t('Settings'), icon: 'Setting' },
    { path: '/history', label: $t('History'), icon: 'Clock' },
    { path: '/migration', label: $t('Import & Export'), icon: 'Upload' },
    { path: '/ai', label: $t('AI'), icon: 'MagicStick', pro: true },
    { path: '/cleanup', label: $t('Cleanup'), icon: 'Delete', pro: true },
    { path: '/usage', label: $t('Usage'), icon: 'DataAnalysis', pro: true },
    { path: '/permissions', label: $t('Permissions'), icon: 'Lock', pro: true },
];

export default {
    name: 'AdminLayout',
    components: {
        Clock,
        DataBoard,
        DataAnalysis,
        Delete,
        Lock,
        MagicStick,
        Operation,
        PictureFilled,
        Setting,
        Upload,
    },
    data() {
        return {
            navItems: NAV_ITEMS,
        };
    },
    computed: {
        isPro() {
            return this.$config?.isPro || false;
        },
        visibleNavItems() {
            return this.navItems.filter((item) => (!item.pro || this.isPro || SHOW_PRO_UPSELLS)
                && canAccess(this.$router.resolve(item.path).meta.access));
        },
    },
    methods: {
        openShortcutsHelp() {
            // Dispatch custom event that App.vue listens for
            window.dispatchEvent(new CustomEvent('bivomedia:show-shortcuts-help'));
        },
    },
};
</script>

<style lang="scss" src="../../scss/components/admin-layout.scss"></style>
