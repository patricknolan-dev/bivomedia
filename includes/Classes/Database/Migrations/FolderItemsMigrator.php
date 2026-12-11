<?php

namespace BivoMedia\Classes\Database\Migrations;

use BivoMedia\Classes\Database\DBMigrator;

if (!defined('ABSPATH')) exit;

class FolderItemsMigrator
{
    public static function migrate(): void
    {
        global $wpdb;

        $table = $wpdb->prefix . 'bivomedia_folder_items';

        if (DBMigrator::tableExists($table)) {
            return;
        }

        $charset = $wpdb->get_charset_collate();

        // No single-column keys: every lookup is by folder (folder_object),
        // by type and folder (type_folder) or by type and object
        // (type_object), and a key that only duplicates a prefix of those is
        // one more index to write on the busiest table.
        dbDelta("CREATE TABLE {$table} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            folder_id BIGINT(20) UNSIGNED NOT NULL,
            object_id BIGINT(20) UNSIGNED NOT NULL,
            object_type VARCHAR(50) NOT NULL DEFAULT 'media',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY type_folder (object_type, folder_id),
            KEY type_object (object_type, object_id),
            UNIQUE KEY folder_object (folder_id, object_id, object_type)
        ) {$charset};");
    }
}
