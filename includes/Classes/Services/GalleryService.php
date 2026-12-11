<?php

namespace BivoMedia\Classes\Services;

if (!defined('ABSPATH')) exit;

use BivoMedia\Classes\Core\Assets;
use BivoMedia\Classes\Core\AttachmentQueryFilters;
use BivoMedia\Classes\Core\DevServer;
use BivoMedia\Classes\Models\FolderItemModel;
use BivoMedia\Classes\Models\SettingsModel;

class GalleryService
{
    /** Most images one gallery renders, whatever the shortcode asks for. */
    public const MAX_ITEMS = 200;

    private FolderItemModel $itemModel;

    /** Galleries rendered so far in this request, for unique DOM ids. */
    private static int $rendered = 0;

    public const STYLE_HANDLE    = 'bivomedia-gallery';
    public const LIGHTBOX_HANDLE = 'bivomedia-lightbox';
    public const FILTERS_HANDLE  = 'bivomedia-gallery-filters';

    private static bool $registered = false;

    public function __construct()
    {
        $this->itemModel = new FolderItemModel();
    }

    /** Tagging is Pro's; without it galleries show no tag tabs. */
    public function tagsEnabled(): bool
    {
        /** @filter bivomedia/gallery_tags_enabled Whether galleries offer tag filter tabs. Pro answers true while tagging is on. Params: (bool $enabled). */
        return (bool) apply_filters('bivomedia/gallery_tags_enabled', false);
    }

    /** Filter tabs from the rendered items' tags, so counts match what is shown. */
    public function buildFilters(array $items): array
    {
        $filters = [];

        foreach ($items as $item) {
            foreach ($item['tags'] ?? [] as $tag) {
                $id = (int) $tag['id'];

                if (!isset($filters[$id])) {
                    $filters[$id] = ['id' => $id, 'name' => $tag['name'], 'slug' => $tag['slug'], 'count' => 0];
                }

                $filters[$id]['count']++;
            }
        }

        usort($filters, fn ($a, $b) => strcasecmp($a['name'], $b['name']));

        return $filters;
    }

    /**
     * Attachments of private posts, which a gallery leaves out so visitors
     * can't read their titles and captions. The gallery's own page is exempt.
     * Drafts are kept: images are often filed before the draft is published.
     */
    private static function attachedToPrivateSql(): string
    {
        global $wpdb;

        return $wpdb->prepare(
            "SELECT a.ID FROM %i a INNER JOIN %i p ON p.ID = a.post_parent
             WHERE a.post_type = 'attachment' AND p.post_status = 'private' AND p.ID != %d",
            $wpdb->posts,
            $wpdb->posts,
            (int) get_the_ID()
        );
    }

    public function getGalleryItems(int $folder_id, array $atts = []): array
    {
        /** @filter bivomedia/gallery_max_items Most images one gallery renders; the shortcode's limit is clamped to it. Default 200. */
        $max   = max(1, (int) apply_filters('bivomedia/gallery_max_items', self::MAX_ITEMS));
        $limit = intval($atts['limit'] ?? -1);
        $limit = $limit > 0 ? min($limit, $max) : $max;

        // Flushed before the query below reads last_changed for its cache key.
        FolderService::flushPendingClears();

        // The subqueries are applied on posts_where, which needs filters on.
        $args = [
            'post_type'        => 'attachment',
            'post_status'      => 'inherit',
            'post_mime_type'   => 'image',
            'posts_per_page'   => $limit,
            'orderby'          => sanitize_text_field($atts['orderby'] ?? 'date'),
            'order'            => $this->sanitizeOrder($atts['order'] ?? 'DESC'),
            'suppress_filters' => false,
            AttachmentQueryFilters::IN_SQL_VAR => AttachmentQueryFilters::trust($this->itemModel->inFoldersSql([$folder_id], FolderItemModel::TYPE_MEDIA)),
            AttachmentQueryFilters::NOT_IN_SQL_VAR => AttachmentQueryFilters::trust(self::attachedToPrivateSql()),
            // WP_Query's cache keys on the SQL, which doesn't change with the
            // folder's contents; this does.
            'bivomedia_items_changed' => wp_cache_get_last_changed(FolderService::LAST_CHANGED_GROUP),
        ];

        /** @filter bivomedia/gallery_query Filters WP_Query args for gallery images. Params: (array $args, int $folder_id, array $atts). */
        $args = apply_filters('bivomedia/gallery_query', $args, $folder_id, $atts);

        $posts = get_posts($args);

        if (!$posts) {
            return [];
        }

        // Only the images being rendered, not the whole folder.
        /** @filter bivomedia/gallery_item_tags Tags per attachment for a gallery's filter tabs, as attachment id => list of [id, name, slug]. Pro supplies them. Params: (array $map, int[] $object_ids). */
        $tag_map = !empty($atts['with_tags']) && $this->tagsEnabled()
            ? (array) apply_filters('bivomedia/gallery_item_tags', [], wp_list_pluck($posts, 'ID'))
            : [];

        $items = [];
        $size = sanitize_text_field($atts['size'] ?? 'medium');

        foreach ($posts as $post) {
            $full_url  = wp_get_attachment_url($post->ID);
            $image_src = wp_get_attachment_image_src($post->ID, $size);

            $items[] = [
                'id'        => $post->ID,
                'title'     => $post->post_title,
                'caption'   => $post->post_excerpt,
                'alt'       => get_post_meta($post->ID, '_wp_attachment_image_alt', true),
                'url'       => $full_url,
                'src'       => $image_src ? $image_src[0] : $full_url,
                'width'     => $image_src ? $image_src[1] : 0,
                'height'    => $image_src ? $image_src[2] : 0,
                'srcset'    => wp_get_attachment_image_srcset($post->ID, $size) ?: '',
                'sizes'     => wp_get_attachment_image_sizes($post->ID, $size) ?: '',
                'tags'      => $tag_map[$post->ID] ?? [],
            ];
        }

        return $items;
    }

    /**
     * Every gallery attribute with its default; the shortcode merges over these.
     *
     * @return array<string, mixed>
     */
    public static function defaults(): array
    {
        return [
            'folder'  => 0,
            'layout'  => SettingsModel::get('gallery_layout'), // grid | masonry
            'columns' => 3,
            'gap'     => 10,
            'size'    => 'medium',
            'link'    => 'lightbox',   // lightbox | file | none
            'filters' => 'yes',        // yes | no — show the tag filter bar
            'orderby' => 'date',
            'order'   => 'DESC',
            'limit'   => -1,
        ];
    }

    /**
     * Whether the gallery's author may show this folder, so nobody publishes
     * a folder they are locked out of. Media folders need upload_files. With
     * no author (a widget) the gallery renders.
     */
    public static function authorCanView(int $folder_id): bool
    {
        $author = self::galleryAuthorId($folder_id);

        if ($author === null) {
            return true;
        }

        if ($author < 1 || !user_can($author, 'upload_files')) {
            return false;
        }

        return FolderService::canViewFolder($folder_id, $author);
    }

    /**
     * The comment's author when shortcodes run in comments (0 for a guest),
     * otherwise the post's author; null when there is neither.
     */
    private static function galleryAuthorId(int $folder_id): ?int
    {
        if (doing_filter('comment_text') || doing_filter('get_comment_text')) {
            $comment = get_comment();
            $author  = $comment ? (int) $comment->user_id : 0;
        } else {
            $post   = get_post();
            $author = $post instanceof \WP_Post && $post->post_author ? (int) $post->post_author : null;
        }

        /** @filter bivomedia/gallery_author_id Filters whose folder permissions a gallery renders with, for content shown outside posts and comments (forum replies, profiles). Null skips the check; 0 renders nothing. Params: (int|null $author_id, int $folder_id). */
        $filtered = apply_filters('bivomedia/gallery_author_id', $author, $folder_id);

        return $filtered === null ? null : (int) $filtered;
    }

    /** Shared by the shortcode and Pro's block. */
    public function render(array $atts): string
    {
        $folder_id = absint($atts['folder'] ?? 0);

        if (!$folder_id) {
            return '';
        }

        $atts['with_tags'] = !in_array($atts['filters'] ?? 'yes', ['no', 'false', '0', 0, false], true);

        $items = $this->getGalleryItems($folder_id, $atts);

        if (empty($items)) {
            return '';
        }

        $filters = $atts['with_tags'] ? $this->buildFilters($items) : [];

        $layout   = sanitize_text_field($atts['layout'] ?? 'grid');
        $columns  = max(1, absint($atts['columns'] ?? 3));
        $gap      = absint($atts['gap'] ?? 10);
        $link     = sanitize_text_field($atts['link'] ?? 'lightbox');

        if (!in_array($layout, ['grid', 'masonry'], true)) {
            $layout = 'grid';
        }

        if (!in_array($link, ['lightbox', 'file', 'none'], true)) {
            $link = 'lightbox';
        }

        $lightbox = $link === 'lightbox';

        $this->enqueueAssets($link, (bool) $filters);

        // Two galleries of one folder on a page need distinct ids.
        $gallery_id = 'bivomedia-gallery-' . $folder_id . '-' . (++self::$rendered);

        ob_start();
        include BIVOMEDIA_PLUGIN_DIR . 'includes/views/public/gallery.php';
        $html = ob_get_clean();

        /** @filter bivomedia/gallery_output Filters the final gallery HTML. Params: (string $html, int $folder_id, array $atts, array $items). */
        return apply_filters('bivomedia/gallery_output', $html, $folder_id, $atts, $items);
    }

    /**
     * Called from wp_enqueue_scripts for posts with a gallery, so the sheet
     * lands in <head>; a gallery found only while rendering gets it later.
     */
    public function enqueueStyle(): void
    {
        $this->registerAssets();

        if (Assets::isDev()) {
            DevServer::enqueueClient();
        }

        if (wp_style_is(self::STYLE_HANDLE, 'registered')) {
            wp_enqueue_style(self::STYLE_HANDLE);
        }
    }

    /** Safe to call once per gallery on a page. */
    public function enqueueAssets(string $link, bool $with_filters = false): void
    {
        $this->enqueueStyle();

        $scripts = [
            self::LIGHTBOX_HANDLE => $link === 'lightbox',
            self::FILTERS_HANDLE  => $with_filters,
        ];

        foreach ($scripts as $handle => $wanted) {
            if ($wanted && wp_script_is($handle, 'registered')) {
                wp_enqueue_script($handle);
            }
        }
    }

    /**
     * Register without enqueuing. block.json names no style/viewScript, which
     * classic themes would load on every page; Pro enqueues them for the
     * editor canvas on `enqueue_block_assets`.
     */
    public function registerAssets(): void
    {
        if (self::$registered) {
            return;
        }

        self::$registered = true;

        $scripts = [
            self::LIGHTBOX_HANDLE => 'src/public/lightbox.js',
            self::FILTERS_HANDLE  => 'src/public/gallery-filters.js',
        ];

        if (Assets::isDev()) {
            DevServer::registerStyle(self::STYLE_HANDLE, 'src/public/scss/gallery.scss');

            foreach ($scripts as $handle => $src) {
                DevServer::registerScript($handle, $src);
            }

            $this->addLightboxStrings();

            return;
        }

        $style = Assets::manifestFile('src/public/scss/gallery.scss');

        if ($style) {
            wp_register_style(self::STYLE_HANDLE, BIVOMEDIA_PLUGIN_URL . 'assets/' . $style, [], BIVOMEDIA_VERSION);
        }

        foreach ($scripts as $handle => $src) {
            $file = Assets::manifestFile($src);

            if ($file) {
                wp_register_script($handle, BIVOMEDIA_PLUGIN_URL . 'assets/' . $file, [], BIVOMEDIA_VERSION, true);
                Assets::markModule($handle);
            }
        }

        $this->addLightboxStrings();
    }

    /** Kept apart so a visitor's page doesn't carry the admin string map. */
    private function addLightboxStrings(): void
    {
        $strings = [
            'viewer'   => __('Image viewer', 'bivomedia'),
            'close'    => __('Close', 'bivomedia'),
            'previous' => __('Previous image', 'bivomedia'),
            'next'     => __('Next image', 'bivomedia'),
            /* translators: 1: image number, 2: number of images */
            'position' => __('Image %1$s of %2$s', 'bivomedia'),
        ];

        wp_add_inline_script(self::LIGHTBOX_HANDLE, 'window.BivoMediaLightbox = ' . wp_json_encode($strings) . ';', 'before');
    }

    private function sanitizeOrder(string $order): string
    {
        $order = strtoupper($order);
        return in_array($order, ['ASC', 'DESC'], true) ? $order : 'DESC';
    }
}
