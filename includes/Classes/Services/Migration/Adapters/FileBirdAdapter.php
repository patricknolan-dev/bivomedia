<?php

namespace BivoMedia\Classes\Services\Migration\Adapters;

if (!defined('ABSPATH')) exit;

use BivoMedia\Classes\Models\FolderItemModel;
use BivoMedia\Classes\Services\Migration\MigrationAdapter;

/**
 * FileBird 6.5.8 — verified directly from includes/Install.php.
 * `wp_fbv`: id, name, parent, type (0 = folder, 1 = a "collection", a saved
 * selection rather than a hierarchy node — excluded here). `wp_fbv_attachment_folder`:
 * folder_id, attachment_id, read-only, media only.
 */
class FileBirdAdapter implements MigrationAdapter
{
    private const TYPE_FOLDER = 0;

    public function slug(): string
    {
        return 'filebird';
    }

    public function label(): string
    {
        return __('FileBird', 'bivomedia');
    }

    public function supportedObjectTypes(): array
    {
        return [FolderItemModel::TYPE_MEDIA];
    }

    public function isAvailable(): array
    {
        global $wpdb;

        $table = $wpdb->prefix . 'fbv';
        $exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) === $table;

        if (!$exists) {
            return ['active' => false, 'hasData' => false];
        }

        $count = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM %i WHERE type = %d",
            $table,
            self::TYPE_FOLDER
        ));

        return ['active' => true, 'hasData' => $count > 0];
    }

    public function readTree(string $objectType): array
    {
        global $wpdb;

        if ($objectType !== FolderItemModel::TYPE_MEDIA) {
            return [];
        }

        $table = $wpdb->prefix . 'fbv';
        $relation_table = $wpdb->prefix . 'fbv_attachment_folder';

        $folders = $wpdb->get_results($wpdb->prepare(
            "SELECT id, name, parent FROM %i WHERE type = %d",
            $table,
            self::TYPE_FOLDER
        ));

        if (!$folders) {
            return [];
        }

        $items_by_folder = [];
        $relations = $wpdb->get_results($wpdb->prepare("SELECT folder_id, attachment_id FROM %i", $relation_table));
        foreach ($relations as $relation) {
            $items_by_folder[(int) $relation->folder_id][] = (int) $relation->attachment_id;
        }

        $tree = [];
        foreach ($folders as $folder) {
            $tree[] = [
                'source_ref'        => (string) $folder->id,
                'name'               => (string) $folder->name,
                'parent_source_ref' => $folder->parent > 0 ? (string) $folder->parent : null,
                'item_ids'           => $items_by_folder[(int) $folder->id] ?? [],
                'unresolved_items'   => 0,
            ];
        }

        return $tree;
    }

    public function verificationLevel(): string
    {
        return 'verified';
    }

    public function caveats(): array
    {
        return [__('FileBird "collections" (saved selections, not folders) are not imported.', 'bivomedia')];
    }
}
