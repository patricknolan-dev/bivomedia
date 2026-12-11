/**
 * Shared constants for BivoMedia Media Library.
 */

import { $t } from '../shared/i18n.js';

export const FOLDER_COLORS = [
    '#4f46e5', '#06b6d4', '#ec4899', '#ef4444',
    '#f97316', '#eab308', '#22c55e', '#8b5cf6',
    '#6b7280', '#1d2327',
];

// Keep in sync with FolderModel::DEFAULT_COLOR.
export const DEFAULT_FOLDER_COLOR = FOLDER_COLORS[0];

// Swatch names for tooltips and screen-reader labels.
export const FOLDER_COLOR_NAMES = {
    '#4f46e5': $t('Indigo'),
    '#06b6d4': $t('Cyan'),
    '#ec4899': $t('Pink'),
    '#ef4444': $t('Red'),
    '#f97316': $t('Orange'),
    '#eab308': $t('Yellow'),
    '#22c55e': $t('Green'),
    '#8b5cf6': $t('Violet'),
    '#6b7280': $t('Gray'),
    '#1d2327': $t('Black'),
};

export const STORAGE_KEYS = {
    SIDEBAR_WIDTH: 'bivomedia_sidebar_width',
    SIDEBAR_OPEN_WIDTH: 'bivomedia_sidebar_open_width',
    EXPANDED_FOLDERS: 'bivomedia_expanded_folders',
    FOLDER_SORT: 'bivomedia_folder_sort',
    SHOW_FOLDER_IDS: 'bivomedia_show_folder_ids',
    // Folders opened recently, for the quick switch.
    RECENT_FOLDERS: 'bivomedia_recent_folders',
    // sessionStorage: a move's toast carried across a list table's reload.
    PENDING_TOAST: 'bivomedia_pending_toast',
};

// 300 leaves ~22 characters of name at depth 2 and still fits five grid
// columns at 1440px. SidebarAssets::SIDEBAR_DEFAULT_WIDTH / _MAX_WIDTH must match.
export const SIDEBAR = {
    DEFAULT_WIDTH: 300,
    MIN_WIDTH: 240,
    MAX_WIDTH: 560,
    // Arrow-key resize on the separator; Shift takes the larger step.
    KEY_STEP: 16,
    KEY_STEP_LARGE: 48,
    // Pointer travel past which a grip press is a resize, not a click.
    DRAG_SLOP: 3,
};

export const TIMING = {
    TOAST_DURATION: 3000,
    // Long enough to reach for Undo.
    TOAST_UNDO_DURATION: 8000,
    // A carried-over toast older than this belongs to a page left long ago.
    STASHED_TOAST_MAX_AGE: 15000,
    // Gap between clearing and refilling the live region, so a repeated
    // message is announced again.
    LIVE_REGION_REFILL_DELAY: 100,
    SEARCH_DEBOUNCE: 150,
    // How long nudgeSearchInput() lets WP see the altered search before restoring it.
    SEARCH_NUDGE_DELAY: 50,
    UPLOAD_PANEL_DISMISS_DELAY: 6000,
    DELETE_REFRESH_DELAY: 300,
    DOM_RETRY_INTERVAL: 200,
    DOM_MAX_RETRIES: 30,
    DRAG_OBSERVER_RETRY_INTERVAL: 500,
    DRAG_OBSERVER_MAX_RETRIES: 20,
    // Faster moves show no spinner instead of a one-frame flash.
    BUSY_SPINNER_DELAY: 250,
    // Ignore the browser's compatibility click after a pointer grip toggle.
    GRIP_CLICK_GRACE: 300,
    // Hovering a collapsed folder this long during a drag opens it.
    DRAG_HOVER_EXPAND_DELAY: 700,
    // A second click inside this window is a double-click (inline rename), not a select.
    DOUBLE_CLICK_DELAY: 200,
    // Media modal: settle time after an upload before refetching counts, after a
    // browser is built before injecting, and the poll while wp.media loads.
    MODAL_UPLOAD_SETTLE: 500,
    MODAL_INJECT_DELAY: 100,
    MODAL_INIT_POLL: 250,
    MODAL_INIT_MAX_ATTEMPTS: 20,
    // Attachment editor: how long a refetched model may keep changing, and the
    // pauses before redrawing and cache-busting its previews.
    REPLACE_MODEL_SETTLE: 3000,
    REPLACE_REDRAW_DELAY: 200,
    REPLACE_BUST_DELAY: 400,
    // Quiet period after the last upload or delete before the Views counts are refetched.
    VIEWS_REFRESH_DELAY: 1000,
};

// Most ids one assign-media request may carry; RestController::MAX_ASSIGN_IDS must match.
export const ASSIGN_BATCH_SIZE = 1000;
