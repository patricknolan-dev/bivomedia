<?php

namespace BivoMedia\Classes\Core;

if (!defined('ABSPATH')) exit;

use BivoMedia\Classes\Models\FolderModel;
use BivoMedia\Classes\Models\FolderItemModel;
use BivoMedia\Classes\Models\SettingsModel;
use BivoMedia\Classes\Services\AltTextService;
use BivoMedia\Classes\Services\FolderService;
use BivoMedia\Classes\Services\MediaCounts;
use BivoMedia\Classes\Helpers\Helper;

/**
 * The folder sidebar's bundle and JS config on upload.php and the post-type
 * list screens, and the media modal's sidebar on the post editors.
 */
class SidebarAssets
{
    /** Keep in sync with SIDEBAR in src/media-library/constants.js. */
    private const SIDEBAR_DEFAULT_WIDTH = 300;
    private const SIDEBAR_MAX_WIDTH = 560;

    private MediaCounts $counts;

    public function __construct(MediaCounts $counts)
    {
        $this->counts = $counts;
    }

    public function enqueueAssets(string $hook): void
    {
        if ($hook !== 'upload.php') {
            return;
        }

        // The REST routes would 403 every call anyway.
        if (!PostTypeSupport::isEnabled(FolderItemModel::TYPE_MEDIA) || !PostTypeSupport::canEdit(FolderItemModel::TYPE_MEDIA)) {
            return;
        }

        if (!$this->loadMediaLibraryBundle()) {
            return;
        }

        $altTextViewEnabled = (bool) SettingsModel::get('enable_alt_text_view');

        $config = $this->sidebarConfig(FolderItemModel::TYPE_MEDIA) + [
            'altTextViewEnabled'  => $altTextViewEnabled,
            'uploadFolderEnabled' => (bool) SettingsModel::get('enable_upload_folder'),
            // The count is a meta_query, so skip it when the view is off.
            'missingAltTextCount' => $altTextViewEnabled ? (new AltTextService())->missingCount() : 0,
            // Pro switches this on through bivomedia/media_library_config.
            'smartFoldersEnabled' => false,
            // Hides the Pro prompt when the admin switched the feature off.
            'smartFoldersSettingEnabled' => (bool) SettingsModel::get('enable_smart_folders'),
            /** @filter bivomedia/upgrade_url URL for the Pro upgrade page. */
            'upgradeUrl'          => apply_filters('bivomedia/upgrade_url', 'https://bivomedia.com/pricing/'),
        ];

        $this->localizeSidebar($config, FolderItemModel::TYPE_MEDIA);
    }

    /**
     * The same bundle on edit.php for posts, pages and enabled CPTs.
     *
     * @param string $hook Current admin page hook.
     */
    public function enqueuePostTypeSidebarAssets(string $hook): void
    {
        if ($hook !== 'edit.php') {
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Screen routing parameter on an admin page load; no state is changed.
        $post_type = isset($_GET['post_type']) ? sanitize_key($_GET['post_type']) : 'post';

        $object_type = PostTypeSupport::objectTypeFor($post_type);

        if (!post_type_exists($post_type) || $object_type === FolderItemModel::TYPE_MEDIA) {
            return;
        }

        // A CPT's slug can linger in the setting after its plugin is gone.
        $is_core_type = in_array($object_type, FolderItemModel::CORE_TYPES, true);
        if (!$is_core_type && !isset(PostTypeSupport::getEligibleCustomPostTypes()[$post_type])) {
            return;
        }

        if (!PostTypeSupport::isEnabled($object_type) || !PostTypeSupport::canEdit($object_type)) {
            return;
        }

        if (!$this->loadMediaLibraryBundle()) {
            return;
        }

        $this->localizeSidebar($this->sidebarConfig($object_type), $object_type);
    }

    /**
     * Config both sidebar screens share; media adds its own keys.
     *
     * @param string $object_type Object type slug.
     * @return array
     */
    private function sidebarConfig(string $object_type): array
    {
        $counts = $this->counts->countsFor($object_type);

        return [
            'ajaxUrl'            => admin_url('admin-ajax.php'),
            'nonce'              => wp_create_nonce('bivomedia_nonce'),
            'restUrl'            => rest_url(Helper::REST_NAMESPACE . '/'),
            'restNonce'          => wp_create_nonce('wp_rest'),
            'folders'            => (new FolderService())->getFolderTree($object_type),
            'objectType'         => $object_type,
            'objectTypeLabel'    => PostTypeSupport::labelFor($object_type),
            'allItemsLabel'      => PostTypeSupport::allItemsLabelFor($object_type),
            'totalMedia'         => $counts['total'],
            'uncategorizedCount' => $counts['uncategorized'],
            // Pro fills these in through bivomedia/media_library_config.
            'tagsEnabled'        => false,
            'tagsSettingEnabled' => (bool) SettingsModel::get('enable_tags'),
            'tags'               => [],
            'canDeleteTags'      => false,
            'colorsEnabled'      => (bool) SettingsModel::get('enable_colors'),
            // The grid pages by this in the browser (main.js).
            'itemsPerPage'       => (int) SettingsModel::get('items_per_page'),
            'defaultTreeView'    => SettingsModel::get('default_tree_view'),
            'treeViews'          => SettingsModel::treeViews(),
            'defaultOrderby'     => SettingsModel::get('default_sort'),
            'sortOptions'        => SettingsModel::sortOptions(),
            'defaultOrder'       => strtoupper(SettingsModel::get('default_sort_order')),
            'defaultFolderId'    => PostTypeSupport::defaultFolderFor($object_type),
            // "Add New" carries the open folder (PostFolderIntegration).
            'newInFolderNonce'   => $object_type === FolderItemModel::TYPE_MEDIA ? '' : wp_create_nonce('bivomedia_new_in_folder'),
            'isPro'              => Helper::isPro(),
            'canManageOptions'   => current_user_can('manage_options'),
            // Open by default; Pro's access rules replace it.
            'access'             => [
                'canManage'     => true,
                'canDelete'     => true,
                'canCreateRoot' => true,
                'scoped'        => false,
            ],
            // Folder structure only; filing is access.canManage. Kept outside
            // `access` because Pro replaces that.
            'canEditFolders'     => FolderService::canManageStructure($object_type),
        ];
    }

    private function localizeSidebar(array $config, string $object_type): void
    {
        /** @filter bivomedia/media_library_config Filters the Media Library app's JS config. Params: (array $config, string $object_type). */
        $config = apply_filters('bivomedia/media_library_config', $config, $object_type);

        wp_localize_script('bivomedia-media-library', 'BivoMediaML', $config);
    }

    /**
     * @return bool False with a stale manifest.
     */
    private function loadMediaLibraryBundle(): bool
    {
        // The app uses jQuery and, on upload.php, wp.media.
        $deps = ['jquery'];
        if (wp_script_is('media-views', 'enqueued') || wp_script_is('media-views', 'done')) {
            $deps[] = 'media-views';
        }

        if (!Assets::enqueueEntry('bivomedia-media-library', 'src/media-library/main.js', $deps)) {
            return false;
        }

        $this->reserveSidebarSpaceEarly();

        return true;
    }

    /**
     * Reserve the sidebar's space before first paint; the app mounts on
     * DOMContentLoaded, so the page would otherwise jump.
     */
    private function reserveSidebarSpaceEarly(): void
    {
        add_filter('admin_body_class', static function ($classes) {
            return trim($classes . ' bivomedia-ml-active bivomedia-ml-booting');
        });

        add_action('admin_head', static function (): void {
            // Mirrors getInitialSidebarWidth() in main.js; the two must agree.
            $js = sprintf(
                '(function(){try{var w=%1$d;'
                . 'if(window.matchMedia("(max-width: 960px)").matches){w=0;}'
                . 'else{var s=localStorage.getItem("bivomedia_sidebar_width");'
                . 'if(s!==null){var n=parseInt(s,10);if(!isNaN(n)){w=Math.max(0,Math.min(%2$d,n));}}}'
                . 'document.documentElement.style.setProperty("--bivomedia-ml-sidebar-width",w+"px");'
                // If the bundle never mounted, give the width back.
                . 'window.addEventListener("load",function(){if(!document.getElementById("bivomedia-ml-sidebar")){'
                . 'document.body.classList.remove("bivomedia-ml-active","bivomedia-ml-booting");}});'
                . '}catch(e){}})();',
                self::SIDEBAR_DEFAULT_WIDTH,
                self::SIDEBAR_MAX_WIDTH
            );

            wp_print_inline_script_tag($js);
        });

        // Inline with literal colours: the bundle's CSS isn't loaded yet.
        // ::before fills the strip until the app drops .bivomedia-ml-booting.
        $css = sprintf(
            '@media (min-width: 961px){'
            . '.bivomedia-ml-active #wpcontent,.bivomedia-ml-active #wpfooter'
            . '{padding-inline-start:calc(var(--bivomedia-ml-sidebar-width, %1$dpx) + 20px);}'
            . '.bivomedia-ml-active.bivomedia-ml-booting::before{'
            . 'content:"";position:fixed;top:32px;inset-inline-start:160px;bottom:0;'
            . 'width:var(--bivomedia-ml-sidebar-width, %1$dpx);'
            . 'background:#ffffff;border-inline-end:1px solid #d9e0e7;'
            . 'z-index:98;pointer-events:none;}'
            . '.bivomedia-ml-active.bivomedia-ml-booting.folded::before{inset-inline-start:36px;}'
            // Elementor's CPT screens add a nav panel and top bar; the
            // folders sit after the panel.
            . '.bivomedia-ml-active.e-has-sidebar-navigation #wpcontent'
            . '{padding-inline-start:calc(var(--editor-one-sidebar-navigation-width, 240px) + var(--bivomedia-ml-sidebar-width, %1$dpx) + 20px);}'
            . 'body.bivomedia-ml-active:has(#editor-one-top-bar > *) #wpbody{'
            . 'inset-inline-start:calc(var(--editor-one-sidebar-left-offset, 160px) + var(--editor-one-sidebar-navigation-width, 240px) + var(--bivomedia-ml-sidebar-width, %1$dpx));'
            . 'width:calc(100vw - var(--editor-one-sidebar-left-offset, 160px) - var(--editor-one-sidebar-navigation-width, 240px) - var(--bivomedia-ml-sidebar-width, %1$dpx));}'
            . '.bivomedia-ml-active.bivomedia-ml-booting.e-has-sidebar-navigation::before{'
            . 'top:calc(var(--editor-one-wordpress-admin-bar-height, 32px) + var(--editor-one-sidebar-admin-top-bar-height, 50px));'
            . 'inset-inline-start:calc(var(--editor-one-sidebar-left-offset, 160px) + var(--editor-one-sidebar-navigation-width, 240px));}'
            . '}',
            self::SIDEBAR_DEFAULT_WIDTH
        );

        // Source-less handle, so WP prints the inline CSS in the head.
        wp_register_style('bivomedia-ml-reserve', false, [], BIVOMEDIA_VERSION);
        wp_enqueue_style('bivomedia-ml-reserve');
        wp_add_inline_style('bivomedia-ml-reserve', $css);
    }

    public function enqueueModalAssets(string $hook): void
    {
        if (!in_array($hook, ['post.php', 'post-new.php'], true)) {
            return;
        }

        // Its own setting, so it can be off while upload.php keeps folders.
        if (!SettingsModel::get('enable_modal_sidebar')) {
            return;
        }

        if (!PostTypeSupport::isEnabled(FolderItemModel::TYPE_MEDIA) || !PostTypeSupport::canEdit(FolderItemModel::TYPE_MEDIA)) {
            return;
        }

        if (!Assets::enqueueEntry('bivomedia-media-modal', 'src/media-library/media-modal.js', ['media-views'])) {
            return;
        }

        // The modal has no password prompt, so it refuses folders still
        // locked for this user instead of showing them empty.
        $tree   = (new FolderService())->getFolderTree(FolderItemModel::TYPE_MEDIA);
        $locked = self::lockedFolderIds($tree);
        $flat   = array_map(
            static fn(array $row) => ['id' => $row['id'], 'name' => $row['name'], 'depth' => $row['depth'], 'color' => $row['color'], 'count' => $row['item_count'], 'locked' => isset($locked[$row['id']])],
            FolderModel::flattenTree($tree)
        );

        $counts = $this->counts->countsFor(FolderItemModel::TYPE_MEDIA);

        $config = [
            'folders'            => $flat,
            'totalMedia'         => $counts['total'],
            'uncategorizedCount' => $counts['uncategorized'],
            'restUrl'            => rest_url(Helper::REST_NAMESPACE . '/'),
            'restNonce'          => wp_create_nonce('wp_rest'),
            // Drag-and-drop filing; Pro turns it off for browse-only users.
            'canManage'          => true,
        ];

        /** @filter bivomedia/media_modal_config Filters the media modal sidebar's JS config. Params: (array $config). */
        wp_localize_script('bivomedia-media-modal', 'BivoMediaModal', apply_filters('bivomedia/media_modal_config', $config));
    }

    /**
     * Folders locked and not yet unlocked (Pro).
     *
     * @return array<int, true>
     */
    private static function lockedFolderIds(array $tree): array
    {
        $ids = [];

        foreach ($tree as $node) {
            if (!empty($node['is_locked']) && empty($node['is_unlocked'])) {
                $ids[(int) $node['id']] = true;
            }

            if (!empty($node['children'])) {
                $ids += self::lockedFolderIds($node['children']);
            }
        }

        return $ids;
    }
}
