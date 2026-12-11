import { createRouter, createWebHashHistory } from 'vue-router';
import Dashboard from '../pages/Dashboard.vue';
import Settings from '../pages/Settings.vue';
import ProUpgrade from '../pages/ProUpgrade.vue';
import { $t } from '../../shared/i18n.js';

// Lazy-loaded so the dashboard doesn't pay for them.
const Gallery = () => import('../pages/Gallery.vue');
const AiConfiguration = () => import('../pages/AiConfiguration.vue');
const History = () => import('../pages/History.vue');
const Migration = () => import('../pages/Migration.vue');

const routes = [
    {
        path: '/',
        name: 'Dashboard',
        component: Dashboard,
    },
    {
        path: '/gallery',
        name: 'Gallery',
        component: Gallery,
    },
    // `access` is read by App.vue and the nav; see access.js.
    {
        path: '/settings',
        name: 'Settings',
        component: Settings,
        meta: { access: 'admin' },
    },
    {
        path: '/history',
        name: 'History',
        component: History,
        meta: { access: 'admin' },
    },
    {
        path: '/migration',
        name: 'Migration',
        component: Migration,
        meta: { access: 'admin' },
    },
    {
        path: '/ai',
        name: 'AiConfiguration',
        component: AiConfiguration,
        // Read by the upgrade panel when Pro is missing.
        meta: { feature: 'ai', title: $t('AI Configuration'), access: 'admin' },
    },
    // Pro's contract (see main.js): Pro removes these by name and adds its pages.
    {
        path: '/cleanup',
        name: 'CleanupUpgrade',
        component: ProUpgrade,
        meta: { feature: 'cleanup', title: $t('Media Cleanup'), access: 'tools' },
    },
    {
        path: '/usage',
        name: 'UsageUpgrade',
        component: ProUpgrade,
        meta: { feature: 'usage', title: $t('Media Usage Tracker'), access: 'tools' },
    },
    {
        path: '/permissions',
        name: 'PermissionsUpgrade',
        component: ProUpgrade,
        meta: { feature: 'permissions', title: $t('Folder Permissions'), access: 'admin' },
    },
];

const router = createRouter({
    history: createWebHashHistory(),
    routes,
});

// No guard: App.vue shows the NoAccess panel, which says why.

export default router;
