import { safeInt } from '../media-library/utils.js';
import { DEFAULT_FOLDER_COLOR, STORAGE_KEYS } from '../media-library/constants.js';
import { flattenTree } from './folderTree.js';
import { $t } from './i18n.js';

export const QUICK_SWITCH_RECENTS_KEY = STORAGE_KEYS.RECENT_FOLDERS;
export const QUICK_SWITCH_MAX_RECENTS = 8;

export function buildFolderQuickSwitchItems(folders) {
    return flattenTree(Array.isArray(folders) ? folders : [], (folder, depth, parents) => {
        const pathNames = parents.map(parent => parent.name);
        return {
            id: safeInt(folder.id),
            name: folder.name,
            color: folder.color || DEFAULT_FOLDER_COLOR,
            parentIds: parents.map(parent => safeInt(parent.id)),
            pathNames,
            pathLabel: pathNames.length ? pathNames.join(' / ') : $t('Root'),
            searchText: `${folder.name} ${pathNames.join(' ')}`.toLowerCase(),
        };
    });
}

// Storage is resolved inside the try: reading window.localStorage itself
// throws where site data is blocked.
export function loadRecentFolderIds(storage = null) {
    try {
        const raw = (storage || window.localStorage).getItem(QUICK_SWITCH_RECENTS_KEY);
        const parsed = JSON.parse(raw || '[]');
        return Array.isArray(parsed) ? parsed.map(id => safeInt(id)).filter(id => id > 0) : [];
    } catch {
        return [];
    }
}

export function saveRecentFolderIds(ids, storage = null) {
    try {
        (storage || window.localStorage).setItem(
            QUICK_SWITCH_RECENTS_KEY,
            JSON.stringify(ids.map(id => safeInt(id)).filter(id => id > 0).slice(0, QUICK_SWITCH_MAX_RECENTS))
        );
    } catch {
        // Ignore storage failures.
    }
}

export function pushRecentFolderId(folderId, currentIds = []) {
    const id = safeInt(folderId);
    if (id <= 0) return currentIds.slice(0, QUICK_SWITCH_MAX_RECENTS);

    return [id]
        .concat(currentIds.filter(existingId => safeInt(existingId) !== id))
        .slice(0, QUICK_SWITCH_MAX_RECENTS);
}

export function getAvailableColorFilters(items) {
    const seen = new Set();
    return items.reduce((filters, item) => {
        const color = item.color || DEFAULT_FOLDER_COLOR;
        if (!seen.has(color)) {
            seen.add(color);
            filters.push(color);
        }
        return filters;
    }, []);
}
