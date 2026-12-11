<?php

namespace BivoMedia\Classes\Services;

if (!defined('ABSPATH')) exit;

use BivoMedia\Classes\Helpers\Result;
use BivoMedia\Classes\Models\MediaRedirectModel;
use BivoMedia\Classes\Models\OperationLogModel;
use BivoMedia\Classes\Models\SettingsModel;

/**
 * Swaps the file behind an attachment while keeping its ID, folders, tags,
 * alt text and embeds. When the extension changes the filename does too,
 * and MediaRedirects serves the old URL.
 */
class MediaReplaceService
{
    /** Directory under uploads/ where replaced originals are kept, under randomized names. */
    public const BACKUP_DIR = 'bivomedia-backups';

    /**
     * @param  int   $attachment_id
     * @param  array $upload   One entry from $_FILES.
     * @param  bool  $keep_name Keep the current filename where the new file's
     *                          extension allows it.
     * @return array{success: bool, message?: string, id?: int, url?: string, operationId?: int}
     */
    public function replace(int $attachment_id, array $upload, bool $keep_name = true): array
    {
        if (!wp_attachment_is_image($attachment_id) && get_post_type($attachment_id) !== 'attachment') {
            return $this->fail(__('That is not an attachment.', 'bivomedia'));
        }

        $old_path = get_attached_file($attachment_id);

        if (!$old_path || !file_exists($old_path)) {
            return $this->fail(__('The current file is missing, so there is nothing to replace.', 'bivomedia'));
        }

        // Reusing a "-scaled" name would produce "photo-scaled-scaled.png".
        $original_path = $this->originalPathFor($attachment_id, $old_path);

        // An offload plugin or importer can leave an absolute path anywhere.
        if (!self::insideUploads($old_path) || !self::insideUploads($original_path)) {
            return $this->fail(__('This file is stored outside the uploads folder, so it cannot be replaced here.', 'bivomedia'));
        }

        $checked = $this->checkUpload($upload);

        if (isset($checked['error'])) {
            return $this->fail($checked['error']);
        }

        $old_ext = strtolower(pathinfo($original_path, PATHINFO_EXTENSION));
        $new_ext = strtolower(pathinfo($checked['name'], PATHINFO_EXTENSION));

        // Servers pick the content type from the extension.
        $reuse_name = $keep_name && $old_ext === $new_ext;

        $target = $reuse_name
            ? $original_path
            : $this->uniquePathBeside($original_path, $checked['name']);

        // The backup is what makes the replace undoable.
        $backup = $this->backupPath($original_path, $attachment_id);

        // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Failure is the expected branch and is handled below; the warning would land in the REST response body.
        if ($backup === '' || !@copy($original_path, $backup)) {
            return $this->fail(__('Could not keep a copy of the current file, so the replacement was not made.', 'bivomedia'));
        }

        // Stage beside the target so a failed move leaves nothing deleted.
        $staged = $target . '.bivomedia-new';

        // A prefilter may have moved the upload to a new temp file.
        if (!$this->moveUploaded($checked['tmp_name'], $staged)) {
            wp_delete_file($backup);

            return $this->fail(__('Could not write the new file into the uploads folder.', 'bivomedia'));
        }

        $this->deleteGeneratedSizes($attachment_id);
        $this->deleteEditorBackups($attachment_id);

        // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.rename_rename -- Same directory, and the failure branch is handled.
        if (!@rename($staged, $target)) {
            wp_delete_file($staged);
            // The original is untouched; this rebuilds its sizes.
            $this->pointAttachmentAt($attachment_id, $old_path, '');
            wp_delete_file($backup);

            return $this->fail(__('Could not write the new file into the uploads folder.', 'bivomedia'));
        }

        // Log before the slow steps, so a timeout still leaves the undo.
        $log_id = $this->log($attachment_id, $original_path, $target, $backup);

        // Regeneration below makes a fresh -scaled copy if one is needed.
        if ($old_path !== $original_path && file_exists($old_path)) {
            wp_delete_file($old_path);
        }

        if (!$reuse_name && file_exists($original_path)) {
            wp_delete_file($original_path);
        }

        $repointed = $this->pointAttachmentAt($attachment_id, $target, $checked['type']);

        // pointAttachmentAt() redirects the -scaled URL; the original has its
        // own URL (wp_get_original_image_url()) that needs one too.
        if ($old_path !== $original_path && !$reuse_name) {
            (new MediaRedirectModel())->add(_wp_relative_upload_path($original_path), $attachment_id);
        }

        if (!$repointed) {
            return $this->fail(__('The file was swapped, but the attachment record could not be updated. Undo the replacement from History.', 'bivomedia'));
        }

        /** @action bivomedia/media_replaced Fires after an attachment's file is replaced. Params: (int $attachment_id, string $old_path, string $new_path). */
        do_action('bivomedia/media_replaced', $attachment_id, $old_path, $target);

        $result = Result::ok([
            'id'          => $attachment_id,
            'url'         => wp_get_attachment_url($attachment_id),
            // Every size, so the browser can refetch the thumbnails it shows.
            'urls'        => $this->urlsFor($attachment_id),
            'operationId' => $log_id,
        ]);

        // Without a log row there is no undo; tell the user now.
        if (!$log_id) {
            $result['done'] = __('Replaced, but it could not be written to History, so this cannot be undone.', 'bivomedia');
        }

        return $result;
    }

    /**
     * Put back the file a replace overwrote. Registered on
     * `bivomedia/operation_reverters`.
     *
     * @param  array<int, array<string, mixed>> $items
     * @return int Attachments restored.
     */
    public function revertReplace(array $items): int
    {
        $restored = 0;

        foreach ($items as $item) {
            $attachment_id = (int) ($item['id'] ?? 0);
            $backup        = (string) ($item['backup'] ?? '');
            $old_path      = (string) ($item['old_path'] ?? '');
            $new_path      = (string) ($item['new_path'] ?? '');

            if ($attachment_id <= 0 || $backup === '' || !file_exists($backup)) {
                continue;
            }

            // Log rows are still data: never touch anything outside uploads.
            if (!self::insideUploads($backup) || !self::insideUploads($old_path) || ($new_path !== '' && !self::insideUploads($new_path))) {
                continue;
            }

            // May be the -scaled copy rather than new_path.
            $current = (string) get_attached_file($attachment_id);

            // A later upload may have taken the freed name; don't overwrite it.
            $restore_to = $old_path;
            if ($old_path !== $new_path && $old_path !== $current && file_exists($old_path)) {
                $restore_to = $this->uniquePathBeside($old_path, wp_basename($old_path));
            }

            // Rename first so a failure leaves everything as it was. rename()
            // over an existing path is atomic, so reuse-name needs no delete.
            // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.rename_rename -- Moving a file already inside the uploads folder; a failure skips this item rather than aborting the undo.
            if (!@rename($backup, $restore_to)) {
                continue;
            }

            $this->deleteGeneratedSizes($attachment_id);

            foreach ([$current, $new_path] as $stale) {
                if ($stale !== '' && $stale !== $old_path && self::insideUploads($stale) && file_exists($stale)) {
                    wp_delete_file($stale);
                }
            }

            $this->pointAttachmentAt($attachment_id, $restore_to, (string) wp_check_filetype($restore_to)['type']);

            $restored++;
        }

        return $restored;
    }

    /**
     * Every URL this attachment is served under: the file and its sizes.
     *
     * @return string[]
     */
    private function urlsFor(int $attachment_id): array
    {
        $url = wp_get_attachment_url($attachment_id);

        if (!$url) {
            return [];
        }

        $urls = [$url];
        $meta = wp_get_attachment_metadata($attachment_id);
        $base = trailingslashit(dirname($url));

        foreach ((is_array($meta) ? $meta['sizes'] ?? [] : []) as $size) {
            if (!empty($size['file'])) {
                $urls[] = $base . wp_basename((string) $size['file']);
            }
        }

        return array_values(array_unique($urls));
    }

    private function log(int $attachment_id, string $old_path, string $new_path, string $backup): int
    {
        return (new OperationLog())->record(
            OperationLog::MEDIA_REPLACE,
            [[
                'id'       => $attachment_id,
                'title'    => get_the_title($attachment_id),
                'old_path' => $old_path,
                'new_path' => $new_path,
                'backup'   => $backup,
            ]],
            ['context' => ['attachment_id' => $attachment_id]]
        );
    }

    /**
     * @param  array $upload
     * @return array{name?: string, type?: string, tmp_name?: string, error?: string}
     */
    private function checkUpload(array $upload): array
    {
        // Checked before tmp_name, which PHP leaves empty for an oversized file.
        $code = (int) ($upload['error'] ?? UPLOAD_ERR_OK);

        if ($code === UPLOAD_ERR_INI_SIZE || $code === UPLOAD_ERR_FORM_SIZE) {
            return ['error' => self::tooLargeMessage()];
        }

        if ($code === UPLOAD_ERR_NO_FILE || empty($upload['tmp_name']) || !is_uploaded_file($upload['tmp_name'])) {
            return ['error' => __('No file was uploaded.', 'bivomedia')];
        }

        if ($code !== UPLOAD_ERR_OK) {
            return ['error' => __('The upload did not complete.', 'bivomedia')];
        }

        $space = $this->siteSpaceError((string) $upload['tmp_name']);
        if ($space !== '') {
            return ['error' => $space];
        }

        // wp_handle_upload() isn't used (see moveUploaded()), so apply its filter here.
        /** This filter is documented in wp-admin/includes/file.php */
        $filtered = apply_filters('wp_handle_upload_prefilter', $upload); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core's hook, applied as wp_handle_upload() would.

        if (is_array($filtered) && !empty($filtered['error'])) {
            return ['error' => is_string($filtered['error']) ? $filtered['error'] : __('The upload was refused.', 'bivomedia')];
        }

        // A filter may rewrite the upload, e.g. re-encode it into a new temp file.
        if (is_array($filtered)) {
            $upload = $filtered;
        }

        $name = sanitize_file_name((string) ($upload['name'] ?? ''));

        // Reads the file itself, not just the extension.
        $checked = wp_check_filetype_and_ext($upload['tmp_name'], $name);
        $type    = $checked['type'] ?: '';
        $name    = $checked['proper_filename'] ?: $name;

        if ($type === '' || !get_allowed_mime_types()) {
            return ['error' => __('That file type is not allowed here.', 'bivomedia')];
        }

        if (!in_array($type, get_allowed_mime_types(), true)) {
            return ['error' => __('That file type is not allowed here.', 'bivomedia')];
        }

        return ['name' => $name, 'type' => $type, 'tmp_name' => (string) $upload['tmp_name']];
    }

    /**
     * Shown for a file over the site's upload limit, here and in the browser.
     */
    public static function tooLargeMessage(): string
    {
        return sprintf(
            /* translators: %s: the largest upload this site accepts, e.g. "8 MB". */
            __('That file is larger than this site accepts (%s).', 'bivomedia'),
            size_format(wp_max_upload_size())
        );
    }

    /**
     * Multisite storage limits. The admin hook that applies them isn't loaded
     * on REST requests.
     */
    private function siteSpaceError(string $tmp_name): string
    {
        if (!is_multisite() || get_site_option('upload_space_check_disabled')) {
            return '';
        }

        $size = (int) filesize($tmp_name);

        if ($size > get_upload_space_available()) {
            return __('There is not enough storage space left on this site for that file.', 'bivomedia');
        }

        if ($size > KB_IN_BYTES * (int) get_site_option('fileupload_maxk', 1500)) {
            return __('That file is larger than this network allows.', 'bivomedia');
        }

        require_once ABSPATH . 'wp-admin/includes/ms.php';

        if (upload_is_user_over_quota(false)) {
            return __('This site has used its storage quota. Delete some files before uploading more.', 'bivomedia');
        }

        return '';
    }

    private function moveUploaded(string $tmp_name, string $target): bool
    {
        // wp_handle_upload() always picks a unique name, and only
        // move_uploaded_file() verifies the source came from PHP's upload
        // handling, which WP_Filesystem::move() doesn't.
        // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Generic.PHP.ForbiddenFunctions.Found -- Handled by the return value; see above for why the alternatives are not equivalent.
        $moved = @move_uploaded_file($tmp_name, $target);

        if ($moved) {
            // Same mode WordPress gives its own uploads.
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fileperms -- Reading the uploads folder's own mode to copy it; WP_Filesystem has no equivalent read.
            $permissions = defined('FS_CHMOD_FILE') ? FS_CHMOD_FILE : (fileperms(dirname($target)) & 0000666);
            // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Cosmetic: the file is already written, and a host that refuses chmod should not fail the replace.
            @chmod($target, $permissions);
        }

        return (bool) $moved;
    }

    /**
     * Repoint the attachment and rebuild its sizes.
     *
     * @return bool False when the attachment row could not be updated.
     */
    private function pointAttachmentAt(int $attachment_id, string $path, string $mime): bool
    {
        // Triggers MediaRedirects::recordPathChange() for the old URL.
        update_attached_file($attachment_id, $path);

        if ($mime !== '') {
            $updated = wp_update_post(['ID' => $attachment_id, 'post_mime_type' => $mime], true);

            if (is_wp_error($updated) || !$updated) {
                return false;
            }
        }

        require_once ABSPATH . 'wp-admin/includes/image.php';

        wp_update_attachment_metadata(
            $attachment_id,
            wp_generate_attachment_metadata($attachment_id, $path)
        );

        clean_post_cache($attachment_id);

        return true;
    }

    /**
     * Remove the generated sizes of the attachment's current file, so stale
     * thumbnails aren't left reachable.
     */
    private function deleteGeneratedSizes(int $attachment_id): void
    {
        $meta = wp_get_attachment_metadata($attachment_id);
        $file = get_attached_file($attachment_id);

        if (!is_array($meta) || !$file) {
            return;
        }

        $dir = trailingslashit(dirname($file));

        foreach ($meta['sizes'] ?? [] as $size) {
            if (empty($size['file'])) {
                continue;
            }

            // wp_basename() keeps crafted metadata inside this folder.
            $path = $dir . wp_basename((string) $size['file']);

            if (file_exists($path)) {
                wp_delete_file($path);
            }
        }
    }

    /**
     * Remove the image editor's backups (`_wp_attachment_backup_sizes`).
     * Left in place they stay public, and "Restore Original Image" would
     * silently undo the replace.
     */
    private function deleteEditorBackups(int $attachment_id): void
    {
        $backup_sizes = get_post_meta($attachment_id, '_wp_attachment_backup_sizes', true);
        $file         = get_attached_file($attachment_id);

        if (!is_array($backup_sizes) || !$backup_sizes || !$file) {
            return;
        }

        $dir = trailingslashit(dirname($file));

        foreach ($backup_sizes as $size) {
            if (empty($size['file'])) {
                continue;
            }

            $path = $dir . wp_basename((string) $size['file']);

            if (file_exists($path)) {
                wp_delete_file($path);
            }
        }

        delete_post_meta($attachment_id, '_wp_attachment_backup_sizes');
    }

    /**
     * The uploaded original. Past big_image_size_threshold the attachment
     * points at a "-scaled" copy and metadata's original_image holds the name.
     */
    private function originalPathFor(int $attachment_id, string $current_path): string
    {
        $meta = wp_get_attachment_metadata($attachment_id);

        if (!is_array($meta) || empty($meta['original_image'])) {
            return $current_path;
        }

        $original = trailingslashit(dirname($current_path)) . wp_basename((string) $meta['original_image']);

        // A cleanup plugin may have pruned the original.
        return file_exists($original) ? $original : $current_path;
    }

    private function uniquePathBeside(string $old_path, string $name): string
    {
        $dir = dirname($old_path);

        return trailingslashit($dir) . wp_unique_filename($dir, $name);
    }

    /**
     * Unguessable name, since the old file is often replaced for showing
     * something it shouldn't. The ID prefix lets deleteBackupsFor() find it.
     *
     * @return string Absolute path, or '' when the directory cannot be made.
     */
    private function backupPath(string $path, int $attachment_id): string
    {
        $dir = self::backupDir();
        if ($dir === '') {
            return '';
        }

        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        return $dir . $attachment_id . '-' . wp_generate_password(32, false) . ($ext ? '.' . $ext : '');
    }

    private static function insideUploads(string $path): bool
    {
        $base = wp_normalize_path((string) realpath(wp_get_upload_dir()['basedir']));
        $real = wp_normalize_path((string) (realpath($path) ?: realpath(dirname($path)) . '/' . wp_basename($path)));

        return $base !== '' && strpos($real, trailingslashit($base)) === 0;
    }

    public static function isEnabled(): bool
    {
        return (bool) SettingsModel::get('enable_media_replace');
    }

    /**
     * The backup directory, created and hardened on first use.
     *
     * @return string Trailing-slashed absolute path, or '' on failure.
     */
    public static function backupDir(): string
    {
        $dir = trailingslashit(wp_get_upload_dir()['basedir']) . self::BACKUP_DIR . '/';

        if (!wp_mkdir_p($dir)) {
            return '';
        }

        // Apache honours the .htaccess; elsewhere the random names do the work.
        foreach (['index.php' => "<?php\n// Silence is golden.\n", '.htaccess' => "Require all denied\n"] as $file => $content) {
            if (!file_exists($dir . $file)) {
                // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- One-time write inside the uploads folder WordPress itself writes to.
                file_put_contents($dir . $file, $content);
            }
        }

        return $dir;
    }

    /**
     * The backup directory if it exists, else ''. Read/delete paths use this
     * so they never create it.
     */
    private static function existingBackupDir(): string
    {
        $dir = trailingslashit(wp_get_upload_dir()['basedir']) . self::BACKUP_DIR . '/';

        return is_dir($dir) ? $dir : '';
    }

    public static function deleteBackupsFor(int $attachment_id): void
    {
        $dir = self::existingBackupDir();
        if ($dir === '' || $attachment_id <= 0) {
            return;
        }

        foreach (glob($dir . $attachment_id . '-*') ?: [] as $file) {
            wp_delete_file($file);
        }
    }

    /**
     * Remove backups no log entry refers to, e.g. after the log is pruned.
     *
     * @return int Files removed.
     */
    public static function sweepBackups(): int
    {
        $dir = self::existingBackupDir();
        if ($dir === '') {
            return 0;
        }

        $payloads = (new OperationLogModel())->payloads(OperationLog::MEDIA_REPLACE);

        $referenced = [];
        foreach ($payloads as $payload) {
            $decoded = json_decode((string) $payload, true);
            foreach ((array) ($decoded['items'] ?? []) as $item) {
                if (!empty($item['backup'])) {
                    $referenced[wp_basename((string) $item['backup'])] = true;
                }
            }
        }

        $removed = 0;
        // {id}-{random}[.ext]; index.php has no dash and glob skips .htaccess.
        foreach (glob($dir . '*-*') ?: [] as $file) {
            if (!isset($referenced[wp_basename($file)])) {
                wp_delete_file($file);
                $removed++;
            }
        }

        return $removed;
    }

    /**
     * @return array{success: false, message: string, status: int}
     */
    private function fail(string $message, int $status = 400): array
    {
        return Result::fail($message, $status);
    }
}
