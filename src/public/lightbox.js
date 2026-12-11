/**
 * Gallery lightbox.
 *
 * The navigable set is collected when it opens, from the triggers belonging to
 * the same gallery that are not currently hidden — so with a tag filter applied,
 * prev/next walk only the images the visitor can actually see.
 */

const ICON_CLOSE = '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M6 6l12 12M18 6L6 18"/></svg>';
const ICON_PREV = '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M15 5l-7 7 7 7"/></svg>';
const ICON_NEXT = '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M9 5l7 7-7 7"/></svg>';

const state = {
    items: [],
    index: 0,
    lastFocused: null,
    scrollY: 0,
};

// Translated by GalleryService::addLightboxStrings(); English if missing.
const STRINGS = {
    viewer: 'Image viewer',
    close: 'Close',
    previous: 'Previous image',
    next: 'Next image',
    position: 'Image %1$s of %2$s',
    ...(window.BivoMediaLightbox || {}),
};

// Attribute-safe: these go into innerHTML.
const attr = (text) => String(text).replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;');

function build() {
    const el = document.createElement('div');

    el.className = 'bivomedia-lightbox';
    el.setAttribute('role', 'dialog');
    el.setAttribute('aria-modal', 'true');
    el.setAttribute('aria-label', STRINGS.viewer);
    el.innerHTML = [
        '<div class="bivomedia-lightbox__bar">',
        // The counter is for the eye; the status line says which image it is.
        '<p class="bivomedia-lightbox__counter" aria-hidden="true"></p>',
        '<p class="bivomedia-lightbox__status" role="status"></p>',
        `<button type="button" class="bivomedia-lightbox__close" aria-label="${attr(STRINGS.close)}">${ICON_CLOSE}</button>`,
        '</div>',
        '<figure class="bivomedia-lightbox__figure">',
        '<div class="bivomedia-lightbox__stage">',
        '<img class="bivomedia-lightbox__img" alt="">',
        // The arrows sit in a flex row rather than being individually
        // positioned: centring them by margin or transform means competing with
        // the resets that keep host CSS out, and the loser jumps on hover.
        '<div class="bivomedia-lightbox__navs">',
        `<button type="button" class="bivomedia-lightbox__nav bivomedia-lightbox__nav--prev" aria-label="${attr(STRINGS.previous)}">${ICON_PREV}</button>`,
        `<button type="button" class="bivomedia-lightbox__nav bivomedia-lightbox__nav--next" aria-label="${attr(STRINGS.next)}">${ICON_NEXT}</button>`,
        '</div>',
        '</div>',
        '<figcaption class="bivomedia-lightbox__caption"></figcaption>',
        '</figure>',
    ].join('');

    document.body.appendChild(el);

    el.addEventListener('click', (event) => {
        if (event.target.closest('.bivomedia-lightbox__close')) {
            close();
            return;
        }

        if (event.target.closest('.bivomedia-lightbox__nav--prev')) {
            step(-1);
            return;
        }

        if (event.target.closest('.bivomedia-lightbox__nav--next')) {
            step(1);
            return;
        }

        if (event.target.closest('.bivomedia-lightbox__caption')) {
            return;
        }

        // The <img> fills the whole stage, so hit-testing the element would
        // treat the empty margins beside a portrait image as "on the image".
        // Close unless the click landed on the pixels object-fit actually paints.
        if (!isOnImage(event)) {
            close();
        }
    });

    bindTouch(el);

    return el;
}

/**
 * Where `object-fit: scale-down` paints inside the element's box — it shrinks to
 * fit but never scales past 1, so the cap matters.
 */
function paintedRect(img) {
    const box = img.getBoundingClientRect();

    if (!img.naturalWidth || !img.naturalHeight) {
        return box;
    }

    const scale = Math.min(1, box.width / img.naturalWidth, box.height / img.naturalHeight);
    const width = img.naturalWidth * scale;
    const height = img.naturalHeight * scale;

    return {
        left: box.left + (box.width - width) / 2,
        top: box.top + (box.height - height) / 2,
        right: box.left + (box.width + width) / 2,
        bottom: box.top + (box.height + height) / 2,
    };
}

function isOnImage(event) {
    const img = document.querySelector('.bivomedia-lightbox__img');

    if (!img || !img.getAttribute('src')) {
        return false;
    }

    const rect = paintedRect(img);

    return event.clientX >= rect.left && event.clientX <= rect.right
        && event.clientY >= rect.top && event.clientY <= rect.bottom;
}

function lightbox() {
    return document.querySelector('.bivomedia-lightbox') || build();
}

function bindTouch(el) {
    let startX = 0;
    let startY = 0;

    el.addEventListener('touchstart', (event) => {
        startX = event.changedTouches[0].clientX;
        startY = event.changedTouches[0].clientY;
    }, { passive: true });

    el.addEventListener('touchend', (event) => {
        const dx = event.changedTouches[0].clientX - startX;
        const dy = event.changedTouches[0].clientY - startY;

        if (Math.abs(dx) > 45 && Math.abs(dx) > Math.abs(dy)) {
            step(dx < 0 ? 1 : -1);
        }
    }, { passive: true });
}

function show(index) {
    const el = lightbox();
    const total = state.items.length;

    state.index = (index + total) % total;

    const trigger = state.items[state.index];
    const img = el.querySelector('.bivomedia-lightbox__img');
    const caption = el.querySelector('.bivomedia-lightbox__caption');
    const counter = el.querySelector('.bivomedia-lightbox__counter');
    const status = el.querySelector('.bivomedia-lightbox__status');
    const title = trigger.dataset.title || '';
    // Only a real caption shows; a title is often just the file name.
    const text = trigger.dataset.caption || '';
    // The same alt text as the grid image, so the viewer never falls back to
    // a file name the grid had already improved on.
    const alt = trigger.dataset.alt ?? trigger.querySelector('img')?.getAttribute('alt') ?? title;

    img.classList.remove('is-loaded');
    img.src = trigger.href;
    img.alt = alt;

    if (img.complete) {
        img.classList.add('is-loaded');
    }

    caption.textContent = text;
    caption.hidden = !text;

    counter.textContent = total > 1 ? `${state.index + 1} / ${total}` : '';
    const position = STRINGS.position.replace('%1$s', state.index + 1).replace('%2$s', total);
    status.textContent = total > 1 ? `${position}${alt ? `: ${alt}` : ''}` : alt;
    el.classList.toggle('has-nav', total > 1);

    // Warm the neighbours so stepping through feels instant.
    if (total > 1) {
        [-1, 1].forEach((offset) => {
            const next = state.items[(state.index + offset + total) % total];
            if (next) {
                new Image().src = next.href;
            }
        });
    }
}

function step(delta) {
    if (state.items.length > 1) {
        show(state.index + delta);
    }
}

function open(trigger) {
    const el = lightbox();
    const gallery = trigger.dataset.gallery;

    const all = gallery
        ? Array.from(document.querySelectorAll(`.bivomedia-lightbox-trigger[data-gallery="${CSS.escape(gallery)}"]`))
        : [trigger];

    // Filtered-out items are hidden on their <figure>; they are not navigable.
    state.items = all.filter((item) => !item.closest('[hidden]'));

    if (!state.items.includes(trigger)) {
        state.items = [trigger];
    }

    state.lastFocused = trigger;
    state.scrollY = window.scrollY;

    show(state.items.indexOf(trigger));

    el.classList.add('is-open');
    document.body.classList.add('bivomedia-lightbox-open');
    el.querySelector('.bivomedia-lightbox__close').focus();
}

function close() {
    const el = lightbox();

    el.classList.remove('is-open');
    el.querySelector('.bivomedia-lightbox__img').removeAttribute('src');
    document.body.classList.remove('bivomedia-lightbox-open');

    if (state.lastFocused) {
        state.lastFocused.focus({ preventScroll: true });
        window.scrollTo({ top: state.scrollY, behavior: 'instant' });
        state.lastFocused = null;
    }
}

function isOpen() {
    const el = document.querySelector('.bivomedia-lightbox');
    return !!el && el.classList.contains('is-open');
}

document.addEventListener('click', (event) => {
    const trigger = event.target.closest('.bivomedia-lightbox-trigger');

    // A modified click opens the image in a new tab or window, as any link.
    if (trigger && event.button === 0 && !event.metaKey && !event.ctrlKey && !event.shiftKey && !event.altKey) {
        event.preventDefault();
        open(trigger);
    }
});

document.addEventListener('load', (event) => {
    if (event.target.classList && event.target.classList.contains('bivomedia-lightbox__img')) {
        event.target.classList.add('is-loaded');
    }
}, true);

document.addEventListener('keydown', (event) => {
    if (!isOpen()) {
        return;
    }

    if (event.key === 'Escape') {
        close();
        return;
    }

    // Previous sits on the inline start, so the arrow keys follow the page direction.
    if (event.key === 'ArrowLeft' || event.key === 'ArrowRight') {
        event.preventDefault();
        const forward = event.key === (getComputedStyle(document.querySelector('.bivomedia-lightbox')).direction === 'rtl' ? 'ArrowLeft' : 'ArrowRight');
        step(forward ? 1 : -1);
        return;
    }

    if (event.key !== 'Tab') {
        return;
    }

    // Keep focus inside the dialog while it is modal.
    const focusable = Array.from(
        document.querySelectorAll('.bivomedia-lightbox button:not([hidden])')
    ).filter((node) => node.offsetParent !== null);

    if (!focusable.length) {
        return;
    }

    const first = focusable[0];
    const last = focusable[focusable.length - 1];

    if (event.shiftKey && document.activeElement === first) {
        event.preventDefault();
        last.focus();
    } else if (!event.shiftKey && document.activeElement === last) {
        event.preventDefault();
        first.focus();
    }
});
