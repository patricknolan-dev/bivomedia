/**
 * Gallery category filters.
 *
 * Each item carries `data-bivomedia-tags` (the tags assigned to it); the bar toggles
 * visibility client-side, so there is no request per tab. Items are visible by
 * default — filtering only ever hides, never reveals, so the gallery still
 * renders in full if this script never runs.
 */

const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)');

function itemsOf(grid) {
    return Array.from(grid.querySelectorAll('.bivomedia-gallery__item'));
}

function apply(bar, grid, filter) {
    const items = itemsOf(grid);
    let shown = 0;

    items.forEach((item) => {
        const tags = (item.dataset.bivomediaTags || '').split(' ').filter(Boolean);
        const match = filter === 'all' || tags.includes(filter);
        const wasHidden = item.hidden;

        item.hidden = !match;
        item.classList.remove('is-entering');

        if (match) {
            shown += 1;

            if (wasHidden && !reduceMotion.matches) {
                // Restart the entrance on items returning to the grid.
                void item.offsetWidth;
                item.classList.add('is-entering');
            }
        }
    });

    bar.querySelectorAll('[data-bivomedia-filter]').forEach((button) => {
        const active = button.dataset.bivomediaFilter === filter;
        button.classList.toggle('is-active', active);
        button.setAttribute('aria-pressed', active ? 'true' : 'false');
    });

    const wrap = bar.closest('.bivomedia-gallery-wrap');
    const empty = wrap && wrap.querySelector('.bivomedia-gallery__empty');
    const status = wrap && wrap.querySelector('.bivomedia-gallery__status');

    if (empty) {
        empty.hidden = shown > 0;
    }

    if (status) {
        // Rendered per tab, translated and pluralised, by the gallery template.
        const active = bar.querySelector('.is-active');
        status.textContent = (active && active.dataset.bivomediaStatus) || '';
    }
}

function init(bar) {
    if (bar.dataset.bivomediaReady) {
        return;
    }

    const grid = document.getElementById(bar.dataset.bivomediaFilters);

    if (!grid) {
        return;
    }

    bar.dataset.bivomediaReady = '1';

    bar.addEventListener('click', (event) => {
        const button = event.target.closest('[data-bivomedia-filter]');

        if (button && bar.contains(button)) {
            apply(bar, grid, button.dataset.bivomediaFilter);
        }
    });
}

function initAll() {
    document.querySelectorAll('.bivomedia-gallery-filters[data-bivomedia-filters]').forEach(init);
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initAll);
} else {
    initAll();
}
