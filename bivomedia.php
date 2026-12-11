<?php
/**
 * Plugin Name: BivoMedia
 * Plugin URI:  https://github.com/patricknolan-dev/bivomedia
 * Description: Organize your media library, posts and pages into folders, fix missing alt text, and show any folder as a gallery.
 * Version:     1.0.0
 * Author:      patricknolan1
 * Author URI:  https://github.com/patricknolan-dev
 * License:     GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: bivomedia
 * Domain Path: /languages
 * Requires at least: 6.3
 * Requires PHP: 8.0
 */

if (!defined('ABSPATH')) exit;

define('BIVOMEDIA_VERSION', '1.0.0');
// Oldest Pro this works with; raise it when a change here breaks an older Pro.
define('BIVOMEDIA_MIN_PRO_VERSION', '1.0.0');
// Contract for Pro's admin bundle: window.BivoMediaApp (src/admin/main.js) and
// the app-wide $t, $_n, $message and $config. Bump only on a breaking change.
// 1: the surface as of 1.0.0.
define('BIVOMEDIA_MODULE_API', 1);
// Bump when a table changes; Database/DBMigrator then updates existing sites.
define('BIVOMEDIA_DB_VERSION', '1.0.0');
define('BIVOMEDIA_PLUGIN_FILE', __FILE__);
define('BIVOMEDIA_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('BIVOMEDIA_PLUGIN_URL', plugin_dir_url(__FILE__));
define('BIVOMEDIA_PLUGIN_BASENAME', plugin_basename(__FILE__));

require_once BIVOMEDIA_PLUGIN_DIR . 'includes/autoload.php';

register_activation_hook(__FILE__, function () {
    (new \BivoMedia\Classes\Core\Activator())->run();
});

register_deactivation_hook(__FILE__, function ($network_wide = false) {
    (new \BivoMedia\Classes\Core\Deactivator())->run((bool) $network_wide);
});

// No load_plugin_textdomain(): WordPress.org translations load automatically
// since WP 4.6.
add_action('plugins_loaded', function () {
    \BivoMedia\Classes\Core\Activator::maybeInstall();
    add_action('admin_init', [\BivoMedia\Classes\Database\DBMigrator::class, 'maybeMigrate']);

    /** @filter bivomedia/providers Filters the list of service providers. Use to register Pro or third-party extensions. */
    $providers = apply_filters('bivomedia/providers', []);

    foreach ($providers as $provider) {
        if ($provider instanceof \BivoMedia\Classes\Providers\BaseProvider) {
            $provider->boot();
        }
    }

    (new \BivoMedia\Classes\Core\Assets())->register();
    (new \BivoMedia\Classes\Core\Menu())->register();
    (new \BivoMedia\Classes\Core\Shortcode())->register();
    (new \BivoMedia\Classes\Controllers\AdminAjaxHandler())->register();
    (new \BivoMedia\Classes\Core\NonceRefresh())->register();
    (new \BivoMedia\Classes\Core\MediaLibraryIntegration())->register();
    (new \BivoMedia\Classes\Services\FileSizeIndexService())->register();
    (new \BivoMedia\Classes\Core\MediaRedirects())->register();
    (new \BivoMedia\Classes\Core\MigrationExportHandler())->register();
    (new \BivoMedia\Classes\Services\AltTextService())->register();
    \BivoMedia\Classes\Models\SettingsModel::register();
    // Folder column and filter on each native list table.
    (new \BivoMedia\Classes\Core\PostFolderIntegration('attachment', \BivoMedia\Classes\Models\FolderItemModel::TYPE_MEDIA))->register();
    (new \BivoMedia\Classes\Core\PostFolderIntegration('post', \BivoMedia\Classes\Models\FolderItemModel::TYPE_POST))->register();
    (new \BivoMedia\Classes\Core\PostFolderIntegration('page', \BivoMedia\Classes\Models\FolderItemModel::TYPE_PAGE))->register();

    // CPTs exist only from `init`. Their object type is their slug.
    add_action('init', function () {
        foreach (array_keys(\BivoMedia\Classes\Core\PostTypeSupport::getEnabledCustomPostTypes()) as $post_type) {
            (new \BivoMedia\Classes\Core\PostFolderIntegration($post_type, $post_type))->register();
        }
    }, 99);

    /** @action bivomedia/loaded Fires after all BivoMedia core and providers are fully initialized. */
    do_action('bivomedia/loaded');
});
