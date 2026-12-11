<?php

namespace BivoMedia\Classes\Core;

if (!defined('ABSPATH')) exit;

use BivoMedia\Classes\Models\FolderItemModel;
use BivoMedia\Classes\Models\FolderModel;
use BivoMedia\Classes\Services\FolderService;

/**
 * Folder column and filter dropdown on one native list table (media, posts,
 * pages or a CPT); bivomedia.php registers one instance per type.
 *
 * Core picks the column-render hook by is_post_type_hierarchical() but the
 * columns filter by the literal 'page' (1 arg) vs everything else (2 args).
 */
class PostFolderIntegration
{
    /** Folder a new item was started from, held on its auto-draft until the first save. */
    private const PENDING_FOLDER_META = '_bivomedia_new_in_folder';

    private string $postType;
    private string $objectType;

    /** post_id => its folders. See foldersFor(). */
    private array $folderCache = [];

    private bool $bulkWarmed = false;

    public function __construct(string $postType, string $objectType)
    {
        $this->postType   = $postType;
        $this->objectType = $objectType;
    }

    public function register(): void
    {
        if ($this->postType === 'attachment') {
            add_filter('manage_media_columns', [$this, 'addFolderColumnUnscoped']);
            add_action('manage_media_custom_column', [$this, 'renderFolderColumn'], 10, 2);
        } elseif ($this->postType === 'page') {
            add_filter('manage_pages_columns', [$this, 'addFolderColumnUnscoped']);
            add_action('manage_pages_custom_column', [$this, 'renderFolderColumn'], 10, 2);
        } else {
            add_filter('manage_posts_columns', [$this, 'addFolderColumn'], 10, 2);
            $hook = is_post_type_hierarchical($this->postType) ? 'manage_pages_custom_column' : 'manage_posts_custom_column';
            add_action($hook, [$this, 'renderFolderColumn'], 10, 2);
        }

        add_action('restrict_manage_posts', [$this, 'renderFolderFilter'], 10, 2);
        add_action('pre_get_posts', [$this, 'applyFolderFilter']);

        if ($this->postType !== 'attachment') {
            add_action('wp_insert_post', [$this, 'rememberNewItemFolder'], 10, 3);
            add_action('transition_post_status', [$this, 'fileNewItem'], 10, 3);
        }
    }

    /** Enabled in "Use folders with" and usable by the current user. */
    private function isEnabled(): bool
    {
        return PostTypeSupport::isEnabled($this->objectType) && PostTypeSupport::canEdit($this->objectType);
    }

    /** Media uses the bare name, other types a suffix. App.vue builds the same names. */
    private function filterParam(): string
    {
        return $this->objectType === FolderItemModel::TYPE_MEDIA
            ? 'bivomedia_folder'
            : 'bivomedia_folder_' . $this->objectType;
    }

    /**
     * The URL's folder, or the type's default folder (where the sidebar opens)
     * when the URL has none. An empty value is "All Folders".
     *
     * @return int|null Null for no folder filter, -1 for Uncategorized, else a folder id (0 is All).
     */
    private function requestedFolder(): ?int
    {
        // Read-only list filter; see the note in renderFolderFilter().
        // phpcs:disable WordPress.Security.NonceVerification.Recommended
        $param = $this->filterParam();

        if (isset($_GET[$param])) {
            $value = sanitize_text_field(wp_unslash($_GET[$param]));
            return $value === '' ? null : intval($value);
        }

        // A tag filter replaces the folder one, as in the sidebar.
        $tag_param = str_replace('bivomedia_folder', 'bivomedia_tag', $param);
        if (isset($_GET[$tag_param])) {
            return null;
        }
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        $default = PostTypeSupport::defaultFolderFor($this->objectType);
        if ($default <= 0) {
            return null;
        }

        $folder = (new FolderModel())->getFolder($default);

        return $folder && $folder->object_type === $this->objectType ? $default : null;
    }

    // ── List View: Folder Column ──────────────────────────────

    public function addFolderColumn(array $columns, string $post_type): array
    {
        if ($post_type !== $this->postType || !$this->isEnabled()) {
            return $columns;
        }

        return $this->insertFolderColumn($columns);
    }

    /** For columns filters whose hook name already scopes them to this type. */
    public function addFolderColumnUnscoped(array $columns): array
    {
        if (!$this->isEnabled()) {
            return $columns;
        }

        return $this->insertFolderColumn($columns);
    }

    private function insertFolderColumn(array $columns): array
    {
        $new = [];
        foreach ($columns as $key => $label) {
            $new[$key] = $label;
            if ($key === 'title') {
                $new['bivomedia_folder'] = __('Folder', 'bivomedia');
            }
        }
        return $new;
    }

    public function renderFolderColumn(string $column_name, int $post_id): void
    {
        if ($column_name !== 'bivomedia_folder') {
            return;
        }

        if (get_post_type($post_id) !== $this->postType || !$this->isEnabled()) {
            return;
        }

        $folders = $this->foldersFor($post_id);

        if (empty($folders)) {
            echo '<span style="color:#a7aaad;">&mdash;</span>';
            return;
        }

        foreach ($folders as $f) {
            printf(
                '<span style="display:inline-flex;align-items:center;gap:4px;margin-inline-end:6px;">'
                    . '<span style="width:10px;height:10px;border-radius:50%%;background:%1$s;display:inline-block;flex-shrink:0;"></span>'
                    . '%2$s'
                    . '</span>',
                esc_attr($f->folder_color ?: FolderModel::DEFAULT_COLOR),
                esc_html($f->folder_name)
            );
        }
    }

    /**
     * Hierarchical lists load every post of the type (posts_per_page = -1)
     * and page in PHP, so a bulk warm would fetch the whole type. Those are
     * fetched one id at a time instead.
     */
    private function foldersFor(int $post_id): array
    {
        if (is_post_type_hierarchical($this->postType)) {
            if (!array_key_exists($post_id, $this->folderCache)) {
                $rows = (new FolderItemModel())->getObjectFoldersBulk([$post_id], $this->objectType);
                $this->folderCache[$post_id] = $rows[$post_id] ?? [];
            }

            return $this->folderCache[$post_id];
        }

        if (!$this->bulkWarmed) {
            $this->warmFolderCache();
            $this->bulkWarmed = true;
        }

        // E.g. Quick Edit's admin-ajax row, outside the list query.
        if (!array_key_exists($post_id, $this->folderCache)) {
            $rows = (new FolderItemModel())->getObjectFoldersBulk([$post_id], $this->objectType);
            $this->folderCache[$post_id] = $rows[$post_id] ?? [];
        }

        return $this->folderCache[$post_id];
    }

    private function warmFolderCache(): void
    {
        global $wp_query;

        $post_ids = [];
        if ($wp_query && !empty($wp_query->posts)) {
            foreach ($wp_query->posts as $post) {
                $post_ids[] = (int) (is_object($post) ? $post->ID : $post);
            }
        }

        // Unfiled rows get an entry too, so they aren't looked up again.
        $this->folderCache = $post_ids
            ? (new FolderItemModel())->getObjectFoldersBulk($post_ids, $this->objectType) + array_fill_keys($post_ids, [])
            : [];
    }

    // ── List View: Folder Filter Dropdown ─────────────────────

    public function renderFolderFilter(string $post_type, string $which = ''): void
    {
        if ($post_type !== $this->postType || !$this->isEnabled()) {
            return;
        }

        $param = $this->filterParam();
        $flat  = FolderModel::flattenTree((new FolderService())->getFolderTree($this->objectType));

        // No nonce, like core's own list filters: it only narrows a read-only
        // listing, and a nonce would break bookmarking.
        $requested = $this->requestedFolder();
        $selected  = $requested ? (string) $requested : '';

        echo '<select name="' . esc_attr($param) . '" id="bivomedia-folder-filter-' . esc_attr($this->objectType) . '">';
        echo '<option value="">' . esc_html__('All Folders', 'bivomedia') . '</option>';
        echo '<option value="-1"' . selected($selected, '-1', false) . '>' . esc_html__('Uncategorized', 'bivomedia') . '</option>';

        foreach ($flat as $item) {
            // A literal dash, since esc_html() would double-encode an entity.
            $label = str_repeat("\u{2014} ", $item['depth']) . $item['name'];
            echo '<option value="' . esc_attr($item['id']) . '"' . selected($selected, (string) $item['id'], false) . '>'
                . esc_html($label)
                . '</option>';
        }

        echo '</select>';
    }

    public function applyFolderFilter(\WP_Query $query): void
    {
        if (!is_admin() || !$query->is_main_query()) {
            return;
        }

        if ($query->get('post_type') !== $this->postType || !$this->isEnabled()) {
            return;
        }

        $folder_id = $this->requestedFolder();
        if ($folder_id === null) {
            return;
        }

        $itemModel = new FolderItemModel();

        if ($this->objectType === FolderItemModel::TYPE_MEDIA) {
            $this->applyMediaQueryFilter($query, $folder_id);
        }

        // Subqueries, applied by AttachmentQueryFilters::applyIdScopes().
        if ($folder_id === -1) {
            $query->set(AttachmentQueryFilters::NOT_IN_SQL_VAR, AttachmentQueryFilters::trust($itemModel->organizedSql($this->objectType)));
        } elseif ($folder_id > 0) {
            if (!FolderService::canViewFolder($folder_id)) {
                $query->set('post__in', [0]);
                return;
            }
            $query->set(AttachmentQueryFilters::IN_SQL_VAR, AttachmentQueryFilters::trust($itemModel->inFoldersSql([$folder_id], $this->objectType)));
        }
    }

    /** So virtual folders such as Pro's Views (ids <= -1000) work in list mode too. */
    private function applyMediaQueryFilter(\WP_Query $query, int $folder_id): void
    {
        $before = $query->query_vars;

        /** @filter bivomedia/media_library_query Filters the attachment query args in the Media Library. */
        $after = apply_filters('bivomedia/media_library_query', $before, $folder_id);

        if (!is_array($after)) {
            return;
        }

        foreach ($after as $key => $value) {
            if (!array_key_exists($key, $before) || $before[$key] !== $value) {
                $query->set($key, $value);
            }
        }
    }

    // ── New items: "Add New" from inside a folder ─────────────

    /**
     * Only remembered on the auto-draft; filed on first save, so an abandoned
     * draft never counts in the folder.
     */
    public function rememberNewItemFolder(int $post_id, \WP_Post $post, bool $update): void
    {
        global $pagenow;

        if ($update || $pagenow !== 'post-new.php' || $post->post_type !== $this->postType || $post->post_status !== 'auto-draft') {
            return;
        }

        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Verified just below.
        $param = $this->filterParam();
        if (!isset($_GET[$param], $_GET['bivomedia_nonce'])) {
            return;
        }

        $folder_id = absint($_GET[$param]);
        $nonce     = sanitize_text_field(wp_unslash($_GET['bivomedia_nonce']));
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        if ($folder_id <= 0 || !wp_verify_nonce($nonce, 'bivomedia_new_in_folder') || !$this->mayFileInto($folder_id)) {
            return;
        }

        update_post_meta($post_id, self::PENDING_FOLDER_META, $folder_id);
    }

    public function fileNewItem(string $new_status, string $old_status, \WP_Post $post): void
    {
        if ($old_status !== 'auto-draft' || $new_status === 'auto-draft' || $post->post_type !== $this->postType) {
            return;
        }

        $folder_id = (int) get_post_meta($post->ID, self::PENDING_FOLDER_META, true);
        if ($folder_id <= 0) {
            return;
        }

        delete_post_meta($post->ID, self::PENDING_FOLDER_META);

        if ($new_status === 'trash' || !PostTypeSupport::canUseFolders($this->objectType)) {
            return;
        }

        (new FolderService())->fileNewItem($post->ID, $folder_id, $this->objectType);
    }

    private function mayFileInto(int $folder_id): bool
    {
        return PostTypeSupport::canUseFolders($this->objectType) && FolderService::canFileInto($folder_id, $this->objectType);
    }
}
