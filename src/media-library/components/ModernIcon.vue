<template>
    <svg
        class="bivomedia-icon"
        viewBox="0 0 24 24"
        fill="none"
        stroke="currentColor"
        stroke-width="2"
        stroke-linecap="round"
        stroke-linejoin="round"
        aria-hidden="true"
        focusable="false"
        v-html="iconPath"
    ></svg>
</template>

<script>
const ICONS = {
    // BivoMedia mark: a b whose bowl is a picture frame. Filled, not stroked,
    // and drawn on a 20 grid centred in the 24 box; same path as the WP menu
    // icon (Core/Menu.php) and the admin header.
    brand: '<g transform="translate(2 2)"><path fill="currentColor" stroke="none" fill-rule="evenodd" d="M4.5 1.5A1.5 1.5 0 0 1 6 3v4h7.5A3.5 3.5 0 0 1 17 10.5v4a3.5 3.5 0 0 1-3.5 3.5h-9A1.5 1.5 0 0 1 3 16.5V3a1.5 1.5 0 0 1 1.5-1.5ZM6 15.6h8.6l-2.7-3.5-1.6 1.9-1.9-2.6ZM12.3 10.2a1.15 1.15 0 1 0 2.3 0a1.15 1.15 0 1 0-2.3 0Z"></path></g>',
    sidebar: '<rect x="3" y="5" width="18" height="14" rx="3"></rect><path d="M9 5v14"></path>',
    search: '<circle cx="11" cy="11" r="7"></circle><path d="m20 20-3.5-3.5"></path>',
    plus: '<path d="M12 5v14"></path><path d="M5 12h14"></path>',
    more: '<circle cx="5" cy="12" r="1.5"></circle><circle cx="12" cy="12" r="1.5"></circle><circle cx="19" cy="12" r="1.5"></circle>',
    expand: '<path d="M8 3H3v5"></path><path d="M3 3l7 7"></path><path d="M16 21h5v-5"></path><path d="M21 21l-7-7"></path>',
    collapse: '<path d="M10 3v7H3"></path><path d="M3 10l7-7"></path><path d="M14 21v-7h7"></path><path d="M21 14l-7 7"></path>',
    refresh: '<path d="M20 6v5h-5"></path><path d="M4 18v-5h5"></path><path d="M18.5 9A7 7 0 0 0 6.4 6.4L4 8.8"></path><path d="M5.5 15A7 7 0 0 0 17.6 17.6L20 15.2"></path>',
    edit: '<path d="M12 20h9"></path><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"></path>',
    copy: '<rect x="8" y="8" width="12" height="12" rx="2"></rect><path d="M16 8V6a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h2"></path>',
    share: '<circle cx="18" cy="5" r="3"></circle><circle cx="6" cy="12" r="3"></circle><circle cx="18" cy="19" r="3"></circle><path d="m8.6 10.5 6.8-4"></path><path d="m8.6 13.5 6.8 4"></path>',
    lock: '<rect x="5" y="10" width="14" height="10" rx="2"></rect><path d="M8 10V7a4 4 0 0 1 8 0v3"></path>',
    unlock: '<rect x="5" y="10" width="14" height="10" rx="2"></rect><path d="M8 10V7a4 4 0 0 1 7.4-2.2"></path>',
    move: '<path d="M12 2v20"></path><path d="m8 6 4-4 4 4"></path><path d="m8 18 4 4 4-4"></path><path d="M2 12h20"></path><path d="m6 8-4 4 4 4"></path><path d="m18 8 4 4-4 4"></path>',
    download: '<path d="M12 3v12"></path><path d="m7 10 5 5 5-5"></path><path d="M5 21h14"></path>',
    trash: '<path d="M3 6h18"></path><path d="M8 6V4h8v2"></path><path d="M6 6l1 15h10l1-15"></path><path d="M10 11v6"></path><path d="M14 11v6"></path>',
    close: '<path d="M18 6 6 18"></path><path d="m6 6 12 12"></path>',
    loader: '<path d="M21 12a9 9 0 1 1-3-6.7"></path>',
    sort: '<path d="M7 4v16"></path><path d="m4 7 3-3 3 3"></path><path d="M17 20V4"></path><path d="m14 17 3 3 3-3"></path>',
    sortAlpha: '<path d="M4 19h7"></path><path d="M4 5h7"></path><path d="M4 12h4"></path><path d="M17 5v14"></path><path d="m14 16 3 3 3-3"></path>',
    clock: '<circle cx="12" cy="12" r="9"></circle><path d="M12 7v5l3 2"></path>',
    mediaCount: '<rect x="4" y="5" width="16" height="14" rx="3"></rect><path d="M8 13l2.2-2.2 2.8 3.2 2-2.2L20 17"></path><circle cx="9" cy="9" r="1"></circle>',
    info: '<circle cx="12" cy="12" r="9"></circle><path d="M12 11v5"></path><path d="M12 8h.01"></path>',
    check: '<path d="m5 12 4 4L19 6"></path>',
    chevronRight: '<path d="m9 18 6-6-6-6"></path>',
    chevronLeft: '<path d="m15 18-6-6 6-6"></path>',
    // Disclosure for the vertically-stacked sidebar groups. A left/right caret
    // would be wrong here and would point the wrong way in RTL.
    chevronDown: '<path d="m6 9 6 6 6-6"></path>',
    images: '<rect x="3" y="5" width="18" height="14" rx="3"></rect><circle cx="8.5" cy="10.5" r="1.5"></circle><path d="m21 15-4.5-4.5L7 19"></path>',
    inbox: '<path d="M4 4h16v12H4z"></path><path d="M4 16l4-5h8l4 5"></path><path d="M9 16h6"></path>',
    folder: '<path d="M3 7.5A2.5 2.5 0 0 1 5.5 5H10l2 2h6.5A2.5 2.5 0 0 1 21 9.5v7A2.5 2.5 0 0 1 18.5 19h-13A2.5 2.5 0 0 1 3 16.5z"></path>',
    folderOpen: '<path d="M3 8.5A2.5 2.5 0 0 1 5.5 6H10l2 2h6.5A2.5 2.5 0 0 1 21 10.5"></path><path d="M3 10h18l-2.1 7.2A2.5 2.5 0 0 1 16.5 19h-11A2.5 2.5 0 0 1 3 16.5z"></path>',
    emptyFolder: '<path d="M3 8.5A2.5 2.5 0 0 1 5.5 6H10l2 2h6.5A2.5 2.5 0 0 1 21 10.5v6A2.5 2.5 0 0 1 18.5 19h-13A2.5 2.5 0 0 1 3 16.5z"></path><path d="M9 13h6"></path>',
    tag: '<path d="M12.586 2.586A2 2 0 0 0 11.172 2H4a2 2 0 0 0-2 2v7.172a2 2 0 0 0 .586 1.414l8.704 8.704a2.426 2.426 0 0 0 3.42 0l6.58-6.58a2.426 2.426 0 0 0 0-3.42Z"></path><circle cx="7.5" cy="7.5" r="1.5"></circle>',
    sparkles: '<path d="M12 3l1.9 4.6L18.5 9.5l-4.6 1.9L12 16l-1.9-4.6L5.5 9.5l4.6-1.9L12 3Z"></path><path d="M18 14l.9 2.1 2.1.9-2.1.9L18 20l-.9-2.1-2.1-.9 2.1-.9L18 14Z"></path>',
    // A funnel: a smart folder is a saved query, not a container.
    filter: '<path d="M4 5h16l-6.2 7.3v5.2l-3.6 1.8v-7L4 5Z"></path>',
};

export default {
    name: 'ModernIcon',

    props: {
        name: { type: String, required: true },
    },

    computed: {
        iconPath() {
            return ICONS[this.name] || ICONS.folder;
        },
    },
};
</script>
