/**
 * Makes WP's attachment elements (Media Library grid and list, media modal
 * grid) draggable onto folders. The drag carries { ids } as text/plain and
 * hides WP's upload overlay, which would otherwise swallow the events.
 */

import { $_n } from '../shared/i18n.js';
import { formatCount } from '../shared/format.js';

/**
 * The ids a drag carries: the whole selection when the dragged item is
 * part of a multi-select, otherwise just that item.
 *
 * @param {string}   draggedId
 * @param {NodeList} selectedEls
 * @param {Function} idOf        Element → id string.
 * @returns {string[]}
 */
export function dragSelection(draggedId, selectedEls, idOf) {
    if (selectedEls.length <= 1) return [draggedId];

    const ids = Array.from(selectedEls).map(idOf).filter(Boolean);
    if (!ids.includes(draggedId)) ids.push(draggedId);
    return ids;
}

/**
 * Put the ids on the drag, hide WP's upload overlay, draw the badge.
 *
 * @param {DragEvent}         event
 * @param {string[]}          ids
 * @param {HTMLImageElement|null} thumb
 */
export function startInternalDrag(event, ids, thumb) {
    event.dataTransfer.setData('text/plain', JSON.stringify({ ids }));
    event.dataTransfer.effectAllowed = 'move';
    document.body.classList.add('bivomedia-ml-internal-drag');

    const badge = document.createElement('div');
    badge.className = 'bivomedia-drag-badge';
    // Also set inline for screens whose bundle lacks the stylesheet.
    badge.style.cssText = 'position:fixed;top:-9999px;left:-9999px';

    if (thumb) {
        const img = document.createElement('img');
        img.src = thumb.src;
        img.className = 'bivomedia-drag-badge-thumb';
        badge.appendChild(img);
    }

    const icon = document.createElement('span');
    icon.className = 'dashicons dashicons-format-image bivomedia-drag-badge-icon';
    badge.appendChild(icon);

    const label = document.createElement('span');
    label.className = 'bivomedia-drag-badge-label';
    /* translators: %s: number of files being dragged */
    label.textContent = $_n('Move %s file', 'Move %s files', ids.length, formatCount(ids.length));
    badge.appendChild(label);

    document.body.appendChild(badge);
    if (typeof event.dataTransfer.setDragImage === 'function') {
        event.dataTransfer.setDragImage(badge, 30, 20);
    }
    setTimeout(() => badge.remove(), 0);
}

/**
 * End any drag that started in the plugin. A drag released where it is
 * refused sends no dragleave or drop, so WP's upload overlay would stay
 * open; tell each drop zone the drag has left.
 */
export function endInternalDrag() {
    document.body.classList.remove('bivomedia-ml-internal-drag');
    document.querySelectorAll('.supports-drag-drop').forEach((zone) => {
        zone.dispatchEvent(new Event('dragleave', { bubbles: false }));
    });
}

/**
 * Wire every element in `elements` that is not yet a drag source.
 *
 * @param {Iterable<Element>} elements
 * @param {Object}   options
 * @param {string}   options.marker      Attribute set on wired elements, so a re-run skips them.
 * @param {Function} options.selectedEls () → the currently selected elements.
 * @param {Function} [options.thumbOf]   (el, ids) → <img> for the badge.
 * @param {Function} [options.onStart]   (el) after the drag starts.
 * @param {Function} [options.onEnd]     (el) when it ends.
 */
export function makeDraggable(elements, { marker, selectedEls, thumbOf = () => null, onStart = () => {}, onEnd = () => {} }) {
    for (const el of elements) {
        if (el.hasAttribute(marker)) continue;
        el.setAttribute(marker, 'true');
        el.setAttribute('draggable', 'true');

        el.addEventListener('dragstart', (event) => {
            const id = el.getAttribute('data-id');
            if (!id) return;

            const ids = dragSelection(id, selectedEls(), (s) => s.getAttribute('data-id'));
            startInternalDrag(event, ids, thumbOf(el, ids));
            onStart(el);
        });

        el.addEventListener('dragend', () => {
            endInternalDrag();
            onEnd(el);
        });
    }
}
