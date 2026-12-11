<?php

namespace BivoMedia\Classes\Models;

if (!defined('ABSPATH')) exit;

use BivoMedia\Classes\Helpers\Helper;

class FolderItemModel
{
    public const TYPE_MEDIA = 'media';
    public const TYPE_POST  = 'post';
    public const TYPE_PAGE  = 'page';

    /** The fixed types; every custom post type uses its own slug. */
    public const CORE_TYPES = [
        self::TYPE_MEDIA,
        self::TYPE_POST,
        self::TYPE_PAGE,
    ];

    /** Per query, not cached: a switch_to_blog() after construction must reach the other site's table. */
    private function table(): string
    {
        global $wpdb;
        return $wpdb->prefix . 'bivomedia_folder_items';
    }

    private function foldersTable(): string
    {
        global $wpdb;
        return $wpdb->prefix . 'bivomedia_folders';
    }

    public function addItem(int $folder_id, int $object_id, string $object_type = self::TYPE_MEDIA): ?int
    {
        global $wpdb;

        $existing = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT id FROM %i WHERE folder_id = %d AND object_id = %d AND object_type = %s",
                $this->table(),
                $folder_id,
                $object_id,
                $object_type
            )
        );

        if ($existing) {
            return (int) $existing;
        }

        $inserted = $wpdb->insert($this->table(), [
            'folder_id'   => $folder_id,
            'object_id'   => $object_id,
            'object_type' => $object_type,
            'created_at'  => current_time('mysql'),
        ], ['%d', '%d', '%s', '%s']);

        if ($inserted === false) {
            return null;
        }

        return (int) $wpdb->insert_id;
    }

    public function getFolderObjectIds(int $folder_id, string $object_type = self::TYPE_MEDIA): array
    {
        global $wpdb;

        return $wpdb->get_col(
            $wpdb->prepare(
                "SELECT object_id FROM %i WHERE folder_id = %d AND object_type = %s",
                $this->table(),
                $folder_id,
                $object_type
            )
        ) ?: [];
    }

    /**
     * One page of a folder's objects, in id order.
     *
     * @return int[]
     */
    public function getFolderObjectIdsPage(int $folder_id, string $object_type, int $limit, int $offset): array
    {
        global $wpdb;

        return array_map('intval', $wpdb->get_col(
            $wpdb->prepare(
                "SELECT object_id FROM %i WHERE folder_id = %d AND object_type = %s
                 ORDER BY object_id ASC LIMIT %d OFFSET %d",
                $this->table(),
                $folder_id,
                $object_type,
                max(1, $limit),
                max(0, $offset)
            )
        ) ?: []);
    }

    /**
     * Take an object out of every folder of its type.
     *
     * @return int|false Rows removed, or false when the statement failed.
     */
    public function removeObject(int $object_id, string $object_type = self::TYPE_MEDIA)
    {
        global $wpdb;

        return $wpdb->delete($this->table(), [
            'object_id'   => $object_id,
            'object_type' => $object_type,
        ], ['%d', '%s']);
    }

    /**
     * Put every object in exactly $new_folder_id (no folder for 0), with one
     * DELETE and one INSERT per chunk.
     *
     * @param  int[] $object_ids
     * @return bool False when a statement failed; the transaction then rolls
     *              everything back.
     */
    public function moveMany(array $object_ids, int $new_folder_id, string $object_type = self::TYPE_MEDIA): bool
    {
        $object_ids = array_values(array_unique(array_filter(array_map('absint', $object_ids))));
        if (!$object_ids) {
            return true;
        }

        return Helper::transaction(fn () => $this->moveManyStatements($object_ids, $new_folder_id, $object_type));
    }

    /**
     * Set each object's folders outright: clear its memberships of the type,
     * then add the given folders. One transaction, batched per 500 rows.
     *
     * @param array<int, int[]> $memberships Object id => folder ids (empty: filed nowhere).
     */
    public function replaceMemberships(array $memberships, string $object_type = self::TYPE_MEDIA): bool
    {
        global $wpdb;

        $object_ids = array_values(array_filter(array_map('absint', array_keys($memberships))));
        if (!$object_ids) {
            return true;
        }

        $rows = [];
        foreach ($memberships as $object_id => $folder_ids) {
            foreach (array_unique(array_filter(array_map('absint', (array) $folder_ids))) as $folder_id) {
                $rows[] = [$folder_id, absint($object_id)];
            }
        }

        return (bool) Helper::transaction(function () use ($wpdb, $object_ids, $rows, $object_type): bool {
            // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Generated placeholder lists; every value is bound.
            foreach (array_chunk($object_ids, 500) as $chunk) {
                $placeholders = implode(',', array_fill(0, count($chunk), '%d'));
                if ($wpdb->query($wpdb->prepare("DELETE FROM %i WHERE object_type = %s AND object_id IN ($placeholders)", $this->table(), $object_type, ...$chunk)) === false) {
                    return false;
                }
            }

            $now = current_time('mysql');
            foreach (array_chunk($rows, 500) as $chunk) {
                $values = implode(',', array_fill(0, count($chunk), '(%d, %d, %s, %s)'));
                $args   = [];
                foreach ($chunk as [$folder_id, $object_id]) {
                    array_push($args, $folder_id, $object_id, $object_type, $now);
                }
                if ($wpdb->query($wpdb->prepare("INSERT IGNORE INTO %i (folder_id, object_id, object_type, created_at) VALUES $values", $this->table(), ...$args)) === false) {
                    return false;
                }
            }
            // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber

            return true;
        });
    }

    /**
     * @param int[] $object_ids Already absint()ed and non-empty.
     */
    private function moveManyStatements(array $object_ids, int $new_folder_id, string $object_type): bool
    {
        global $wpdb;

        foreach (array_chunk($object_ids, 500) as $chunk) {
            $placeholders = implode(',', array_fill(0, count($chunk), '%d'));

            // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
            $deleted = $wpdb->query(
                $wpdb->prepare(
                    "DELETE FROM %i WHERE object_type = %s AND object_id IN ($placeholders)",
                    $this->table(),
                    $object_type,
                    ...$chunk
                )
            );
            if ($deleted === false) {
                return false;
            }

            if ($new_folder_id > 0) {
                $now  = current_time('mysql');
                $rows = implode(',', array_fill(0, count($chunk), '(%d, %d, %s, %s)'));
                $args = [];
                foreach ($chunk as $object_id) {
                    array_push($args, $new_folder_id, $object_id, $object_type, $now);
                }
                // IGNORE: a concurrent request may have re-added a row since the DELETE.
                $inserted = $wpdb->query(
                    $wpdb->prepare(
                        "INSERT IGNORE INTO %i (folder_id, object_id, object_type, created_at) VALUES $rows",
                        $this->table(),
                        ...$args
                    )
                );
                if ($inserted === false) {
                    return false;
                }
            }
            // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
        }

        return true;
    }

    /**
     * File objects into one folder without taking them out of any other.
     * Only existing posts, so an undo skips ids deleted since.
     *
     * @param int[] $object_ids
     * @return int Rows added.
     */
    public function addMany(int $folder_id, array $object_ids, string $object_type = self::TYPE_MEDIA): int
    {
        global $wpdb;

        $object_ids = array_values(array_unique(array_filter(array_map('absint', $object_ids))));
        if ($folder_id <= 0 || !$object_ids) {
            return 0;
        }

        $post_type = $object_type === self::TYPE_MEDIA ? 'attachment' : $object_type;
        $added     = 0;
        $now       = current_time('mysql');

        foreach (array_chunk($object_ids, 500) as $chunk) {
            $placeholders = implode(',', array_fill(0, count($chunk), '%d'));
            // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
            $added += (int) $wpdb->query($wpdb->prepare(
                "INSERT IGNORE INTO %i (folder_id, object_id, object_type, created_at)
                 SELECT %d, ID, %s, %s FROM %i WHERE post_type = %s AND ID IN ({$placeholders})",
                $this->table(),
                $folder_id,
                $object_type,
                $now,
                $wpdb->posts,
                $post_type,
                ...$chunk
            ));
            // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
        }

        return $added;
    }

    /** Every folder membership row, of every type. */
    public function countAll(): int
    {
        global $wpdb;

        return (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i", $this->table()));
    }

    /** Distinct objects filed under any type but $object_type. */
    public function countOrganizedExcept(string $object_type): int
    {
        global $wpdb;

        return (int) $wpdb->get_var(
            $wpdb->prepare("SELECT COUNT(DISTINCT object_id) FROM %i WHERE object_type != %s", $this->table(), $object_type)
        );
    }

    /**
     * Filed objects that are another user's private post: counted by
     * getTotalCount() but not by a 'readable' wp_count_posts().
     */
    public function countFiledPrivateOfOthers(string $object_type, string $post_type, int $user_id): int
    {
        global $wpdb;

        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(DISTINCT i.object_id) FROM %i i
             INNER JOIN %i p ON p.ID = i.object_id
             WHERE i.object_type = %s AND p.post_type = %s AND p.post_status = 'private' AND p.post_author != %d",
            $this->table(),
            $wpdb->posts,
            $object_type,
            $post_type,
            $user_id
        ));
    }

    /**
     * countFiledPrivateOfOthers() per folder, for the counts in the tree.
     *
     * @return array<int, int> folder id => count, only folders that have any.
     */
    public function countFiledPrivateOfOthersByFolder(string $object_type, string $post_type, int $user_id): array
    {
        global $wpdb;

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT i.folder_id, COUNT(*) AS n FROM %i i
             INNER JOIN %i p ON p.ID = i.object_id
             WHERE i.object_type = %s AND p.post_type = %s AND p.post_status = 'private' AND p.post_author != %d
             GROUP BY i.folder_id",
            $this->table(),
            $wpdb->posts,
            $object_type,
            $post_type,
            $user_id
        ));

        $counts = [];
        foreach ($rows ?: [] as $row) {
            $counts[(int) $row->folder_id] = (int) $row->n;
        }

        return $counts;
    }

    public function getTotalCount(string $object_type = ''): int
    {
        global $wpdb;

        if ($object_type && self::isValidType($object_type)) {
            return (int) $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT COUNT(DISTINCT object_id) FROM %i WHERE object_type = %s",
                    $this->table(),
                    $object_type
                )
            );
        }

        return (int) $wpdb->get_var(
            $wpdb->prepare("SELECT COUNT(DISTINCT object_id) FROM %i", $this->table())
        );
    }

    /**
     * Prepared subquery of every filed object of a type, for NOT IN (…)
     * ("Uncategorized"). A post__not_in list would be library-sized.
     */
    public function organizedSql(string $object_type): string
    {
        global $wpdb;

        return $wpdb->prepare(
            "SELECT DISTINCT object_id FROM %i WHERE object_type = %s",
            $this->table(),
            $object_type
        );
    }

    /**
     * Prepared subquery of the objects of one type in any of the given
     * folders, for embedding in IN (…) or FROM (…).
     *
     * @param  int[] $folder_ids
     * @return string|null null when there are no folders, so no objects.
     */
    public function inFoldersSql(array $folder_ids, string $object_type): ?string
    {
        global $wpdb;

        $folder_ids = array_values(array_filter(array_map('intval', $folder_ids)));
        if (!$folder_ids) {
            return null;
        }

        // Only "%d,%d,…" is interpolated; the ids are bound by prepare().
        $placeholders = implode(',', array_fill(0, count($folder_ids), '%d'));
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
        return $wpdb->prepare(
            "SELECT DISTINCT object_id FROM %i WHERE object_type = %s AND folder_id IN ({$placeholders})",
            $this->table(),
            $object_type,
            ...$folder_ids
        );
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
    }

    /**
     * How many objects of a type sit in any of the given folders.
     *
     * @param int[] $folder_ids
     */
    public function countInFolders(array $folder_ids, string $object_type): int
    {
        global $wpdb;

        $inside = $this->inFoldersSql($folder_ids, $object_type);
        if ($inside === null) {
            return 0;
        }

        // $inside is already prepared; the sniff only sees inline prepare() calls.
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
        return (int) $wpdb->get_var("SELECT COUNT(*) FROM ({$inside}) AS inside");
    }

    /**
     * File every object of a folder in another folder as well. Only items of
     * the source folder's own type are copied.
     */
    public function copyFolderItems(int $source_id, int $target_id): bool
    {
        global $wpdb;

        return false !== $wpdb->query(
            $wpdb->prepare(
                "INSERT IGNORE INTO %i (folder_id, object_id, object_type, created_at)
                 SELECT %d, i.object_id, i.object_type, %s
                 FROM %i i
                 INNER JOIN %i f ON f.id = i.folder_id AND f.object_type = i.object_type
                 WHERE i.folder_id = %d",
                $this->table(),
                $target_id,
                current_time('mysql'),
                $this->table(),
                $this->foldersTable(),
                $source_id
            )
        );
    }

    /** Folder rows for many objects, keyed by object_id. */
    public function getObjectFoldersBulk(array $object_ids, string $object_type = self::TYPE_MEDIA): array
    {
        global $wpdb;

        if (empty($object_ids)) {
            return [];
        }

        $object_ids = array_values(array_unique(array_map('absint', $object_ids)));
        $rows = [];

        // Chunks split by object, so each object's folders stay in name order.
        foreach (array_chunk($object_ids, 500) as $chunk) {
            $placeholders = implode(',', array_fill(0, count($chunk), '%d'));

            // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $chunk_rows = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT fi.object_id, f.id AS folder_id, f.name AS folder_name, f.color AS folder_color
                     FROM %i fi
                     INNER JOIN %i f ON f.id = fi.folder_id
                     WHERE fi.object_id IN ($placeholders) AND fi.object_type = %s
                     ORDER BY f.name ASC",
                    $this->table(),
                    $this->foldersTable(),
                    ...array_merge($chunk, [$object_type])
                )
            ) ?: [];
            // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

            array_push($rows, ...$chunk_rows);
        }

        $result = [];
        foreach ($rows as $row) {
            $oid = (int) $row->object_id;
            if (!isset($result[$oid])) {
                $result[$oid] = [];
            }
            $result[$oid][] = $row;
        }

        return $result;
    }

    /**
     * Whether a string is a usable object type: a core type or a registered
     * post type ('attachment' is stored as TYPE_MEDIA). Call on or after `init`.
     */
    public static function isValidType(string $type): bool
    {
        if (in_array($type, self::CORE_TYPES, true)) {
            return true;
        }

        return $type !== 'attachment' && post_type_exists($type);
    }
}
