<?php

namespace BivoMedia\Classes\Database\Migrations;

use BivoMedia\Classes\Database\DBMigrator;

if (!defined('ABSPATH')) exit;

class FoldersMigrator
{
    public static function migrate(): void
    {
        global $wpdb;

        $table = $wpdb->prefix . 'bivomedia_folders';

        if (DBMigrator::tableExists($table)) {
            return;
        }

        $charset = $wpdb->get_charset_collate();

        // object_type: a folder belongs to exactly one content type.
        // import_source/import_source_ref: the external identity of a folder
        // matched by the migration feature (Services/Migration/), stored on
        // the row rather than in a side table. Both NULL for an unimported
        // folder; MySQL's unique index treats multiple NULLs as distinct.
        dbDelta("CREATE TABLE {$table} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            name VARCHAR(255) NOT NULL,
            parent_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            object_type VARCHAR(50) NOT NULL DEFAULT 'media',
            color VARCHAR(7) NOT NULL DEFAULT '#4f46e5',
            import_source VARCHAR(50) NULL,
            import_source_ref VARCHAR(191) NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY parent_id (parent_id),
            KEY object_type (object_type),
            UNIQUE KEY name_parent_type (name(191), parent_id, object_type),
            UNIQUE KEY import_identity (import_source, import_source_ref)
        ) {$charset};");
    }
}
