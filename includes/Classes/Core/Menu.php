<?php

namespace BivoMedia\Classes\Core;

if (!defined('ABSPATH')) exit;

use BivoMedia\Classes\Helpers\Helper;
use BivoMedia\Classes\Models\SettingsModel;
use BivoMedia\Classes\Services\Migration\MigrationService;

class Menu
{
    /**
     * The BivoMedia mark (same path as ModernIcon's `brand`). One filled path
     * in base64, because WP's svg-painter only recolours fills in data URIs.
     *
     * <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20">
     *   <path fill="black" fill-rule="evenodd" d="M4.5 1.5A1.5 1.5 0 0 1 6 3v4h7.5A3.5 3.5 0 0 1 17 10.5v4a3.5 3.5 0 0 1-3.5 3.5h-9A1.5 1.5 0 0 1 3 16.5V3a1.5 1.5 0 0 1 1.5-1.5ZM6 15.6h8.6l-2.7-3.5-1.6 1.9-1.9-2.6ZM12.3 10.2a1.15 1.15 0 1 0 2.3 0a1.15 1.15 0 1 0-2.3 0Z"/>
     * </svg>
     */
    private const MENU_ICON = 'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9IjAgMCAyMCAyMCI+PHBhdGggZmlsbD0iYmxhY2siIGZpbGwtcnVsZT0iZXZlbm9kZCIgZD0iTTQuNSAxLjVBMS41IDEuNSAwIDAgMSA2IDN2NGg3LjVBMy41IDMuNSAwIDAgMSAxNyAxMC41djRhMy41IDMuNSAwIDAgMS0zLjUgMy41aC05QTEuNSAxLjUgMCAwIDEgMyAxNi41VjNhMS41IDEuNSAwIDAgMSAxLjUtMS41Wk02IDE1LjZoOC42bC0yLjctMy41LTEuNiAxLjktMS45LTIuNlpNMTIuMyAxMC4yYTEuMTUgMS4xNSAwIDEgMCAyLjMgMGExLjE1IDEuMTUgMCAxIDAtMi4zIDBaIi8+PC9zdmc+';

    public function register(): void
    {
        add_action('admin_menu', [$this, 'addMenuPages']);
        add_action('admin_enqueue_scripts', [$this, 'enqueueAssets']);
    }

    public function addMenuPages(): void
    {
        // No submenus: the app's own sidebar handles navigation. Users with no
        // folder access anywhere get no menu; administrators always do.
        if (!current_user_can('manage_options') && !PostTypeSupport::canUseAnyFolders()) {
            return;
        }

        $hook = add_menu_page(
            __('BivoMedia', 'bivomedia'),
            __('BivoMedia', 'bivomedia'),
            'upload_files',
            'bivomedia',
            [$this, 'renderApp'],
            self::MENU_ICON
        );

        if ($hook) {
            add_action('load-' . $hook, function () {
                add_action('in_admin_header', [$this, 'removeAdminNotices'], 1000);
            });
        }
    }

    /** Other plugins' notices break the app's full-width layout. */
    public function removeAdminNotices(): void
    {
        remove_all_actions('admin_notices');
        remove_all_actions('all_admin_notices');
        remove_all_actions('network_admin_notices');
        remove_all_actions('user_admin_notices');
    }

    public function renderApp(): void
    {
        include BIVOMEDIA_PLUGIN_DIR . 'includes/views/admin/app.php';
    }

    public function enqueueAssets(string $hook): void
    {
        if (strpos($hook, 'bivomedia') === false) {
            return;
        }

        if (!Assets::enqueueEntry('bivomedia-admin', 'src/admin/main.js')) {
            return;
        }

        // A list, not a map, so the select keeps this order.
        $folder_types = [];
        foreach (PostTypeSupport::getSelectableObjectTypes() as $key => $label) {
            $folder_types[] = ['key' => $key, 'label' => $label, 'allLabel' => PostTypeSupport::allItemsLabelFor($key)];
        }

        $config = [
            'ajaxUrl'  => admin_url('admin-ajax.php'),
            'nonce'    => wp_create_nonce('bivomedia_nonce'),
            'adminUrl' => admin_url(),
            // Server dates are site-local, so "x ago" needs the site's offset.
            'utcOffset' => (int) wp_timezone()->getOffset(new \DateTime('now')),
            'isPro'    => Helper::isPro(),
            // Gates History, which spans every user's operations.
            'canManageOptions' => current_user_can('manage_options'),
            /** @filter bivomedia/upgrade_url URL used by inactive Pro feature screens. */
            'upgradeUrl' => apply_filters('bivomedia/upgrade_url', 'https://bivomedia.com/pricing/'),
            /** @filter bivomedia/review_url Where the Dashboard's "Leave a review" link points. */
            'reviewUrl' => apply_filters('bivomedia/review_url', 'https://wordpress.org/support/plugin/bivomedia/reviews/#new-post'),
            /** @filter bivomedia/support_url Where the Dashboard's "Get support" link points. */
            'supportUrl' => apply_filters('bivomedia/support_url', 'https://wordpress.org/support/plugin/bivomedia/'),
            'folderTypes' => $folder_types,
            'settingsDefaults' => SettingsModel::getDefaults(),
            'sortOptions'      => SettingsModel::sortOptions(),
            'treeViews'        => SettingsModel::treeViews(),
            'jsonImportMaxBytes' => min(MigrationService::importMaxBytes(), (int) wp_max_upload_size()),
        ];

        /** @filter bivomedia/js_config Filters the JS config object passed to the Vue frontend. Providers can add custom keys. */
        $config = apply_filters('bivomedia/js_config', $config);

        wp_localize_script('bivomedia-admin', 'BivoMediaConfig', $config);
    }
}
