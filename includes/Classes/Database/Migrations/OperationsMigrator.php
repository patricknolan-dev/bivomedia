<?php

namespace BivoMedia\Classes\Database\Migrations;

use BivoMedia\Classes\Database\DBMigrator;

if (!defined('ABSPATH')) exit;

class OperationsMigrator
{
    public static function migrate(): void
    {
        global $wpdb;

        $table = $wpdb->prefix . 'bivomedia_operations';

        if (DBMigrator::tableExists($table)) {
            return;
        }

        $charset = $wpdb->get_charset_collate();

        // Append-only: a row is written once and only ever gains its reverted
        // status. payload holds what an undo needs (for a move, each object's
        // folders before it ran) and can run to hundreds of kilobytes, so the
        // few facts the History list needs are duplicated into summary instead.
        dbDelta("CREATE TABLE {$table} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            operation VARCHAR(50) NOT NULL,
            object_type VARCHAR(50) NOT NULL DEFAULT 'media',
            user_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            item_count INT(11) UNSIGNED NOT NULL DEFAULT 0,
            reversible TINYINT(1) NOT NULL DEFAULT 0,
            status VARCHAR(20) NOT NULL DEFAULT 'recorded',
            summary TEXT NULL,
            payload LONGTEXT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            reverted_at DATETIME NULL DEFAULT NULL,
            PRIMARY KEY (id),
            KEY operation (operation),
            KEY created_at (created_at)
        ) {$charset};");
    }
}
