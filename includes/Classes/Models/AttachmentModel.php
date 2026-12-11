<?php

namespace BivoMedia\Classes\Models;

if (!defined('ABSPATH')) exit;

/**
 * Lookups on WordPress's posts and postmeta tables: attachments and posts by
 * path, file name or slug, and attachments missing a meta key.
 */
class AttachmentModel
{
    /** Ids per IN (…) query. */
    private const CHUNK = 500;

    /**
     * Past this many paths one paged scan beats chunked IN (…) queries:
     * meta_value has no index, so each chunk reads every path anyway.
     */
    private const SCAN_ABOVE = 2000;

    /** Rows per page of that scan. */
    private const SCAN_PAGE = 5000;

    /**
     * Compare key ignoring case and accents, as the meta_value collation
     * does, so a row SQL returns is found again under its key.
     */
    public static function matchKey(string $value): string
    {
        $value = mb_strtolower($value);

        if (function_exists('normalizer_normalize')) {
            $decomposed = normalizer_normalize($value, \Normalizer::FORM_D);
            if (is_string($decomposed)) {
                $value = $decomposed;
            }
        } else {
            // A fixed locale: German, Danish and Catalan rules spell "ä" as "ae", where the collation reads "a".
            $value = remove_accents($value, 'en_US');
        }

        $stripped = preg_replace('/\p{Mn}+/u', '', $value);

        return is_string($stripped) ? $stripped : $value;
    }

    /**
     * Attachment ids by `_wp_attached_file` path. Where two share a path,
     * the lowest id wins.
     *
     * @param  string[] $paths
     * @return array<string, int> matchKey(path) => attachment id.
     */
    public function idsByAttachedFile(array $paths): array
    {
        global $wpdb;

        $paths = array_values(array_unique(array_filter(array_map('strval', $paths), static fn(string $p) => $p !== '')));
        $found = [];

        if (count($paths) > self::SCAN_ABOVE) {
            $wanted = array_fill_keys(array_map([self::class, 'matchKey'], $paths), true);

            $this->eachAttachedFile(static function (object $row) use (&$found, $wanted): void {
                $key = self::matchKey((string) $row->path);
                if (isset($wanted[$key])) {
                    $found[$key] = isset($found[$key]) ? min($found[$key], (int) $row->post_id) : (int) $row->post_id;
                }
            });

            return $found;
        }

        foreach (array_chunk($paths, self::CHUNK) as $chunk) {
            $placeholders = implode(',', array_fill(0, count($chunk), '%s'));
            // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT meta_value AS path, MIN(post_id) AS id
                   FROM %i
                  WHERE meta_key = '_wp_attached_file' AND meta_value IN ({$placeholders})
                  GROUP BY meta_value",
                $wpdb->postmeta,
                ...$chunk
            ));
            // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber

            foreach ($rows ?: [] as $row) {
                $key = self::matchKey((string) $row->path);
                $found[$key] = isset($found[$key]) ? min($found[$key], (int) $row->id) : (int) $row->id;
            }
        }

        return $found;
    }

    /**
     * Attachments by file name, in one pass over every stored path.
     *
     * @param  string[] $filenames
     * @return array<string, object[]> matchKey(file name) => rows with post_id, path and mime.
     */
    public function attachmentsByBasename(array $filenames): array
    {
        $wanted = [];
        foreach ($filenames as $filename) {
            if ((string) $filename !== '') {
                $wanted[self::matchKey((string) $filename)] = true;
            }
        }

        $found = [];
        if (!$wanted) {
            return $found;
        }

        $this->eachAttachedFile(static function (object $row) use (&$found, $wanted): void {
            if ($row->post_type !== 'attachment') {
                return;
            }

            $key = self::matchKey(wp_basename((string) $row->path));
            if (isset($wanted[$key])) {
                $found[$key][] = (object) [
                    'post_id' => (int) $row->post_id,
                    'path'    => (string) $row->path,
                    'mime'    => (string) $row->mime,
                ];
            }
        });

        return $found;
    }

    /**
     * Visit every stored attachment path, a page at a time in meta_id order.
     *
     * @param callable(object): void $visit Gets post_id, path, post_type and mime.
     */
    private function eachAttachedFile(callable $visit): void
    {
        global $wpdb;

        $after = 0;

        do {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT pm.meta_id, pm.post_id, pm.meta_value AS path, p.post_type, p.post_mime_type AS mime
                   FROM %i pm
                   LEFT JOIN %i p ON p.ID = pm.post_id
                  WHERE pm.meta_key = '_wp_attached_file' AND pm.meta_id > %d
                  ORDER BY pm.meta_id
                  LIMIT %d",
                $wpdb->postmeta,
                $wpdb->posts,
                $after,
                self::SCAN_PAGE
            )) ?: [];

            foreach ($rows as $row) {
                $visit($row);
            }

            $after = $rows ? (int) end($rows)->meta_id : 0;
        } while (count($rows) === self::SCAN_PAGE);
    }

    /**
     * Post ids of one type by slug. A slug can be shared, so each maps to
     * every id that has it. Keys are lowercased: post_name compares case-insensitively.
     *
     * @param  string[] $slugs
     * @return array<string, int[]> Lowercased slug => ids.
     */
    public function idsBySlug(array $slugs, string $post_type): array
    {
        global $wpdb;

        $slugs = array_values(array_unique(array_filter(array_map('strval', $slugs), static fn(string $s) => $s !== '')));
        $found = [];

        foreach (array_chunk($slugs, self::CHUNK) as $chunk) {
            $placeholders = implode(',', array_fill(0, count($chunk), '%s'));
            // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT ID, post_name FROM %i WHERE post_type = %s AND post_name IN ({$placeholders})",
                $wpdb->posts,
                $post_type,
                ...$chunk
            ));
            // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber

            foreach ($rows ?: [] as $row) {
                $found[mb_strtolower((string) $row->post_name)][] = (int) $row->ID;
            }
        }

        return $found;
    }

    /**
     * Mime type and stored path of each post, without loading WP_Post
     * objects or meta into the cache. A post with no file has path ''.
     *
     * @param  int[] $ids
     * @return array<int, array{mime: string, path: string}> Id => fields.
     */
    public function attachedFilesByIds(array $ids): array
    {
        global $wpdb;

        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        $found = [];

        foreach (array_chunk($ids, self::CHUNK) as $chunk) {
            $placeholders = implode(',', array_fill(0, count($chunk), '%d'));
            // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT p.ID, p.post_mime_type, pm.meta_value AS path
                   FROM %i p
                   LEFT JOIN %i pm ON pm.post_id = p.ID AND pm.meta_key = '_wp_attached_file'
                  WHERE p.ID IN ({$placeholders})
                  ORDER BY pm.meta_id",
                $wpdb->posts,
                $wpdb->postmeta,
                ...$chunk
            ));
            // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber

            foreach ($rows ?: [] as $row) {
                // The first path wins, as get_post_meta( …, true ) would return.
                if (!isset($found[(int) $row->ID])) {
                    $found[(int) $row->ID] = [
                        'mime' => (string) $row->post_mime_type,
                        'path' => (string) $row->path,
                    ];
                }
            }
        }

        return $found;
    }

    /**
     * @param  int[] $ids
     * @return array<int, string> Id => post_name.
     */
    public function slugsByIds(array $ids): array
    {
        global $wpdb;

        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        $found = [];

        foreach (array_chunk($ids, self::CHUNK) as $chunk) {
            $placeholders = implode(',', array_fill(0, count($chunk), '%d'));
            // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT ID, post_name FROM %i WHERE ID IN ({$placeholders})",
                $wpdb->posts,
                ...$chunk
            ));
            // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber

            foreach ($rows ?: [] as $row) {
                $found[(int) $row->ID] = (string) $row->post_name;
            }
        }

        return $found;
    }

    /**
     * Attachment ids after $after_id that have no $meta_key, in id order.
     * An anti-join plans far better than NOT IN (subquery) on large libraries.
     *
     * @return int[]
     */
    public function idsMissingMeta(string $meta_key, int $after_id, int $limit): array
    {
        global $wpdb;

        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT p.ID
               FROM %i p
               LEFT JOIN %i pm
                      ON pm.post_id = p.ID AND pm.meta_key = %s
              WHERE p.post_type = 'attachment'
                AND p.ID > %d
                AND pm.post_id IS NULL
              ORDER BY p.ID
              LIMIT %d",
            $wpdb->posts,
            $wpdb->postmeta,
            $meta_key,
            $after_id,
            $limit
        ));

        return array_map('intval', $ids ?: []);
    }
}
