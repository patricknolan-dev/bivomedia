import { ElMessageBox } from 'element-plus';

/**
 * Dirty tracking, the "Saved" flash and leave guards for settings-style
 * pages. Override `dirtyState()` (default `this.form`); call `markSaved()`
 * after a save. vue-router ignores `beforeRouteLeave` in mixins, so pages add:
 *
 *     beforeRouteLeave(to, from, next) {
 *         this.confirmDiscardIfDirty().then((ok) => next(ok ? undefined : false));
 *     },
 */
export default {
    data() {
        return {
            savedSnapshot: '',
            justSaved: false,
            justSavedTimer: null,
            saveError: '',
        };
    },

    computed: {
        isDirty() {
            return JSON.stringify(this.dirtyState()) !== this.savedSnapshot;
        },
    },

    watch: {
        // Fires only on an edit after a save, so it can clear the "Saved" / error message.
        isDirty(dirty) {
            if (!dirty) return;
            if (this.justSaved) {
                this.justSaved = false;
                clearTimeout(this.justSavedTimer);
            }
            if (this.saveError) {
                this.saveError = '';
            }
        },
    },

    created() {
        this.snapshotSaved();
        window.addEventListener('beforeunload', this.onBeforeUnload);
    },

    beforeUnmount() {
        window.removeEventListener('beforeunload', this.onBeforeUnload);
        clearTimeout(this.justSavedTimer);
    },

    methods: {
        /** What "dirty" is measured against. Pages override as needed. */
        dirtyState() {
            return this.form;
        },

        snapshotSaved() {
            this.savedSnapshot = JSON.stringify(this.dirtyState());
        },

        /** Snapshot and show the "Saved" confirmation for a moment. */
        markSaved(duration = 2200) {
            this.snapshotSaved();
            clearTimeout(this.justSavedTimer);
            this.justSaved = true;
            this.justSavedTimer = setTimeout(() => {
                this.justSaved = false;
            }, duration);
        },

        onBeforeUnload(e) {
            if (!this.isDirty) return;
            e.preventDefault();
            e.returnValue = '';
        },

        /** Resolves true when nothing is dirty or the user chose to discard. */
        async confirmDiscardIfDirty(message = this.$t('You have unsaved changes. Leave without saving?')) {
            if (!this.isDirty) return true;
            try {
                await ElMessageBox.confirm(message, this.$t('Unsaved changes'), {
                    type: 'warning',
                    confirmButtonText: this.$t('Discard changes'),
                    cancelButtonText: this.$t('Keep editing'),
                });
                return true;
            } catch {
                return false;
            }
        },
    },
};
