<?php

namespace BivoMedia\Classes\Core;

use BivoMedia\Classes\Models\MediaRedirectModel;

if (!defined('ABSPATH')) exit;

/**
 * 301s requests for a moved file's old path to where the attachment now
 * lives. Recorded on any `_wp_attached_file` change, whoever made it.
 *
 * Only works where the server passes missing files to index.php; a host
 * serving /wp-content/ statically with its own 404 never reaches WordPress.
 */
class MediaRedirects
{
    private MediaRedirectModel $model;

    public function __construct(?MediaRedirectModel $model = null)
    {
        $this->model = $model ?? new MediaRedirectModel();
    }

    public function register(): void
    {
        // Not template_redirect: a missing upload isn't reliably a 404 there
        // (WP may canonical-redirect it and serve the home page), so this
        // decides from the filesystem before that happens.
        add_action('parse_request', [$this, 'maybeRedirect'], 0);
        add_action('update_post_meta', [$this, 'recordPathChange'], 10, 4);
        add_action('delete_attachment', [$this, 'forgetAttachment']);
    }

    public function maybeRedirect(): void
    {
        /** @filter bivomedia/media_redirects_enabled Whether to 301 requests for moved media files. Default true. */
        if (!apply_filters('bivomedia/media_redirects_enabled', true)) {
            return;
        }

        $requested = $this->requestedUploadPath();

        if ($requested === null) {
            return;
        }

        [$path, $width, $height, $requested_path] = $requested;

        // Some stacks route every request through index.php, so confirm the
        // file is really gone.
        $uploads = wp_get_upload_dir();

        if (file_exists(trailingslashit($uploads['basedir']) . $requested_path)) {
            return;
        }

        // An original can be named like a size ("photo-1920x1080.png"), so
        // try the exact path first. If the stripped path maps to the same
        // attachment, it really was a size request and keeps its size.
        $attachment_id = null;

        if ($requested_path !== $path) {
            $attachment_id = $this->model->findAttachment($requested_path);
            if ($attachment_id && $this->model->findAttachment($path) !== $attachment_id) {
                $width  = 0;
                $height = 0;
            }
        }

        if (!$attachment_id) {
            $attachment_id = $this->model->findAttachment($path);
        }

        if (!$attachment_id) {
            return;
        }

        $target = $this->targetUrl($attachment_id, $width, $height);

        if ($target === '') {
            return;
        }

        /** @filter bivomedia/media_redirect_url Filters the URL a moved media file redirects to. Params: (string $target, int $attachment_id, string $old_path). */
        $target = (string) apply_filters('bivomedia/media_redirect_url', $target, $attachment_id, $path);

        /** @action bivomedia/media_redirected Fires before redirecting a moved media URL. Params: (string $old_path, int $attachment_id, string $target). */
        do_action('bivomedia/media_redirected', $path, $attachment_id, $target);

        // Not wp_safe_redirect(): offload plugins move attachment URLs to a
        // CDN host. The URL comes from wp_get_attachment_url(), not the request.
        // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- See above.
        wp_redirect($target, 301, 'BivoMedia');
        exit;
    }

    /**
     * @param int    $meta_id    Unused; the hook's signature.
     * @param int    $object_id  Attachment ID.
     * @param string $meta_key   Meta key being updated.
     * @param mixed  $meta_value Incoming value.
     */
    public function recordPathChange($meta_id, $object_id, $meta_key, $meta_value): void
    {
        if ($meta_key !== '_wp_attached_file' || !is_string($meta_value)) {
            return;
        }

        // Fires before the write, so this is still the outgoing path.
        $old_path = (string) get_post_meta((int) $object_id, '_wp_attached_file', true);

        if ($old_path === '' || $old_path === $meta_value) {
            return;
        }

        // Renaming back to an earlier name would otherwise leave rows that
        // bounce a request between the two paths.
        $this->model->deleteByPath($meta_value);

        $this->model->add($old_path, (int) $object_id);
    }

    public function forgetAttachment(int $attachment_id): void
    {
        $this->model->deleteForAttachment($attachment_id);
    }

    /**
     * @return array{0: string, 1: int, 2: int, 3: string}|null Original-file
     *         path, width, height, and the path exactly as requested.
     */
    private function requestedUploadPath(): ?array
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reading the URL of the current request to decide whether to redirect it; no state is changed.
        $request = isset($_SERVER['REQUEST_URI']) ? sanitize_url(wp_unslash($_SERVER['REQUEST_URI'])) : '';

        if ($request === '') {
            return null;
        }

        $path = (string) wp_parse_url($request, PHP_URL_PATH);

        if ($path === '') {
            return null;
        }

        $uploads = wp_get_upload_dir();
        $base    = (string) wp_parse_url($uploads['baseurl'], PHP_URL_PATH);

        if ($base === '' || strpos($path, trailingslashit($base)) !== 0) {
            return null;
        }

        $relative = ltrim(substr($path, strlen($base)), '/');
        $relative = rawurldecode($relative);

        // WP's canonical redirect may have appended a slash.
        $relative = rtrim($relative, '/');

        // NUL survives sanitize_url() as %00 until the decode above, and PHP
        // 8's stat functions throw on it.
        if ($relative === '' || strpos($relative, '..') !== false || strpos($relative, "\0") !== false) {
            return null;
        }

        // Redirects are recorded against the original (photo.png for photo-300x200.png).
        if (preg_match('/^(.+)-(\d+)x(\d+)(\.[A-Za-z0-9]+)$/', $relative, $matches)) {
            return [$matches[1] . $matches[4], (int) $matches[2], (int) $matches[3], $relative];
        }

        return [$relative, 0, 0, $relative];
    }

    /** The requested size if the attachment still has it, else the full file. */
    private function targetUrl(int $attachment_id, int $width, int $height): string
    {
        if ($width > 0 && $height > 0) {
            $sized = wp_get_attachment_image_src($attachment_id, [$width, $height]);

            // WP falls back to full size, so check the dimensions match.
            if (!empty($sized[0]) && (int) $sized[1] === $width && (int) $sized[2] === $height) {
                return (string) $sized[0];
            }
        }

        return (string) (wp_get_attachment_url($attachment_id) ?: '');
    }
}
