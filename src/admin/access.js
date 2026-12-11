import { reactive } from 'vue';

/**
 * Who may open which screen, for the nav and App.vue: 'admin' needs
 * manage_options, 'tools' Pro's per-role grant (or admin). Others are open.
 */
export function canAccess(access) {
    const config = window.BivoMediaConfig || {};
    // wp_localize_script() stringifies top-level scalars; nested values stay boolean.
    const isAdmin = Boolean(config.canManageOptions);

    if (access === 'admin') return isAdmin;
    if (access === 'tools') return isAdmin || config.pro?.canUseTools !== false;
    return true;
}

/**
 * Set by api.js on a `code: 'forbidden'` refusal. App.vue shows NoAccess
 * and clears it on navigation.
 */
export const accessState = reactive({ revoked: false });
