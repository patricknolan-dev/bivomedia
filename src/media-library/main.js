import { createApp } from 'vue';
import App from './App.vue';
import './scss/media-library.scss';
import { SIDEBAR, STORAGE_KEYS } from './constants';
import { safeInt } from './utils';
import { keepNoncesFresh } from '../shared/nonceRefresh.js';
import { installI18n } from '../shared/i18n.js';
import { formatCount } from '../shared/format.js';

function getInitialSidebarWidth() {
    if (window.matchMedia('(max-width: 960px)').matches) {
        return 0;
    }

    try {
        const saved = localStorage.getItem(STORAGE_KEYS.SIDEBAR_WIDTH);
        if (saved !== null) {
            const width = safeInt(saved, SIDEBAR.DEFAULT_WIDTH);
            return Math.max(0, Math.min(SIDEBAR.MAX_WIDTH, width));
        }
    } catch { /* ignore */ }

    return SIDEBAR.DEFAULT_WIDTH;
}

/**
 * Injects the folder sidebar into the WordPress Media Library page (upload.php).
 */
function mountMediaLibrarySidebar() {
    // PHP only enqueues this on post-type screens with folders enabled, so a
    // non-media objectType is itself the eligibility check.
    const objectType = window.BivoMediaML?.objectType;
    const isPostTypeSidebar = Boolean(objectType) && objectType !== 'media';

    const isMediaPage = document.querySelector('.media-frame')
        || document.getElementById('wp-media-grid')
        || document.querySelector('body.upload-php');

    if (!isMediaPage && !isPostTypeSidebar) {
        return;
    }

    if (document.getElementById('bivomedia-ml-sidebar')) {
        return;
    }

    const initialWidth = getInitialSidebarWidth();
    document.documentElement.style.setProperty('--bivomedia-ml-sidebar-width', `${initialWidth}px`);
    document.body.classList.add('bivomedia-ml-active', 'bivomedia-ml-booting');

    const sidebarEl = document.createElement('div');
    sidebarEl.id = 'bivomedia-ml-sidebar';
    sidebarEl.style.width = `${initialWidth}px`;
    document.body.appendChild(sidebarEl);

    const app = createApp(App);
    installI18n(app);
    app.config.globalProperties.$formatCount = formatCount;
    app.mount(sidebarEl);
}

/**
 * Give the Media Library grid the plugin's page size. Must run before core
 * builds the grid on DOM ready; media modals elsewhere keep WP's size.
 */
function applyGridPageSize() {
    const perPage = safeInt(window.BivoMediaML?.itemsPerPage, 0);
    const Query = window.wp?.media?.model?.Query;

    if (perPage > 0 && Query?.defaultArgs && document.getElementById('wp-media-grid')) {
        Query.defaultArgs.posts_per_page = perPage;
    }
}

applyGridPageSize();
keepNoncesFresh(window.BivoMediaML, { nonce: 'bivomedia_nonce', restNonce: 'wp_rest' });

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', mountMediaLibrarySidebar, { once: true });
} else {
    mountMediaLibrarySidebar();
}
