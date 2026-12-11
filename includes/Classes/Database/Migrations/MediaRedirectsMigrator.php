<?php

namespace BivoMedia\Classes\Database\Migrations;

use BivoMedia\Classes\Database\DBMigrator;

if (!defined('ABSPATH')) exit;

class MediaRedirectsMigrator
{
    public static function migrate(): void
    {
        global $wpdb;

        $table = $wpdb->prefix . 'bivomedia_media_redirects';

        if (DBMigrator::tableExists($table)) {
            return;
        }

        $charset = $wpdb->get_charset_collate();

        // path_hash rather than a UNIQUE index on old_path: an upload path can
        // exceed the 191 characters a utf8mb4 unique index allows, and two long
        // paths sharing a prefix are not the same file.
        dbDelta("CREATE TABLE {$table} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            path_hash CHAR(32) NOT NULL,
            old_path TEXT NOT NULL,
            attachment_id BIGINT(20) UNSIGNED NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY path_hash (path_hash),
            KEY attachment_id (attachment_id)
        ) {$charset};");
    }
}
