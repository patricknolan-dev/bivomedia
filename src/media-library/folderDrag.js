/**
 * State of a folder being dragged within the sidebar tree. Browsers hide drag
 * data until the drop, so drop targets read it from here.
 */

import { reactive } from 'vue';
import { flattenTree } from '../shared/folderTree.js';
import { endInternalDrag } from './dragSource.js';

/** Marks the drag as a folder move rather than files (which carry text/plain ids). */
export const FOLDER_DRAG_TYPE = 'application/x-bivomedia-folder';

export const folderDrag = reactive({
    id: 0,
    parentId: 0,
    // The folder and its subfolders: none of them can become its parent.
    blocked: new Set(),
});

/**
 * @param {DragEvent} event
 * @param {Object}    folder Tree node, with its children.
 */
export function startFolderDrag(event, folder) {
    folderDrag.id = parseInt(folder.id, 10) || 0;
    folderDrag.parentId = parseInt(folder.parent_id, 10) || 0;
    folderDrag.blocked = new Set(flattenTree([folder], (node) => parseInt(node.id, 10)));

    event.dataTransfer.setData(FOLDER_DRAG_TYPE, String(folderDrag.id));
    event.dataTransfer.effectAllowed = 'move';
    // Keeps WP's "Drop files to upload" overlay from swallowing the drag.
    document.body.classList.add('bivomedia-ml-internal-drag');
}

export function endFolderDrag() {
    folderDrag.id = 0;
    folderDrag.parentId = 0;
    folderDrag.blocked = new Set();
    endInternalDrag();
}

export function isFolderDrag() {
    return folderDrag.id > 0;
}

/**
 * Whether the dragged folder may be dropped on a row: not on itself or a
 * subfolder, and not where it already is. 0 is the top level.
 *
 * @param {number|string} targetId
 */
export function canDropFolderOn(targetId) {
    const id = parseInt(targetId, 10) || 0;
    if (!isFolderDrag() || id < 0) return false;

    return id !== folderDrag.parentId && !folderDrag.blocked.has(id);
}
