import { proRequest } from '../../utils.js';

/**
 * Folder share links (Pro): the share modal and its load / create / revoke / copy.
 *
 * Sidebar (App.vue) mixin: data(), watchers and lifecycle hooks stay there.
 */
export default {
    methods: {
        async onShareFolder(folder) {
            this.closeContextMenu();

            if (!this.isPro) {
                this.openProUpgradeModal('shareFolder');
                return;
            }

            this.shareModal = {
                visible: true,
                folder,
                url: '',
                shared: false,
                expiresAt: '',
                // Never is opt-in: a link left lying around expires.
                expiresIn: 30,
                sharedBy: '',
                loading: true,
                busy: false,
                error: '',
            };

            await this.loadShareLink();
        },

        closeShareModal() {
            if (this.shareModal.busy) return;
            this.shareModal.visible = false;
            this.shareModal.error = '';
        },

        async loadShareLink() {
            // Written into the modal it was asked for: reopening on another
            // folder replaces shareModal, so a late answer lands on the old one.
            const modal = this.shareModal;
            if (!modal.folder) return;

            try {
                const data = await proRequest('pro_folder_share_get', {
                    folder_id: modal.folder.id,
                });
                modal.shared = !!data.shared;
                modal.expiresAt = data.expires_at || '';
                modal.sharedBy = data.shared_by || '';
                modal.error = '';
            } catch (error) {
                modal.error = error.message || this.$t('Failed to load share link.');
            } finally {
                modal.loading = false;
            }
        },

        async createShareLink() {
            if (!this.shareModal.folder) return;

            this.shareModal.busy = true;
            this.shareModal.error = '';
            try {
                const data = await proRequest('pro_folder_share_create', {
                    folder_id: this.shareModal.folder.id,
                    expires_in: this.shareModal.expiresIn,
                });
                this.shareModal.url = data.share_url || '';
                this.shareModal.shared = true;
                this.shareModal.expiresAt = data.expires_at || '';
                this.showToast(this.$t('Share link is ready.'), 'success', null, this.$t('Folder shared'));
            } catch (error) {
                this.shareModal.error = error.message || this.$t('Failed to create share link.');
            } finally {
                this.shareModal.busy = false;
            }
        },

        async revokeShareLink() {
            if (!this.shareModal.folder) return;

            // Anyone holding the link loses access at once, so it asks first,
            // as every other destructive action in the sidebar does.
            const name = this.shareModal.folder.name || this.$t('this folder');
            /* translators: %s: folder name */
            if (!window.confirm(this.$t('Stop sharing “%s”? Anyone with the link loses access straight away.', name))) {
                return;
            }

            this.shareModal.busy = true;
            this.shareModal.error = '';
            try {
                await proRequest('pro_folder_share_revoke', {
                    folder_id: this.shareModal.folder.id,
                });
                this.shareModal.url = '';
                this.shareModal.shared = false;
                this.shareModal.expiresAt = '';
                this.shareModal.sharedBy = '';
                this.showToast(this.$t('This folder is no longer shared.'), 'success', null, this.$t('Sharing stopped'));
            } catch (error) {
                this.shareModal.error = error.message || this.$t('Failed to stop sharing.');
            } finally {
                this.shareModal.busy = false;
            }
        },

        async copyShareLink() {
            if (!this.shareModal.url) return;

            try {
                await navigator.clipboard.writeText(this.shareModal.url);
                this.showToast(this.$t('Share link copied to clipboard.'), 'success', null, this.$t('Copied'));
            } catch {
                this.showToast(this.$t('Could not copy automatically. Select the link and copy it manually.'), 'error', null, this.$t('Copy failed'));
            }
        },
    },
};
