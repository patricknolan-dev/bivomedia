import { isRtl, safeInt } from '../../utils.js';
import { STORAGE_KEYS, SIDEBAR, TIMING } from '../../constants.js';

/**
 * Sidebar layout: resize / collapse / mobile, and the floating and
 * context menus.
 *
 * Sidebar (App.vue) mixin: data(), watchers and lifecycle hooks stay there.
 */
export default {
    computed: {
        isCollapsed() {
            return this.sidebarWidth === 0;
        },

        sidebarMinWidth: () => SIDEBAR.MIN_WIDTH,
        sidebarMaxWidth: () => SIDEBAR.MAX_WIDTH,

        sidebarStyle() {
            if (this.isMobile) {
                return {};
            }

            return {
                width: this.isCollapsed ? '0px' : this.sidebarWidth + 'px',
            };
        },
    },

    methods: {
        // ── Sidebar Resize & Toggle ──

        toggleSidebar() {
            if (this.isMobile) {
                this.mobileSidebarOpen = !this.mobileSidebarOpen;
                this.applySidebarWidth();
                return;
            }

            if (this.isCollapsed) {
                let restoreWidth = SIDEBAR.DEFAULT_WIDTH;
                try {
                    const saved = localStorage.getItem(STORAGE_KEYS.SIDEBAR_OPEN_WIDTH);
                    if (saved) restoreWidth = safeInt(saved, SIDEBAR.DEFAULT_WIDTH);
                } catch { /* ignore */ }
                this.sidebarWidth = restoreWidth;
            } else {
                try {
                    localStorage.setItem(STORAGE_KEYS.SIDEBAR_OPEN_WIDTH, String(this.sidebarWidth));
                } catch { /* ignore */ }
                this.sidebarWidth = 0;
            }
            this.saveSidebarWidth();
            this.applySidebarWidth();
        },

        clampSidebarWidth(width) {
            return Math.max(SIDEBAR.MIN_WIDTH, Math.min(SIDEBAR.MAX_WIDTH, Math.round(width)));
        },

        /**
         * Width straight to the DOM: re-rendering the large tree every frame
         * of a drag makes the divider lag. The reactive width lands on release.
         */
        paintSidebarWidth(width) {
            document.documentElement.style.setProperty('--bivomedia-ml-sidebar-width', width + 'px');
            const sidebar = document.getElementById('bivomedia-ml-sidebar');
            if (sidebar) sidebar.style.width = width + 'px';
        },

        /**
         * The width follows start width + pointer delta, not absolute x, so
         * the handle stays under the cursor wherever it was grabbed.
         */
        onResizeStart(e) {
            if (this.isCollapsed || (e.button !== undefined && e.button !== 0)) return;
            // preventDefault() and pointer capture suppress the click, so
            // onResizeEnd decides whether a grip press was one.
            this._gripPress = !!e.target?.closest?.('.bivomedia-ml-resize-grip');
            e.preventDefault();
            this.isResizing = true;
            this._startX = e.clientX;
            this._startWidth = this.sidebarWidth;
            this._pendingWidth = this.sidebarWidth;
            this._dragMoved = false;
            // Capture keeps the drag alive over iframes and past the window edge.
            if (e.pointerId !== undefined) {
                try { e.currentTarget.setPointerCapture?.(e.pointerId); } catch { /* not captured; the document listeners still track it */ }
            }
            document.body.classList.add('bivomedia-ml-resizing');
            document.addEventListener('pointermove', this.onResizeMove);
            document.addEventListener('pointerup', this.onResizeEnd);
            document.addEventListener('pointercancel', this.onResizeEnd);
        },

        // A pointermove can fire several times between paints and every write
        // reflows the whole admin page, so the width lands once per frame.
        onResizeMove(e) {
            if (!this.isResizing) return;
            const travelled = Math.abs(e.clientX - this._startX);
            if (travelled > SIDEBAR.DRAG_SLOP) this._dragMoved = true;
            // The sidebar grows toward the inline end: rightwards, or leftwards in RTL.
            const delta = (e.clientX - this._startX) * (isRtl() ? -1 : 1);
            this._pendingWidth = this.clampSidebarWidth(this._startWidth + delta);
            if (this._resizeFrame) return;
            this._resizeFrame = requestAnimationFrame(() => {
                this._resizeFrame = 0;
                if (!this.isResizing) return;
                this.paintSidebarWidth(this._pendingWidth);
            });
        },

        onResizeEnd() {
            if (!this.isResizing) return;
            this.isResizing = false;
            if (this._resizeFrame) {
                cancelAnimationFrame(this._resizeFrame);
                this._resizeFrame = 0;
            }
            document.body.classList.remove('bivomedia-ml-resizing');
            document.removeEventListener('pointermove', this.onResizeMove);
            document.removeEventListener('pointerup', this.onResizeEnd);
            document.removeEventListener('pointercancel', this.onResizeEnd);

            const gripped = this._gripPress;
            this._gripPress = false;

            // A press that never travelled is a click: on the grip it collapses,
            // elsewhere it does nothing.
            if (!this._dragMoved) {
                this.sidebarWidth = this._startWidth;
                this.applySidebarWidth();
                if (gripped) {
                    // The compatibility click, if the browser sends one, lands
                    // within a few ms of here and must not undo this.
                    this._gripToggledAt = Date.now();
                    this.toggleSidebar();
                }
                return;
            }

            // The last move may not have had a frame yet.
            this.sidebarWidth = this.clampSidebarWidth(this._pendingWidth);
            this.applySidebarWidth();
            this.saveSidebarWidth();
            window.dispatchEvent(new Event('resize'));
        },

        // The separator is focusable, so the sidebar resizes without a pointer.
        onResizeKey(e) {
            if (this.isCollapsed) return;
            const step = e.shiftKey ? SIDEBAR.KEY_STEP_LARGE : SIDEBAR.KEY_STEP;
            let width = this.sidebarWidth;

            const grow = isRtl() ? 'ArrowLeft' : 'ArrowRight';
            const shrink = isRtl() ? 'ArrowRight' : 'ArrowLeft';

            if (e.key === shrink) width -= step;
            else if (e.key === grow) width += step;
            else if (e.key === 'Home') width = SIDEBAR.MIN_WIDTH;
            else if (e.key === 'End') width = SIDEBAR.MAX_WIDTH;
            else return;

            e.preventDefault();
            this.commitSidebarWidth(width);
        },

        /**
         * Enter/Space on the grip, or a pointer click in browsers that still
         * send one. A click right behind onResizeEnd's toggle is ignored.
         */
        onGripClick() {
            if (Date.now() - (this._gripToggledAt || 0) < TIMING.GRIP_CLICK_GRACE) {
                this._gripToggledAt = 0;
                return;
            }
            if (this._dragMoved) {
                this._dragMoved = false;
                return;
            }
            this.toggleSidebar();
        },

        resetSidebarWidth() {
            if (this.isCollapsed) return;
            this.commitSidebarWidth(SIDEBAR.DEFAULT_WIDTH);
        },

        commitSidebarWidth(width) {
            this.sidebarWidth = this.clampSidebarWidth(width);
            this.applySidebarWidth();
            this.saveSidebarWidth();
            window.dispatchEvent(new Event('resize'));
        },

        saveSidebarWidth() {
            try {
                localStorage.setItem(STORAGE_KEYS.SIDEBAR_WIDTH, String(this.sidebarWidth));
                if (this.sidebarWidth > 0) {
                    localStorage.setItem(STORAGE_KEYS.SIDEBAR_OPEN_WIDTH, String(this.sidebarWidth));
                }
            } catch { /* ignore */ }
        },

        applySidebarWidth() {
            const sidebar = document.getElementById('bivomedia-ml-sidebar');
            const reservedWidth = this.isMobile || this.isCollapsed ? 0 : this.sidebarWidth;
            // CSS reserves this width on #wpcontent, so notices reflow too.
            document.documentElement.style.setProperty('--bivomedia-ml-sidebar-width', reservedWidth + 'px');
            if (sidebar) {
                sidebar.style.width = this.isMobile ? '' : (this.isCollapsed ? '0px' : this.sidebarWidth + 'px');
                sidebar.classList.toggle('bivomedia-ml-mobile-open', this.isMobile && this.mobileSidebarOpen);
            }
            document.body.classList.toggle('bivomedia-ml-mobile-sidebar-open', this.isMobile && this.mobileSidebarOpen);
            document.body.classList.toggle('bivomedia-ml-sidebar-docked', reservedWidth > 0);
        },

        updateResponsiveState() {
            const isMobile = window.matchMedia('(max-width: 960px)').matches;
            if (this.isMobile !== isMobile) {
                this.isMobile = isMobile;
                this.mobileSidebarOpen = !isMobile;
            }
            document.body.classList.toggle('bivomedia-ml-mobile', isMobile);
            this.applySidebarWidth();
        },

        openMobileSidebar() {
            this.mobileSidebarOpen = true;
            this.applySidebarWidth();
        },

        closeMobileSidebar() {
            this.mobileSidebarOpen = false;
            this.applySidebarWidth();
        },

        // ── Context Menu ──

        showContextMenu({ event, folder }) {
            event.preventDefault();

            // Enter on the actions button, or the menu key, has no pointer
            // position: open beside the control instead of the screen corner.
            const opener = event.target instanceof Element ? event.target.closest('button, [role="treeitem"]') : null;
            let x = event.clientX;
            let y = event.clientY;

            if (!x && !y && opener) {
                const rect = opener.getBoundingClientRect();
                x = isRtl() ? rect.right : rect.left;
                y = rect.bottom;
            }

            this._contextMenuOpener = opener;
            this.contextMenu = { visible: true, x, y, folder };
        },

        closeContextMenu() {
            this.contextMenu.visible = false;
            this.contextMenu.folder = null;

            // Back to what opened the menu, unless focus has gone elsewhere. A
            // dialog the action opens focuses itself after this.
            const opener = this._contextMenuOpener;
            const active = document.activeElement;
            this._contextMenuOpener = null;

            if (opener?.isConnected && (!active || active === document.body || active.closest('.bivomedia-ml-context-menu'))) {
                opener.focus();
            }
        },

        // Also a resize listener, so the argument may be an Event.
        closeFloatingMenus({ returnFocus = false } = {}) {
            const trigger = this.menuTriggerEl;
            this.showSidebarMenu = false;
            this.showSortMenu = false;
            this.menuTriggerEl = null;
            document.removeEventListener('scroll', this.repositionAnchoredMenu, true);
            if (returnFocus === true) {
                trigger?.focus();
            }
        },

        anchoredMenuItems() {
            const menu = this.showSortMenu ? this.$refs.sortMenu : this.$refs.sidebarMenu;
            return Array.from(menu?.querySelectorAll('[role^="menuitem"]') || []);
        },

        // Menu-button keys. Escape is the sidebar's own shortcut.
        onAnchoredMenuKeydown(event) {
            if (event.key === 'Tab') {
                // Tab then carries on from the trigger, not from the end of <body>.
                this.closeFloatingMenus({ returnFocus: true });
                return;
            }

            const items = this.anchoredMenuItems();
            const index = items.indexOf(event.target);
            const last = items.length - 1;
            const next = {
                ArrowDown: index >= last ? 0 : index + 1,
                ArrowUp: index <= 0 ? last : index - 1,
                Home: 0,
                End: last,
            }[event.key];

            if (next === undefined) return;

            // Stopped so the sidebar's arrow shortcut doesn't move the folder too.
            event.preventDefault();
            event.stopPropagation();
            items[next]?.focus();
        },

        // After an item acts, focus returns to the trigger unless the action
        // already moved it (a dialog it opened).
        onAnchoredMenuClick() {
            const trigger = this.menuTriggerEl;
            this.$nextTick(() => {
                if (this.showSidebarMenu || this.showSortMenu) return;
                const active = document.activeElement;
                if (trigger?.isConnected && (!active || active === document.body)) {
                    trigger.focus();
                }
            });
        },

        // The sidebar panel clips overflow, so these menus are fixed and
        // anchored off the trigger's rect.
        toggleAnchoredMenu(which, event) {
            const wasOpen = which === 'sort' ? this.showSortMenu : this.showSidebarMenu;
            this.closeFloatingMenus();
            if (wasOpen) return;

            this.menuTriggerEl = event.currentTarget;
            this.repositionAnchoredMenu();
            if (which === 'sort') {
                this.showSortMenu = true;
            } else {
                this.showSidebarMenu = true;
            }
            document.addEventListener('scroll', this.repositionAnchoredMenu, true);

            // Focus starts on the current sort, or the first item.
            this.$nextTick(() => {
                const items = this.anchoredMenuItems();
                (items.find((el) => el.getAttribute('role') === 'menuitemradio' && el.getAttribute('aria-checked') === 'true') || items[0])?.focus();
            });
        },

        repositionAnchoredMenu() {
            if (!this.menuTriggerEl) return;
            const rect = this.menuTriggerEl.getBoundingClientRect();
            this.menuAnchorStyle = {
                top: `${Math.round(rect.bottom + 8)}px`,
                ...(isRtl()
                    ? { left: `${Math.round(rect.left)}px` }
                    : { right: `${Math.round(window.innerWidth - rect.right)}px` }),
            };
        },

        onDocumentClick(event) {
            if (this.isMobile && this.mobileSidebarOpen) {
                const sidebar = document.getElementById('bivomedia-ml-sidebar');
                const trigger = document.querySelector('.bivomedia-ml-mobile-trigger');
                const target = event.target;
                if (sidebar && !sidebar.contains(target) && (!trigger || !trigger.contains(target))) {
                    this.closeMobileSidebar();
                }
            }
            if (this.contextMenu.visible) {
                this.closeContextMenu();
            }
            this.closeFloatingMenus();
        },
    },
};
