import { escapeHtml, safeInt, proRequest } from '../../utils.js';
import { TIMING } from '../../constants.js';
import { groupByDirectory, uploadNonce, uploadOne } from '../../folderUpload.js';
import { installUploadFolderInjector } from '../../uploadFolderInjector.js';

// Uploads land in the active folder. Every other view (All Media,
// Uncategorized, a smart view) means no folder, which the select shows as
// Uncategorized (-1); only a folder id above 0 is ever sent.
export function uploadTargetFor(folderId) {
    return folderId > 0 ? folderId : -1;
}

/**
 * Uploads: filing WP uploads into the chosen folder, the "Upload to
 * folder" select, the progress panel, and directory upload (Pro).
 *
 * Sidebar (App.vue) mixin: data(), watchers and lifecycle hooks stay there.
 */
export default {
    methods: {
        // ── Upload to Current Folder ──

        setupUploadHook() {
            if (typeof wp === 'undefined' || !wp.Uploader) return;

            const self = this;

            // Files each upload into the folder chosen in the sidebar; see
            // uploadFolderInjector.js for why the XHR prototype is wrapped.
            installUploadFolderInjector(() => this.uploadTargetFolderId);

            if (wp.Uploader.queue) {
                wp.Uploader.queue.on('add', (attachment) => {
                    // A new batch keeps the panel; the last one's auto-dismiss must not take it.
                    clearTimeout(self._uploadDismissTimer);
                    self._uploadDismissTimer = null;

                    const file = attachment.get('file') || {};
                    const name = attachment.get('filename') || file.name || self.$t('Unknown file');
                    const size = file.size || 0;

                    const exists = self.upload.files.find(f => f.name === name);
                    if (!exists) {
                        self.upload.files.push({ name, size, status: 'pending' });
                        self.upload.totalSize += size;
                    }

                    self.upload.total = wp.Uploader.queue.length;
                    self.upload.active = true;
                    self.updateUploadProgress();
                });

                wp.Uploader.queue.on('remove', () => {
                    self.updateUploadProgress();
                });

                wp.Uploader.queue.on('change:percent', () => {
                    self.updateUploadProgress();
                });

                wp.Uploader.queue.on('reset', () => {
                    const uploadCount = self.upload.total;
                    self.upload.percent = 100;
                    self.upload.current = uploadCount;

                    self.upload.files.forEach(f => { f.status = 'completed'; });
                    self.upload.uploadedSize = self.upload.totalSize;

                    self.refreshFolders();
                    self.scheduleViewsRefresh();
                    self.reloadMediaGrid();

                    // The summary stays long enough to read, then goes on its
                    // own; the Dismiss button and a new upload both cancel it.
                    clearTimeout(self._uploadDismissTimer);
                    self._uploadDismissTimer = setTimeout(() => self.dismissUpload(), TIMING.UPLOAD_PANEL_DISMISS_DELAY);
                });
            }
        },

        async injectUploadFolderSelect() {
            if (!this.uploadFolderEnabled) return;

            // WP renders the inline uploader after we mount.
            this._uploadFolderSelectWait = this.waitForNode(() => document.querySelector('.uploader-inline-content .upload-ui')
                || document.querySelector('.uploader-inline-content')
                || document.querySelector('.uploader-inline'));
            const uploadUi = await this._uploadFolderSelectWait;
            if (!uploadUi) return;

            {
                let wrap = document.getElementById('bivomedia-upload-folder-select');
                if (!wrap) {
                    wrap = document.createElement('div');
                    wrap.id = 'bivomedia-upload-folder-select';
                    wrap.className = 'bivomedia-upload-folder-select';
                    uploadUi.appendChild(wrap);
                    wrap.addEventListener('change', (event) => {
                        if (!event.target.matches('select')) return;
                        this.uploadTargetFolderId = safeInt(event.target.value);
                        // Choosing the open folder again resumes following it.
                        this.uploadTargetPinned = this.uploadTargetFolderId !== uploadTargetFor(this.activeFolderId);
                    });
                }

                this.updateUploadFolderSelect();
            }
        },

        updateUploadFolderSelect() {
            const wrap = document.getElementById('bivomedia-upload-folder-select');
            if (!wrap) return;

            const currentValue = String(safeInt(this.uploadTargetFolderId));
            const signature = JSON.stringify(this.flatFolderList.map(folder => [
                safeInt(folder.id),
                folder.name,
                folder.prefix || '',
            ]));
            const options = [
                `<option value="-1">${escapeHtml(this.$t('Uncategorized'))}</option>`,
                ...this.flatFolderList.map(folder => {
                    const id = safeInt(folder.id);
                    const label = `${folder.prefix || ''}${escapeHtml(folder.name)}`;
                    return `<option value="${id}">${label}</option>`;
                }),
            ].join('');

            if (wrap.dataset.signature !== signature) {
                wrap.dataset.signature = signature;
                const label = escapeHtml(this.$t('Upload to folder'));
                wrap.innerHTML = `
                    <label for="bivomedia-upload-folder-target">${label}</label>
                    <select id="bivomedia-upload-folder-target" aria-label="${label}">
                        ${options}
                    </select>
                `;
            }

            const select = wrap.querySelector('select');
            if (select) {
                select.value = currentValue;
            }
        },

        updateUploadProgress() {
            const queue = wp.Uploader.queue;
            if (!queue || !queue.length) return;

            const total = queue.length;
            let completed = 0;
            let totalPercent = 0;
            let uploadedSize = 0;

            queue.each((attachment) => {
                const uploading = attachment.get('uploading');
                const percent = attachment.get('percent') || 0;
                const file = attachment.get('file') || {};
                const name = attachment.get('filename') || file.name || this.$t('Unknown file');
                const size = file.size || 0;

                const fileEntry = this.upload.files.find(f => f.name === name);
                if (fileEntry) {
                    if (!uploading) {
                        fileEntry.status = 'completed';
                        uploadedSize += size;
                    } else {
                        fileEntry.status = 'uploading';
                        uploadedSize += Math.round(size * percent / 100);
                    }
                }

                if (!uploading) {
                    completed++;
                    totalPercent += 100;
                } else {
                    totalPercent += (typeof percent === 'number' ? percent : 0);
                }
            });

            this.upload.total = total;
            this.upload.current = completed;
            this.upload.percent = Math.round(totalPercent / total);
            this.upload.uploadedSize = uploadedSize;
        },

        dismissUpload() {
            if (this._uploadDismissTimer) {
                clearTimeout(this._uploadDismissTimer);
                this._uploadDismissTimer = null;
            }
            this.upload = { active: false, current: 0, total: 0, percent: 0, files: [], totalSize: 0, uploadedSize: 0 };
        },

        // ── Folder Upload (Pro) ──

        /**
         * Open the directory picker for a folder. The picker is a plain file
         * input: `webkitdirectory` is the only way a browser will hand over a
         * directory, and it only answers a real user gesture.
         */
        onUploadFolder(folder) {
            this.closeContextMenu();

            if (!this.isPro) {
                this.openProUpgradeModal('folderUpload');
                return;
            }

            const input = this.$refs.folderUploadInput;
            if (!input) return;

            this.folderUploadParentId = safeInt(folder?.id);
            input.value = '';
            input.click();
        },

        async onFolderPicked(event) {
            const files = Array.from(event.target?.files || []);
            if (!files.length) return;

            const parentId = this.folderUploadParentId;
            const { entries, dirs } = groupByDirectory(files);
            event.target.value = '';

            if (!entries.length) {
                this.showToast(this.$t('That folder has no files to upload.'), 'error');
                return;
            }

            const nonce = uploadNonce();
            if (!nonce) {
                this.showToast(this.$t('WordPress\'s uploader is not available on this screen.'), 'error');
                return;
            }

            let folderIds;
            try {
                // The folders first: a file has nowhere to go until its own
                // directory exists, and the server owns naming and permission.
                const prepared = await proRequest('pro_folder_upload_prepare', {
                    parent_folder_id: parentId,
                    paths: JSON.stringify(dirs),
                });
                folderIds = prepared.folders || {};
                if (prepared.tree) this.folders = prepared.tree;
            } catch (error) {
                if (this.isProGateError(error)) {
                    this.openProUpgradeModal('folderUpload');
                    return;
                }
                this.showToast(error.message || this.$t('Could not create the folders.'), 'error');
                return;
            }

            await this.runFolderUpload(entries, folderIds, parentId, nonce);
        },

        /**
         * Upload each file into the folder its directory mapped to, one at a
         * time so a large drop cannot open hundreds of parallel requests.
         */
        async runFolderUpload(entries, folderIds, parentId, nonce) {
            const url = (window.BivoMediaML?.ajaxUrl || window.ajaxurl || '').replace(/admin-ajax\.php.*$/, 'async-upload.php');

            this.upload = {
                active: true,
                current: 0,
                total: entries.length,
                percent: 0,
                files: entries.map(({ file }) => ({ name: file.name, size: file.size, status: 'pending' })),
                totalSize: entries.reduce((sum, { file }) => sum + file.size, 0),
                uploadedSize: 0,
            };

            let done = 0;
            let failed = 0;

            for (let i = 0; i < entries.length; i++) {
                const { file, dir } = entries[i];
                const target = dir ? safeInt(folderIds[dir]) : parentId;
                const row = this.upload.files[i];
                row.status = 'uploading';

                try {
                    await uploadOne(file, target, {
                        url,
                        nonce,
                        onProgress: (percent) => {
                            this.upload.percent = Math.round(((done + percent / 100) / entries.length) * 100);
                        },
                    });
                    row.status = 'completed';
                    done++;
                } catch {
                    row.status = 'error';
                    failed++;
                }

                this.upload.current = done + failed;
                this.upload.uploadedSize += file.size;
                this.upload.percent = Math.round(((done + failed) / entries.length) * 100);
            }

            this.upload.percent = 100;
            clearTimeout(this._uploadDismissTimer);
            this._uploadDismissTimer = setTimeout(() => this.dismissUpload(), TIMING.UPLOAD_PANEL_DISMISS_DELAY);

            await this.refreshFolders();
            this.scheduleViewsRefresh();
            this.reloadMediaGrid();

            this.showToast(
                failed
                    /* translators: 1: files uploaded, 2: files picked, 3: files that failed */
                    ? this.$t('%1$s of %2$s files uploaded, %3$s failed.', this.$formatCount(done), this.$formatCount(entries.length), this.$formatCount(failed))
                    /* translators: %s: number of files */
                    : this.$_n('%s file uploaded into its folder.', '%s files uploaded into their folders.', done, this.$formatCount(done)),
                failed ? 'error' : 'success',
            );
        },
    },
};
