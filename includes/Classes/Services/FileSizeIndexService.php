<?php

namespace BivoMedia\Classes\Services;

if (!defined('ABSPATH')) exit;

use BivoMedia\Classes\Models\AttachmentModel;

/**
 * Numeric file-size meta for attachments. The size in `_wp_attachment_metadata`
 * is serialized, so MySQL cannot sort on it.
 */
class FileSizeIndexService
{
    public const META_KEY = '_bivomedia_filesize';
    public const CRON_HOOK = 'bivomedia_index_filesizes';

    private const COMPLETE_FLAG = 'bivomedia_filesize_index_done';
    // Last attachment ID a batch reached, so the next starts after it.
    private const CURSOR_OPTION = 'bivomedia_filesize_index_cursor';
    private const BATCH_SIZE = 100;
    // Per cron run: well inside a typical 30-second limit.
    private const RUN_SECONDS = 15;

    public function register(): void
    {
        // Covers attachment types that never get image metadata (PDF, ZIP).
        add_action('add_attachment', [$this, 'stampAttachment']);

        add_filter('wp_update_attachment_metadata', [$this, 'stampFromMetadata'], 99, 2);

        add_action(self::CRON_HOOK, [$this, 'runScheduledBackfill']);
    }

    public function stampAttachment(int $attachment_id): void
    {
        $size = $this->resolveSize($attachment_id);

        if ($size > 0) {
            update_post_meta($attachment_id, self::META_KEY, $size);
        }
    }

    /**
     * @param array|mixed $metadata
     * @return array|mixed Returned unchanged; this hook only observes.
     */
    public function stampFromMetadata($metadata, int $attachment_id)
    {
        $size = 0;

        if (is_array($metadata) && isset($metadata['filesize'])) {
            $size = (int) $metadata['filesize'];
        }

        if ($size <= 0) {
            // Not resolveSize(): runs before the new metadata is stored, so a
            // read-back would return the blob being replaced.
            $size = $this->sizeFromFile($attachment_id);
        }

        if ($size > 0) {
            update_post_meta($attachment_id, self::META_KEY, $size);
        }

        return $metadata;
    }

    /** Prefers the size WP already recorded (6.0+), else measures the file. */
    public function resolveSize(int $attachment_id): int
    {
        $metadata = wp_get_attachment_metadata($attachment_id);

        if (is_array($metadata) && isset($metadata['filesize'])) {
            return (int) $metadata['filesize'];
        }

        return $this->sizeFromFile($attachment_id);
    }

    private function sizeFromFile(int $attachment_id): int
    {
        $path = get_attached_file($attachment_id);

        // filesize() on an offloaded path can stall or warn, so require a
        // locally readable file first.
        if ($path && is_readable($path)) {
            $size = @filesize($path);

            if (is_int($size) && $size > 0) {
                return $size;
            }
        }

        return 0;
    }

    /** Index a batch of unindexed attachments; returns how many were processed. */
    public function backfill(int $batch = self::BATCH_SIZE): int
    {
        $batch = max(1, min(500, $batch));

        $ids = (new AttachmentModel())->idsMissingMeta(self::META_KEY, (int) get_option(self::CURSOR_OPTION, 0), $batch);

        if (empty($ids)) {
            return 0;
        }

        update_option(self::CURSOR_OPTION, (int) end($ids), false);

        update_meta_cache('post', $ids);

        foreach ($ids as $id) {
            $id = (int) $id;

            // Stamp 0 when unmeasurable, or every batch re-picks the row.
            update_post_meta($id, self::META_KEY, max(0, $this->resolveSize($id)));
        }

        return count($ids);
    }

    public function runScheduledBackfill(): void
    {
        // A short batch means done; counting what's left would scan every attachment.
        $deadline = microtime(true) + self::RUN_SECONDS;

        do {
            $processed = $this->backfill();
            // Keeps a long run's memory flat.
            wp_cache_flush_runtime();
        } while ($processed >= self::BATCH_SIZE && microtime(true) < $deadline);

        if ($processed >= self::BATCH_SIZE) {
            $this->scheduleBackfill();
            return;
        }

        // Autoloaded: scheduleBackfill() reads it on every size-sorted request.
        update_option(self::COMPLETE_FLAG, 1, true);
        delete_option(self::CURSOR_OPTION);
    }

    /** Cheap enough for every size-sorted request; both checks read autoloaded options. */
    public function scheduleBackfill(): void
    {
        if (get_option(self::COMPLETE_FLAG)) {
            return;
        }

        if (!wp_next_scheduled(self::CRON_HOOK)) {
            wp_schedule_single_event(time() + 30, self::CRON_HOOK);
        }
    }

    public static function clearScheduledBackfill(): void
    {
        wp_clear_scheduled_hook(self::CRON_HOOK);
    }

    /** Media uploaded while inactive missed the hooks, so a stale flag can't be trusted. */
    public static function reopenBackfill(): void
    {
        delete_option(self::COMPLETE_FLAG);
        delete_option(self::CURSOR_OPTION);
    }
}
