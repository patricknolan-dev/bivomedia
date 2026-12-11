<?php

namespace BivoMedia\Classes\Models;

if (!defined('ABSPATH')) exit;

use BivoMedia\Classes\Helpers\Helper;

class FolderModel
{
    /** Matches the column default in FoldersMigrator; keep in sync with DEFAULT_FOLDER_COLOR in src/media-library/constants.js. */
    public const DEFAULT_COLOR = '#4f46e5';

    /** Per query, not cached: a switch_to_blog() after construction must reach the other site's table. */
    private function table(): string
    {
        global $wpdb;
        return $wpdb->prefix . 'bivomedia_folders';
    }

    private function itemsTable(): string
    {
        global $wpdb;
        return $wpdb->prefix . 'bivomedia_folder_items';
    }

    /**
     * All folders of one content type, with their item counts.
     *
     * @param string $object_type Object type slug.
     * @return array
     */
    public function getFolders(string $object_type = 'media'): array
    {
        global $wpdb;

        $folders = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT f.*, COALESCE(c.item_count, 0) AS item_count
                 FROM %i f
                 LEFT JOIN (
                     SELECT folder_id, COUNT(*) AS item_count
                     FROM %i WHERE object_type = %s GROUP BY folder_id
                 ) c ON c.folder_id = f.id
                 WHERE f.object_type = %s
                 ORDER BY f.name ASC",
                $this->table(),
                $this->itemsTable(),
                $object_type,
                $object_type
            )
        );

        return $folders ?: [];
    }

    public function getFolder(int $id): ?object
    {
        global $wpdb;

        // Only items of the folder's own type count; stray rows are ignored.
        return $wpdb->get_row(
            $wpdb->prepare(
                "SELECT f.*, (
                     SELECT COUNT(*) FROM %i i
                     WHERE i.folder_id = f.id AND i.object_type = f.object_type
                 ) AS item_count
                 FROM %i f
                 WHERE f.id = %d",
                $this->itemsTable(),
                $this->table(),
                $id
            )
        );
    }

    public function createFolder(array $data): int
    {
        global $wpdb;

        $inserted = $wpdb->insert($this->table(), [
            'name'        => $data['name'],
            'parent_id'   => $data['parent_id'] ?? 0,
            'object_type' => $data['object_type'] ?? 'media',
            'color'       => $data['color'] ?? self::DEFAULT_COLOR,
            'created_at'  => current_time('mysql'),
        ], ['%s', '%d', '%s', '%s', '%s']);

        if ($inserted === false) {
            return 0;
        }

        return (int) $wpdb->insert_id;
    }

    public function updateFolder(int $id, array $data): bool
    {
        global $wpdb;

        $update = [];
        $format = [];

        if (isset($data['name'])) {
            $update['name'] = $data['name'];
            $format[] = '%s';
        }

        if (array_key_exists('parent_id', $data)) {
            $update['parent_id'] = $data['parent_id'];
            $format[] = '%d';
        }

        if (isset($data['color'])) {
            $update['color'] = $data['color'];
            $format[] = '%s';
        }

        if (empty($update)) {
            return false;
        }

        $result = $wpdb->update($this->table(), $update, ['id' => $id], $format, ['%d']);

        return $result !== false;
    }

    public function deleteFolder(int $id): bool
    {
        global $wpdb;

        $folder = $this->getFolder($id);
        if (!$folder) {
            return false;
        }

        // One transaction, so a failure part-way can't leave an emptied folder
        // or children re-parented away from a folder that still exists.
        return Helper::transaction(function () use ($wpdb, $id, $folder) {
            if ($wpdb->delete($this->itemsTable(), ['folder_id' => $id], ['%d']) === false) {
                return false;
            }

            $reparented = $wpdb->update(
                $this->table(),
                ['parent_id' => (int) $folder->parent_id],
                ['parent_id' => $id],
                ['%d'],
                ['%d']
            );
            if ($reparented === false) {
                return false;
            }

            return $wpdb->delete($this->table(), ['id' => $id], ['%d']) !== false;
        });
    }

    /**
     * Names are unique per parent within one type's tree. Compares the first
     * 191 characters, as the unique key (name(191), parent_id, object_type) does.
     */
    public function duplicateExists(string $name, int $parent_id, int $exclude_id = 0, string $object_type = 'media'): bool
    {
        global $wpdb;

        return (bool) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM %i WHERE LEFT(name, 191) = LEFT(%s, 191) AND parent_id = %d AND object_type = %s AND id != %d",
                $this->table(),
                $name,
                $parent_id,
                $object_type,
                $exclude_id
            )
        );
    }

    /** One query for the whole hierarchy, then a walk in PHP. */
    public function isDescendantOf(int $folder_id, int $ancestor_id): bool
    {
        $parents = $this->getParentMap();
        $current = $folder_id;
        $visited = [];

        while ($current > 0) {
            if (isset($visited[$current])) {
                break;
            }
            $visited[$current] = true;

            if ($current === $ancestor_id) {
                return true;
            }

            $current = $parents[$current] ?? 0;
        }

        return false;
    }

    /**
     * Put a deleted folder back under its old id, so whatever still refers
     * to that id finds it again.
     *
     * @param array{id: int, name: string, parent_id: int, object_type: string, color: string, created_at: string} $row
     */
    public function restoreFolder(array $row): bool
    {
        global $wpdb;

        return false !== $wpdb->insert($this->table(), [
            'id'          => $row['id'],
            'name'        => $row['name'],
            'parent_id'   => $row['parent_id'],
            'object_type' => $row['object_type'],
            'color'       => $row['color'],
            'created_at'  => $row['created_at'],
        ], ['%d', '%s', '%d', '%s', '%s', '%s']);
    }

    /**
     * Move folders back under $parent_id, but only those still where a delete
     * left them ($from): one moved since was moved on purpose.
     *
     * @param int[] $ids
     */
    public function reparentFrom(array $ids, int $from, int $parent_id): int
    {
        global $wpdb;

        $ids = array_values(array_filter(array_map('intval', $ids)));
        if (!$ids) {
            return 0;
        }

        $placeholders = implode(',', array_fill(0, count($ids), '%d'));
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
        return (int) $wpdb->query($wpdb->prepare(
            "UPDATE %i SET parent_id = %d WHERE parent_id = %d AND id IN ({$placeholders})",
            $this->table(),
            $parent_id,
            $from,
            ...$ids
        ));
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
    }

    /**
     * Record the external identity a migration import matched, so the next
     * run finds the folder without guessing by name. Both columns or neither.
     */
    public function stampIdentity(int $id, string $source, string $ref): bool
    {
        global $wpdb;

        return false !== $wpdb->update(
            $this->table(),
            ['import_source' => $source, 'import_source_ref' => $ref],
            ['id' => $id],
            ['%s', '%s'],
            ['%d']
        );
    }

    public function getChildren(int $parent_id): array
    {
        global $wpdb;

        return $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM %i WHERE parent_id = %d ORDER BY name ASC",
                $this->table(),
                $parent_id
            )
        ) ?: [];
    }

    /** Folders of every type. */
    public function countAll(): int
    {
        global $wpdb;

        return (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i", $this->table()));
    }

    /**
     * Every object type that has a folder, including switched-off types.
     *
     * @return string[]
     */
    public function storedObjectTypes(): array
    {
        global $wpdb;

        return $wpdb->get_col($wpdb->prepare("SELECT DISTINCT object_type FROM %i", $this->table())) ?: [];
    }

    public function getTree(string $object_type = 'media'): array
    {
        return $this->buildTree($this->getFolders($object_type));
    }

    /**
     * @param  int[] $ids
     * @return array<int, string>
     */
    public function getNames(array $ids): array
    {
        global $wpdb;

        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (!$ids) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($ids), '%d'));
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT id, name FROM %i WHERE id IN ($placeholders)",
                $this->table(),
                ...$ids
            )
        ) ?: [];
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber

        $names = [];
        foreach ($rows as $row) {
            $names[(int) $row->id] = (string) $row->name;
        }

        return $names;
    }

    /**
     * The ids among $ids that are folders of one type, in no set order.
     *
     * @param  int[] $ids
     * @return int[]
     */
    public function idsOfType(array $ids, string $object_type): array
    {
        global $wpdb;

        $ids = array_values(array_map('intval', $ids));
        if (!$ids) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($ids), '%d'));
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $placeholders is one %d per id.
        $found = $wpdb->get_col($wpdb->prepare(
            "SELECT id FROM %i WHERE object_type = %s AND id IN ($placeholders)",
            array_merge([$this->table(), $object_type], $ids)
        ));
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber

        return array_map('intval', $found ?: []);
    }

    /**
     * Every folder's parent, whatever its type, for walking the hierarchy.
     *
     * @return array<int, int>
     */
    public function getParentMap(): array
    {
        global $wpdb;

        $rows = $wpdb->get_results($wpdb->prepare("SELECT id, parent_id FROM %i", $this->table())) ?: [];

        $map = [];
        foreach ($rows as $row) {
            $map[(int) $row->id] = (int) $row->parent_id;
        }

        return $map;
    }

    private function buildTree(array $folders): array
    {
        // Grouped by parent to avoid an O(n²) scan. Only what hangs off the
        // root is built, so orphans stay out.
        $by_parent = [];

        foreach ($folders as $folder) {
            $by_parent[(int) $folder->parent_id][] = $folder;
        }

        return $this->treeLevel($by_parent, 0);
    }

    /**
     * @param array<int, object[]> $by_parent
     */
    private function treeLevel(array $by_parent, int $parent_id): array
    {
        $level = [];

        foreach ($by_parent[$parent_id] ?? [] as $folder) {
            $node = (array) $folder;
            $node['children'] = $this->treeLevel($by_parent, (int) $folder->id);
            $level[] = $node;
        }

        return $level;
    }

    /**
     * Flatten a getTree() tree into depth-first rows for a dropdown or list.
     *
     * @param  array $tree
     * @return array<int, array{id: int, name: string, depth: int, color: string, item_count: int}>
     */
    public static function flattenTree(array $tree, int $depth = 0): array
    {
        $flat = [];
        self::flattenInto($flat, $tree, $depth);

        return $flat;
    }

    private static function flattenInto(array &$flat, array $tree, int $depth): void
    {
        foreach ($tree as $node) {
            $flat[] = [
                'id'         => (int) $node['id'],
                'name'       => (string) $node['name'],
                'depth'      => $depth,
                'color'      => (string) ($node['color'] ?? self::DEFAULT_COLOR),
                'item_count' => (int) ($node['item_count'] ?? 0),
            ];

            if (!empty($node['children'])) {
                self::flattenInto($flat, $node['children'], $depth + 1);
            }
        }
    }
}
