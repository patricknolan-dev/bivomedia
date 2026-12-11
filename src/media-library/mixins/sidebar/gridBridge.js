import { escapeHtml, listFilterParams, safeInt } from '../../utils.js';
import { DEFAULT_FOLDER_COLOR, TIMING } from '../../constants.js';
import { waitFor } from '@shared/waitFor.js';

/**
 * The bridge to WordPress's media grid: query stamping, re-querying,
 * selection and delete watching, and the breadcrumb and sort controls
 * injected into its toolbar.
 *
 * Sidebar (App.vue) mixin: data(), watchers and lifecycle hooks stay there.
 */
export default {
    methods: {
        // ── Media Filter Hook ──

        /**
         * Stamp the sidebar's filter and sort onto every attachments query.
         * Core's Query.sync looks up wp.media.ajax at call time, so wrapping
         * it catches every grid query.
         */
        setupMediaFilter() {
            if (typeof wp === 'undefined' || !wp.media || typeof wp.media.ajax !== 'function') return;
            if (wp.media.ajax._bivomediaStamped) return;

            const originalAjax = wp.media.ajax;
            const self = this;

            // WP strips unknown keys server-side, so PHP reads these back out
            // of $_REQUEST['query'] (see AttachmentQueryFilters::filterAttachmentQuery).
            const stampQuery = (query) => {
                if (!query) return;
                query.bivomedia_folder_id = self.activeFolderId;
                query.bivomedia_tag_id = self.activeTagId;
                // FileBird's default fbv=0 means "Uncategorized" and hides files
                // outside its folders; -1 is its "All Categories" value.
                query.fbv = -1;
                if (self.currentOrderby !== 'date') {
                    query.bivomedia_orderby = self.currentOrderby;
                }
                if (self.currentOrder !== 'DESC') {
                    query.bivomedia_order = self.currentOrder;
                }
            };

            // wp.ajax.send(action, options) or wp.ajax.send(options); core's
            // Query uses the second form.
            const stamped = function (action, options) {
                if (action === 'query-attachments') {
                    stampQuery(options?.data?.query);
                } else if (action && typeof action === 'object' && action.data?.action === 'query-attachments') {
                    stampQuery(action.data.query);
                }
                return originalAjax.apply(this, arguments);
            };
            stamped._bivomediaStamped = true;

            wp.media.ajax = stamped;
        },

        /**
         * Re-query the grid. Backbone refetches when a prop changes and the
         * wrapped wp.media.ajax stamps the real values, so the props only
         * have to differ from last time.
         */
        setGridFilter(props) {
            if (typeof wp === 'undefined' || !wp.media) return;

            const collection = this.findAttachmentsCollection();
            if (collection) {
                collection.props.set(props);
                return;
            }

            this.nudgeSearchInput();
        },

        // Fallback when the collection can't be found: toggling the search
        // field makes WP re-query.
        nudgeSearchInput() {
            const searchInput = document.querySelector('#media-search-input');
            if (!searchInput) return;

            const currentVal = searchInput.value;
            searchInput.value = currentVal + ' ';
            searchInput.dispatchEvent(new Event('input', { bubbles: true }));
            setTimeout(() => {
                searchInput.value = currentVal;
                searchInput.dispatchEvent(new Event('input', { bubbles: true }));
            }, TIMING.SEARCH_NUDGE_DELAY);
        },

        /**
         * Walk all known paths to find the WP Backbone Attachments collection.
         */
        findAttachmentsCollection() {
            // Grid page: wp.media.frame is a Manage frame.
            if (wp.media.frame) {
                try {
                    const state = wp.media.frame.state();
                    if (state) {
                        const library = state.get('library');
                        if (library && library.props) return library;
                    }
                } catch(e) {}

                try {
                    const content = wp.media.frame.content.get();
                    if (content) {
                        if (content.collection && content.collection.props) return content.collection;
                        if (content.options?.collection?.props) return content.options.collection;
                    }
                } catch(e) {}
            }

            if (wp.media.frames) {
                for (const key of Object.keys(wp.media.frames)) {
                    const frame = wp.media.frames[key];
                    if (!frame) continue;
                    try {
                        const state = frame.state();
                        if (state) {
                            const library = state.get('library');
                            if (library && library.props) return library;
                        }
                    } catch(e) {}
                    try {
                        const content = frame.content.get();
                        if (content?.collection?.props) return content.collection;
                    } catch(e) {}
                }
            }

            // The global shared collection.
            try {
                if (wp.media.Attachments && wp.media.Attachments.all && wp.media.Attachments.all.props) {
                    return wp.media.Attachments.all;
                }
            } catch(e) {}

            return null;
        },

        /**
         * Force WP media grid to fully reload from server.
         */
        reloadMediaGrid() {
            if (this.isListMode) {
                window.location.reload();
                return;
            }

            if (typeof wp === 'undefined' || !wp.media) return;

            const collection = this.findAttachmentsCollection();
            if (collection) {
                // Unset then reset to the same value: Backbone only re-queries on a change event.
                const current = collection.props.get('bivomedia_folder_id');
                collection.props.unset('bivomedia_folder_id', { silent: true });
                collection.props.set('bivomedia_folder_id', current ?? this.activeFolderId);
                return;
            }

            this.nudgeSearchInput();
        },

        /**
         * On a post-type screen opened on a folder, "Add New" starts the item
         * in that folder; PostFolderIntegration files it on its first save.
         */
        pointAddNewAtFolder() {
            const nonce = window.BivoMediaML?.newInFolderNonce;
            const folder = this.findFolderById(this.activeFolderId);
            if (!nonce || !folder || !this.canManageFolders) return;

            const param = listFilterParams(this.objectType).folder;
            document.querySelectorAll('.wrap a.page-title-action').forEach(link => {
                let url;
                try {
                    url = new URL(link.href, window.location.href);
                } catch {
                    return;
                }
                if (!url.pathname.endsWith('/post-new.php')) return;

                url.searchParams.set(param, folder.id);
                url.searchParams.set('bivomedia_nonce', nonce);
                link.href = url.toString();
                /* translators: %s: folder name */
                link.title = this.$t('Added to the "%s" folder when saved', folder.name);
            });
        },

        // ── Selection Watching ──

        setupSelectionWatch() {
            const self = this;

            const checkSelection = () => {
                if (self.isListMode) {
                    const checked = document.querySelectorAll('.wp-list-table tbody .check-column input:checked');
                    self.selectedMediaIds = Array.from(checked).map(cb => safeInt(cb.value)).filter(id => id > 0);
                } else {
                    const selected = document.querySelectorAll('.attachment.selected, .attachment[aria-checked="true"]');
                    self.selectedMediaIds = Array.from(selected).map(el => safeInt(el.getAttribute('data-id'))).filter(id => id > 0);
                }
            };

            // Coalesced to a frame: a bulk select flips hundreds of attributes
            // at once. The grid renders async, so the container is retried for.
            const findContainer = () => (this.isListMode
                ? document.querySelector('.wp-list-table')
                : (document.querySelector('.media-frame') || document.querySelector('.media-frame-content') || document.querySelector('.attachments')));

            let retries = 0;
            const observe = () => {
                const container = findContainer();
                if (!container) {
                    if (retries++ < TIMING.DRAG_OBSERVER_MAX_RETRIES) {
                        this._selectionRetryTimer = setTimeout(observe, TIMING.DRAG_OBSERVER_RETRY_INTERVAL);
                    }
                    return;
                }
                const recheck = this.coalesce(checkSelection);
                this.selectionObserver = new MutationObserver(recheck);
                this.selectionObserver.observe(container, {
                    attributes: true,
                    attributeFilter: ['class', 'aria-checked', 'checked'],
                    childList: true,
                    subtree: true,
                });
                // Ticking a list-table checkbox changes its property, not its
                // attribute, so the observer never hears it.
                if (this.isListMode) {
                    container.addEventListener('change', recheck);
                    this._selectionChangeTarget = container;
                    this._selectionChangeHandler = recheck;
                }
                checkSelection();
            };
            observe();
        },

        // Run `fn` at most once per animation frame, for per-node observer callbacks.
        coalesce(fn) {
            let pending = false;
            return () => {
                if (pending) return;
                pending = true;
                requestAnimationFrame(() => {
                    pending = false;
                    fn();
                });
            };
        },

        setupDeleteWatch() {
            const self = this;

            // WP deletes and trashes through jQuery.ajax. With MEDIA_TRASH on,
            // the grid trashes and restores via save-attachment (changes[status]).
            this._onAjaxComplete = function (event, jqXHR, settings) {
                if (!settings.data) return;
                const data = typeof settings.data === 'string' ? settings.data : '';
                const isTrashOrDelete = data.includes('action=delete-post') || data.includes('action=trash-post');
                const isStatusChange = data.includes('action=save-attachment') && data.includes('changes%5Bstatus%5D=');

                if (isTrashOrDelete || isStatusChange) {
                    self.scheduleFolderRefresh();
                    self.scheduleViewsRefresh();
                } else if (data.includes('action=save-attachment') && data.includes('changes%5Balt%5D=')) {
                    // Alt text edited in the attachment details: only the Missing alt text count moves.
                    self.scheduleViewsRefresh();
                }
            };
            jQuery(document).on('ajaxComplete', this._onAjaxComplete);
        },

        // Deletes come in bursts (one request per file in a bulk action);
        // refetch once per burst, not once per file.
        scheduleFolderRefresh() {
            clearTimeout(this._folderRefreshTimer);
            this._folderRefreshTimer = setTimeout(() => {
                this._folderRefreshTimer = null;
                this.refreshFolders();
            }, TIMING.DELETE_REFRESH_DELAY);
        },

        // ── Breadcrumb Injection ──

        async injectBreadcrumb() {
            // WP renders the toolbar asynchronously.
            this._breadcrumbWait = this.waitForNode(() => document.querySelector('.media-toolbar'));
            const toolbar = await this._breadcrumbWait;
            if (!toolbar || document.getElementById('bivomedia-breadcrumb-mount')) return;

            const breadcrumbEl = document.createElement('div');
            breadcrumbEl.id = 'bivomedia-breadcrumb-mount';
            toolbar.parentNode.insertBefore(breadcrumbEl, toolbar.nextSibling);
            this.updateBreadcrumb();
        },

        // waitFor() with the sidebar's DOM timings.
        waitForNode(probe) {
            return waitFor(probe, { interval: TIMING.DOM_RETRY_INTERVAL, maxAttempts: TIMING.DOM_MAX_RETRIES });
        },

        updateBreadcrumb() {
            const el = document.getElementById('bivomedia-breadcrumb-mount');
            if (!el) return;

            const crumbs = this.breadcrumbs;
            const folderCrumbs = crumbs.filter(c => c.id !== 0);

            let html = '<div class="bivomedia-ml-breadcrumb-bar"><ul>';

            if (this.activeFolderId === 0) {
                html += '<li class="bivomedia-ml-breadcrumb-home bivomedia-ml-breadcrumb-last" aria-current="page"><span class="dashicons dashicons-admin-home" aria-hidden="true"></span> <span>' + escapeHtml(this.allItemsLabel) + '</span></li>';
            } else {
                // href makes the crumbs reachable by Tab and Enter; the click
                // handler below cancels the navigation.
                html += '<li class="bivomedia-ml-breadcrumb-home"><a href="#" data-folder-id="0" aria-label="' + escapeHtml(this.allItemsLabel) + '"><span class="dashicons dashicons-admin-home" aria-hidden="true"></span></a></li>';

                folderCrumbs.forEach((crumb, i) => {
                    const isLast = i === folderCrumbs.length - 1;
                    if (isLast) {
                        html += `<li class="bivomedia-ml-breadcrumb-item bivomedia-ml-breadcrumb-last" aria-current="page"><span>${escapeHtml(crumb.name)}</span></li>`;
                    } else {
                        html += `<li class="bivomedia-ml-breadcrumb-item"><a href="#" data-folder-id="${safeInt(crumb.id)}"><span>${escapeHtml(crumb.name)}</span></a></li>`;
                    }
                });
            }

            html += '</ul></div>';

            const emptyPanel = this.emptyFolderPanelHtml();
            html += emptyPanel;
            document.body.classList.toggle('bivomedia-ml-folder-empty', emptyPanel !== '');
            el.innerHTML = html;

            el.querySelector('[data-bivomedia-upload]')?.addEventListener('click', () => {
                document.querySelector('.page-title-action')?.click();
            });

            el.querySelectorAll('[data-folder-id]').forEach(link => {
                link.addEventListener('click', (e) => {
                    e.preventDefault();
                    const folderId = safeInt(link.getAttribute('data-folder-id'));
                    this.selectFolder(folderId);
                });
            });
        },

        /**
         * Replaces WP's bare "No media items found." for a folder with no
         * files of its own, pointing at the subfolders that hold them.
         * Counts are direct items, so a parent of filled folders reads as 0.
         */
        emptyFolderPanelHtml() {
            if (this.activeFolderId <= 0) return '';
            const folder = this.findFolderById(this.activeFolderId);
            if (!folder || safeInt(folder.item_count) > 0) return '';

            const subtreeCount = (node) => (node.children || [])
                .reduce((sum, child) => sum + safeInt(child.item_count) + subtreeCount(child), 0);
            const children = folder.children || [];
            const nested = subtreeCount(folder);
            const name = escapeHtml(folder.name);

            let title;
            let text;
            let chips = '';
            if (nested > 0) {
                /* translators: %s: folder name */
                title = this.$t('“%s” has no files of its own', name);
                /* translators: %s: number of files */
                text = this.$_n('Its subfolders hold %s file. Open one to see it.', 'Its subfolders hold %s files. Open one to see them.', nested, this.$formatCount(nested));
                chips = '<div class="bivomedia-ml-folder-empty-chips">' + children.map(child => {
                    const count = safeInt(child.item_count) + subtreeCount(child);
                    return `<button type="button" class="bivomedia-ml-folder-empty-chip" data-folder-id="${safeInt(child.id)}">`
                        + `<span class="dashicons dashicons-category" style="color:${escapeHtml(child.color || DEFAULT_FOLDER_COLOR)}"></span>`
                        + `<span>${escapeHtml(child.name)}</span>`
                        + `<span class="bivomedia-ml-folder-empty-count">${count.toLocaleString()}</span></button>`;
                }).join('') + '</div>';
            } else {
                /* translators: %s: folder name */
                title = this.$t('“%s” is empty', name);
                text = children.length
                    ? this.$t('Its subfolders are empty too. Upload files here, or open All Media and drag files onto a folder in the sidebar.')
                    : this.$t('Upload files here, or open All Media and drag files onto this folder in the sidebar.');
            }

            const canUpload = !!document.querySelector('.page-title-action');
            const upload = canUpload
                ? `<button type="button" class="button bivomedia-ml-folder-empty-upload" data-bivomedia-upload><span class="dashicons dashicons-upload"></span>${escapeHtml(this.$t('Upload files'))}</button>`
                : '';

            return '<div class="bivomedia-ml-folder-empty-panel" role="status">'
                + `<p class="bivomedia-ml-folder-empty-title">${title}</p>`
                + `<p class="bivomedia-ml-folder-empty-text">${escapeHtml(text)}</p>`
                + chips + upload + '</div>';
        },

        // ── Sorting Toolbar Injection ──

        async injectSortingToolbar() {
            // WP builds this toolbar after we mount; a one-shot lookup would miss it.
            this._sortToolbarWait = this.waitForNode(() => document.querySelector('.media-toolbar-secondary'));
            const toolbar = await this._sortToolbarWait;
            if (!toolbar) return;

            // The grid can re-render its toolbar; don't stack duplicates.
            if (document.getElementById('bivomedia-sort-orderby')) return;

            const sortWrap = document.createElement('div');
            sortWrap.className = 'bivomedia-ml-sort-wrap';
            const options = this.sortOptions
                .map(option => `<option value="${escapeHtml(option.value)}">${escapeHtml(option.label)}</option>`)
                .join('');
            sortWrap.innerHTML = `
                <label class="bivomedia-ml-sort-label" for="bivomedia-sort-orderby">${escapeHtml(this.$t('Sort:'))}</label>
                <select class="bivomedia-ml-sort-select" id="bivomedia-sort-orderby">${options}</select>
                <button class="bivomedia-ml-sort-dir" id="bivomedia-sort-dir" title="${escapeHtml(this.$t('Toggle order'))}">
                    <span class="dashicons dashicons-arrow-down-alt2"></span>
                </button>
            `;
            toolbar.appendChild(sortWrap);

            const orderbySelect = document.getElementById('bivomedia-sort-orderby');
            const dirButton = document.getElementById('bivomedia-sort-dir');

            // Show the saved sort.
            orderbySelect.value = this.currentOrderby;
            dirButton.querySelector('.dashicons').className = this.currentOrder === 'DESC'
                ? 'dashicons dashicons-arrow-down-alt2'
                : 'dashicons dashicons-arrow-up-alt2';

            orderbySelect.addEventListener('change', () => {
                this.currentOrderby = orderbySelect.value;
                this.refreshMediaGrid();
            });

            dirButton.addEventListener('click', () => {
                this.currentOrder = this.currentOrder === 'DESC' ? 'ASC' : 'DESC';
                const icon = dirButton.querySelector('.dashicons');
                icon.className = this.currentOrder === 'DESC'
                    ? 'dashicons dashicons-arrow-down-alt2'
                    : 'dashicons dashicons-arrow-up-alt2';
                this.refreshMediaGrid();
            });

            // WP's first query runs before we can influence it, so a non-default
            // saved sort needs one re-query to match the control.
            if (this.currentOrderby !== 'date' || this.currentOrder !== 'DESC') {
                this.refreshMediaGrid();
            }
        },

        refreshMediaGrid() {
            if (typeof wp === 'undefined' || !wp.media) return;

            // Set the sort props, not the folder prop: the folder is unchanged,
            // so Backbone would see no change and skip the refetch.
            const collection = this.findAttachmentsCollection();
            if (collection) {
                this.applySortComparator(collection);
                collection.props.set({
                    bivomedia_orderby: this.currentOrderby,
                    bivomedia_order: this.currentOrder,
                });
                return;
            }

            this.nudgeSearchInput();
        },

        /**
         * WP re-sorts received models by the native `orderby` prop, which
         * would undo the server's order. Size and type get our own comparator
         * (core leaves a non-default one alone); native sorts set the prop.
         */
        applySortComparator(collection) {
            const CUSTOM = { filesize: 'filesizeInBytes', mimetype: 'mime' };
            const attr = CUSTOM[this.currentOrderby];

            if (!attr) {
                // Hand ordering back to core.
                if (collection.comparator && collection.comparator.bivomediaCustom) {
                    delete collection.comparator;
                }
                collection.props.set({ orderby: this.currentOrderby, order: this.currentOrder });
                return;
            }

            const order = this.currentOrder;
            const fallback = attr === 'mime' ? '' : 0;

            const comparator = (a, b) => {
                const av = a.get(attr) ?? fallback;
                const bv = b.get(attr) ?? fallback;
                if (av === bv) return 0;
                const asc = av < bv ? -1 : 1;
                return order === 'DESC' ? -asc : asc;
            };
            comparator.bivomediaCustom = true;

            collection.comparator = comparator;
            collection.sort();
        },
    },
};
