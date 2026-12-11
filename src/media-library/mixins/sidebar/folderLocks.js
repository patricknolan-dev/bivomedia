import { safeInt, proRequest } from '../../utils.js';

/**
 * Folder passwords (Pro): the password modal, lock / unlock, and the
 * unlock-then-retry path for a locked folder.
 *
 * Sidebar (App.vue) mixin: data(), watchers and lifecycle hooks stay there.
 */
export default {
    methods: {
        openSetFolderPasswordModal(folder) {
            this.passwordModal = {
                visible: true,
                mode: 'set',
                folder,
                pendingFolderId: safeInt(folder.id),
                /* translators: %s: folder name */
                title: this.$t('Password protect "%s"', folder.name),
                description: this.$t('Hides this folder and its media from other users of the dashboard until they enter the password. The files themselves keep their public URLs.'),
                placeholder: this.$t('Create folder password…'),
                submitText: this.$t('Lock folder'),
                submitIcon: 'lock',
                loadingText: this.$t('Locking…'),
                loading: false,
                error: '',
            };
        },

        /**
         * @param {Object}   folder
         * @param {Function} [afterUnlock] Runs instead of opening the folder,
         *                                 e.g. to retry a move into it.
         */
        openUnlockFolderModal(folder, afterUnlock = null) {
            this.passwordModal = {
                visible: true,
                mode: 'unlock',
                folder,
                pendingFolderId: safeInt(folder.id),
                afterUnlock,
                /* translators: %s: folder name */
                title: this.$t('Unlock "%s"', folder.name),
                description: this.$t('This folder is password protected. Enter the password to view its media.'),
                placeholder: this.$t('Enter folder password…'),
                submitText: this.$t('Unlock folder'),
                submitIcon: 'unlock',
                loadingText: this.$t('Unlocking…'),
                loading: false,
                error: '',
            };
        },

        closePasswordModal() {
            if (this.passwordModal.loading) return;
            this.passwordModal.visible = false;
            this.passwordModal.error = '';
        },

        async submitPasswordModal(password) {
            if (this.passwordModal.mode === 'set') {
                await this.lockFolderWithPassword(this.passwordModal.folder, password);
            } else if (this.passwordModal.mode === 'unlock') {
                await this.unlockFolderWithPassword(this.passwordModal.folder, password);
            }
        },

        async onToggleFolderLock(folder) {
            this.closeContextMenu();

            if (!this.isPro) {
                this.openProUpgradeModal('lockFolder');
                return;
            }

            const shouldUnlock = Boolean(folder.is_locked);

            if (shouldUnlock && !this.canManageOptions) {
                this.openUnlockFolderModal(folder);
                return;
            }

            if (!shouldUnlock) {
                this.openSetFolderPasswordModal(folder);
                return;
            }

            await this.adminUnlockFolder(folder);
        },

        async lockFolderWithPassword(folder, password) {
            const data = await this.submitPasswordRoute('pro_folder_lock', folder, password, this.$t('Failed to lock folder.'));
            if (data) {
                this.showToast(
                    /* translators: %s: folder name */
                    data.message || this.$t('"%s" is now password protected.', folder.name),
                    'success',
                    null,
                    this.$t('Folder locked'),
                );
            }
        },

        async unlockFolderWithPassword(folder, password) {
            const afterUnlock = this.passwordModal.afterUnlock;
            const data = await this.submitPasswordRoute('pro_folder_verify_password', folder, password, this.$t('Incorrect password.'));
            if (!data) return;

            if (afterUnlock) {
                await afterUnlock();
            } else {
                this.openFolder(safeInt(folder.id));
            }
        },

        /**
         * Send the password modal's input to a Pro route, keeping the modal's
         * busy/error state in step. Resolves to the payload, or null when the
         * modal is showing the error instead.
         */
        async submitPasswordRoute(route, folder, password, failMessage) {
            this.passwordModal.loading = true;
            this.passwordModal.error = '';

            try {
                const data = await proRequest(route, { folder_id: folder.id, password });
                this.updateFromResponse(data);
                this.passwordModal.visible = false;
                return data;
            } catch (error) {
                this.passwordModal.error = error.message || failMessage;
                return null;
            } finally {
                this.passwordModal.loading = false;
            }
        },

        async adminUnlockFolder(folder) {
            try {
                const data = await proRequest('pro_folder_unlock', { folder_id: folder.id });
                this.updateFromResponse(data);
                /* translators: %s: folder name */
                this.showToast(data.message || this.$t('"%s" unlocked successfully.', folder.name), 'success', null, this.$t('Folder unlocked'));
            } catch (error) {
                this.showToast(error.message || this.$t('Failed to unlock folder.'), 'error', null, this.$t('Unlock failed'));
            }
        },
    },
};
