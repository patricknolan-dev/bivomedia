<?php

namespace BivoMedia\Classes\Database;

use BivoMedia\Classes\Database\Migrations\FolderItemsMigrator;
use BivoMedia\Classes\Database\Migrations\FoldersMigrator;
use BivoMedia\Classes\Database\Migrations\MediaRedirectsMigrator;
use BivoMedia\Classes\Database\Migrations\OperationsMigrator;

if (!defined('ABSPATH')) exit;

/**
 * Runs every (idempotent) table migrator, on activation and whenever the
 * stored DB version is behind BIVOMEDIA_DB_VERSION. To change a table, edit
 * its CREATE TABLE, add a check for existing tables, and bump the version.
 */
class DBMigrator
{
    public static function run(): void
    {
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        FoldersMigrator::migrate();
        FolderItemsMigrator::migrate();
        MediaRedirectsMigrator::migrate();
        OperationsMigrator::migrate();
    }

    /** admin_init: runs the migrators once after BIVOMEDIA_DB_VERSION is bumped. */
    public static function maybeMigrate(): void
    {
        if (!current_user_can('activate_plugins')) {
            return;
        }

        $current = get_option('bivomedia_db_version');
        if ($current && version_compare($current, BIVOMEDIA_DB_VERSION, '>=')) {
            return;
        }

        if (get_transient('bivomedia_db_migration_lock')) {
            return;
        }

        set_transient('bivomedia_db_migration_lock', 1, 5 * MINUTE_IN_SECONDS);
        self::run();
        update_option('bivomedia_db_version', BIVOMEDIA_DB_VERSION, true);
        delete_transient('bivomedia_db_migration_lock');
    }

    /**
     * Not "IF NOT EXISTS": dbDelta() would read the table name as "IF".
     * esc_like() because the prefix's underscores are LIKE wildcards.
     */
    public static function tableExists(string $table): bool
    {
        global $wpdb;

        return $wpdb->get_var(
            $wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))
        ) === $table;
    }
}
