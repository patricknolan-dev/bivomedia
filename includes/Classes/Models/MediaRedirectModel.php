<?php

namespace BivoMedia\Classes\Models;

if (!defined('ABSPATH')) exit;

/**
 * Old upload paths and the attachment that now answers for them. Paths are
 * upload-relative, not URLs, so redirects survive a domain, HTTPS or CDN change.
 */
class MediaRedirectModel
{
    /** Longest upload-relative path stored. */
    private const MAX_PATH_LENGTH = 2048;

    /** Per query, not cached: a switch_to_blog() after construction must reach the other site's table. */
    private function table(): string
    {
        global $wpdb;
        return $wpdb->prefix . 'bivomedia_media_redirects';
    }

    /**
     * Point an old path at an attachment. Re-recording a path overwrites its
     * target, so a file renamed twice redirects to where it is now.
     */
    public function add(string $old_path, int $attachment_id): bool
    {
        global $wpdb;

        $old_path = $this->normalize($old_path);

        if ($old_path === '' || $attachment_id <= 0) {
            return false;
        }

        // Lookups hash the full path, so a path stored truncated would still
        // resolve; refuse it rather than store a wrong old_path.
        if (strlen($old_path) > self::MAX_PATH_LENGTH) {
            return false;
        }

        // Bound twice because VALUES() is deprecated since MySQL 8.0.20.
        $result = $wpdb->query($wpdb->prepare(
            "INSERT INTO %i (path_hash, old_path, attachment_id, created_at)
             VALUES (%s, %s, %d, %s)
             ON DUPLICATE KEY UPDATE attachment_id = %d",
            $this->table(),
            md5($old_path),
            $old_path,
            $attachment_id,
            current_time('mysql'),
            $attachment_id
        ));

        return $result !== false;
    }

    public function findAttachment(string $old_path): ?int
    {
        global $wpdb;

        $old_path = $this->normalize($old_path);

        if ($old_path === '') {
            return null;
        }

        $id = $wpdb->get_var($wpdb->prepare(
            "SELECT attachment_id FROM %i WHERE path_hash = %s LIMIT 1",
            $this->table(),
            md5($old_path)
        ));

        return $id ? (int) $id : null;
    }

    /** Called when the attachment is deleted: a 301 to a 404 helps no one. */
    public function deleteForAttachment(int $attachment_id): int
    {
        global $wpdb;

        return (int) $wpdb->delete($this->table(), ['attachment_id' => $attachment_id], ['%d']);
    }

    public function deleteByPath(string $old_path): int
    {
        global $wpdb;

        $old_path = $this->normalize($old_path);

        if ($old_path === '') {
            return 0;
        }

        return (int) $wpdb->delete($this->table(), ['path_hash' => md5($old_path)], ['%s']);
    }

    /** Forward slashes, no leading slash, so Windows and URL paths hash alike. */
    private function normalize(string $path): string
    {
        $path = str_replace('\\', '/', trim($path));
        $path = ltrim($path, '/');

        return $path;
    }
}
