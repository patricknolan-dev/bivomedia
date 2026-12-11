<?php
/**
 * Removes BivoMedia's tables, options, transients, postmeta and backups on
 * each site that switched on "Clear All Data"; other sites keep their data.
 * The setting is read from the option, as plugin classes aren't loaded here.
 */

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

function bivomedia_uninstall_wanted(): bool
{
    $settings = get_option('bivomedia_settings');

    return is_array($settings) && !empty($settings['clear_all_data']);
}

function bivomedia_uninstall_site(): void
{
    global $wpdb;

    // Read before the folders table goes.
    $object_types = bivomedia_uninstall_object_types();

    // Pro's uninstall reads clear_all_data from the settings deleted below,
    // so leave it the answer while Pro's data is still here.
    if (get_option('bivomedia_pro_version') !== false) {
        update_option('bivomedia_clear_all_data_pending', 1, false);
    }

    foreach (['folders', 'folder_items', 'media_redirects', 'operations'] as $table) {
        $wpdb->query($wpdb->prepare('DROP TABLE IF EXISTS %i', $wpdb->prefix . 'bivomedia_' . $table));
    }

    foreach (['bivomedia_settings', 'bivomedia_version', 'bivomedia_db_version', 'bivomedia_filesize_index_done', 'bivomedia_filesize_index_cursor', 'bivomedia_install_uuid'] as $option) {
        delete_option($option);
    }

    delete_transient('bivomedia_db_migration_lock');
    delete_transient('bivomedia_alt_text_missing_count');
    delete_transient('bivomedia_operation_log_pruned');
    delete_transient('bivomedia_migration_lock');

    // Per-user staged imports. Under an object cache they expire within the hour.
    $staged_prefix = '_transient_bivomedia_migration_staged_';
    foreach ($wpdb->get_col($wpdb->prepare('SELECT option_name FROM %i WHERE option_name LIKE %s', $wpdb->options, $wpdb->esc_like($staged_prefix) . '%')) as $name) {
        delete_transient(substr($name, strlen('_transient_')));
    }

    foreach ($object_types as $object_type) {
        delete_transient('bivomedia_folder_tree_' . $object_type);
        delete_transient('bivomedia_organized_count_' . $object_type);
    }

    // Folder ids restart with new tables, so stale gallery caches must go.
    wp_cache_delete('last_changed', 'bivomedia_folders');

    delete_post_meta_by_key('_bivomedia_filesize');
    delete_post_meta_by_key('_bivomedia_trashed_membership');
    delete_post_meta_by_key('_bivomedia_new_in_folder');

    bivomedia_uninstall_remove_dir(trailingslashit(wp_get_upload_dir()['basedir']) . 'bivomedia-backups');
}

/**
 * Every object type a tree or count transient may be cached under. Named,
 * not only found by LIKE, since an object cache keeps transients elsewhere.
 *
 * @return string[]
 */
function bivomedia_uninstall_object_types(): array
{
    global $wpdb;

    $types = array_merge(['media', 'post', 'page'], array_values(get_post_types()));

    // A type that had folders but is no longer registered.
    $suppressed = $wpdb->suppress_errors(true);
    $stored     = $wpdb->get_col($wpdb->prepare('SELECT DISTINCT object_type FROM %i', $wpdb->prefix . 'bivomedia_folders'));
    $wpdb->suppress_errors($suppressed);

    // Anything else left in wp_options when no object cache is in use.
    $prefixes = ['_transient_bivomedia_folder_tree_', '_transient_bivomedia_organized_count_'];
    $leftover = [];
    foreach ($prefixes as $prefix) {
        foreach ($wpdb->get_col($wpdb->prepare('SELECT option_name FROM %i WHERE option_name LIKE %s', $wpdb->options, $wpdb->esc_like($prefix) . '%')) as $name) {
            $leftover[] = substr($name, strlen($prefix));
        }
    }

    return array_values(array_unique(array_merge($types, $stored ?: [], $leftover)));
}

/** Remove a plugin directory; refuses anything outside uploads. */
function bivomedia_uninstall_remove_dir(string $dir): void
{
    $uploads = wp_normalize_path(wp_get_upload_dir()['basedir']);
    $dir     = wp_normalize_path($dir);

    if (!is_dir($dir) || strpos($dir, $uploads . '/') !== 0) {
        return;
    }

    foreach (scandir($dir) ?: [] as $entry) {
        if ($entry === '.' || $entry === '..') {
            continue;
        }
        $path = $dir . '/' . $entry;
        if (is_dir($path)) {
            bivomedia_uninstall_remove_dir($path);
        } else {
            wp_delete_file($path);
        }
    }

    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Removing the plugin's own, now empty, backup directory.
    rmdir($dir);
}

/** The cron event goes on every site; the data only where asked. */
function bivomedia_uninstall_current_site(): void
{
    wp_clear_scheduled_hook('bivomedia_index_filesizes');

    if (bivomedia_uninstall_wanted()) {
        bivomedia_uninstall_site();
    }
}

function bivomedia_uninstall_all(): void
{
    if (!is_multisite()) {
        bivomedia_uninstall_current_site();
        return;
    }

    foreach (get_sites(['fields' => 'ids', 'number' => 0]) as $site_id) {
        switch_to_blog($site_id);
        bivomedia_uninstall_current_site();
        restore_current_blog();
    }
}

bivomedia_uninstall_all();
