/**
 * Dialog behaviour for the sidebar's modals. While a modal is the topmost
 * one, Escape emits `close` (they are rendered outside any focus trap, so the
 * listener is on document) and Tab stays inside it; focus moves into the
 * dialog on open and goes back to whatever opened it on close.
 *
 * The template puts ref="dialog" on its `.bivomedia-modal` and binds
 * dialogTitleId as the heading's id.
 */
const FOCUSABLE = 'a[href], button:not([disabled]), input:not([disabled]):not([type="hidden"]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';

let dialogCount = 0;

export default {
    data() {
        dialogCount += 1;

        return { dialogTitleId: `bivomedia-dialog-title-${dialogCount}` };
    },

    mounted() {
        this._dialogOpener = document.activeElement;
        document.addEventListener('keydown', this.dialogEscape);
        document.addEventListener('keydown', this.keepFocusInDialog);

        // Queued before the component's own mounted() runs, so a modal that
        // focuses its first field afterwards still gets its way.
        this.$nextTick(() => {
            const dialog = this.$refs.dialog;
            if (dialog && !dialog.contains(document.activeElement)) {
                dialog.focus();
            }
        });
    },

    beforeUnmount() {
        document.removeEventListener('keydown', this.dialogEscape);
        document.removeEventListener('keydown', this.keepFocusInDialog);

        const opener = this._dialogOpener;
        const active = document.activeElement;
        this._dialogOpener = null;

        if (opener?.isConnected && opener !== document.body
            && (!active || active === document.body || this.$refs.dialog?.contains(active))) {
            opener.focus();
        }
    },

    methods: {
        // The listener, so the topmost check holds even where a modal
        // overrides onEscapeKeydown with its own rule.
        dialogEscape(event) {
            if (event.key === 'Escape' && this.isTopmostDialog()) {
                this.onEscapeKeydown(event);
            }
        },

        onEscapeKeydown() {
            this.$emit('close');
        },

        // A closed Element Plus dialog stays in the page as display:none and
        // aria-modal, so only modals with a box count (getClientRects, since
        // offsetParent is null for fixed overlays too).
        isTopmostDialog() {
            const dialog = this.$refs.dialog;
            if (!dialog) return false;

            const open = Array.from(document.querySelectorAll('[aria-modal="true"]'))
                .filter((el) => el === dialog || el.getClientRects().length > 0);

            return open[open.length - 1] === dialog;
        },

        keepFocusInDialog(event) {
            if (event.key !== 'Tab' || !this.isTopmostDialog()) return;

            const dialog = this.$refs.dialog;

            const items = Array.from(dialog.querySelectorAll(FOCUSABLE));
            const first = items[0];
            const last = items[items.length - 1];
            const active = document.activeElement;
            let target = null;

            if (!items.length) {
                target = dialog;
            } else if (!dialog.contains(active) || active === dialog) {
                target = event.shiftKey ? last : first;
            } else if (event.shiftKey && active === first) {
                target = last;
            } else if (!event.shiftKey && active === last) {
                target = first;
            }

            if (target) {
                event.preventDefault();
                target.focus();
            }
        },
    },
};
