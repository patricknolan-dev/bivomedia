<?php

namespace BivoMedia\Classes\Services\Migration\Adapters;

if (!defined('ABSPATH')) exit;

use BivoMedia\Classes\Models\FolderItemModel;
use BivoMedia\Classes\Services\Migration\MigrationAdapter;

/**
 * Real Media Library (Lite) — verified directly from inc/Activator.php.
 * `wp_realmedialibrary`: id, parent (-1 = root), name. `wp_realmedialibrary_posts`:
 * attachment, fid (-1 = unassigned), isShortcut. Only `fid` (primary
 * membership) is read — FileBird's, PixelVault's and Folders by Premio's own
 * importers all skip `isShortcut` rows too; this adapter does the same rather
 * than guess undocumented semantics.
 */
class RealMediaLibraryAdapter implements MigrationAdapter
{
    public function slug(): string
    {
        return 'real_media_library';
    }

    public function label(): string
    {
        return __('Real Media Library', 'bivomedia');
    }

    public function supportedObjectTypes(): array
    {
        return [FolderItemModel::TYPE_MEDIA];
    }

    public function isAvailable(): array
    {
        global $wpdb;

        $table = $wpdb->prefix . 'realmedialibrary';
        $exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) === $table;

        if (!$exists) {
            return ['active' => false, 'hasData' => false];
        }

        $count = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i", $table));

        return ['active' => true, 'hasData' => $count > 0];
    }

    public function readTree(string $objectType): array
    {
        global $wpdb;

        if ($objectType !== FolderItemModel::TYPE_MEDIA) {
            return [];
        }

        $table = $wpdb->prefix . 'realmedialibrary';
        $posts_table = $wpdb->prefix . 'realmedialibrary_posts';

        $folders = $wpdb->get_results($wpdb->prepare("SELECT id, name, parent FROM %i", $table));
        if (!$folders) {
            return [];
        }

        $items_by_folder = [];
        $relations = $wpdb->get_results($wpdb->prepare(
            "SELECT fid, attachment FROM %i WHERE fid > 0 AND isShortcut = 0",
            $posts_table
        ));
        foreach ($relations as $relation) {
            $items_by_folder[(int) $relation->fid][] = (int) $relation->attachment;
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
        return [__('Shortcut (secondary-reference) assignments are not imported — only a file\'s primary folder.', 'bivomedia')];
    }
}
