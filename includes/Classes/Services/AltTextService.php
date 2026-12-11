<?php

namespace BivoMedia\Classes\Services;

if (!defined('ABSPATH')) exit;

/**
 * Images with no alt text: how many, which, and saving the fix.
 */
class AltTextService
{
    private const META_KEY = '_wp_attachment_image_alt';

    /** Transient holding missingCount(); dropped whenever an image or its alt text changes. */
    private const COUNT_CACHE_KEY = 'bivomedia_alt_text_missing_count';

    /** Most alt texts written by one request; the editor saves a page at a time. */
    public const MAX_BATCH = 200;

    /** Private query var marking missing()'s query for missingAltClauses(). */
    private const MISSING_VAR = 'bivomedia_missing_alt';

    /** Whether this request already dropped the cached count; spares a bulk save 200 deletes. */
    private static bool $count_cleared = false;

    /** Drop the cached count whenever it may have changed. */
    public function register(): void
    {
        add_action('add_attachment', [self::class, 'clearCountCache']);
        add_action('delete_attachment', [self::class, 'clearCountCache']);
        // Fire for every post type; only an attachment moves the count.
        add_action('wp_trash_post', [self::class, 'onPostTrashToggled']);
        add_action('untrashed_post', [self::class, 'onPostTrashToggled']);

        foreach (['added_post_meta', 'updated_post_meta', 'deleted_post_meta'] as $hook) {
            add_action($hook, [self::class, 'onAltMetaChanged'], 10, 3);
        }

        add_action('switch_blog', [self::class, 'forgetSiteState']);
    }

    /** The cleared flag belongs to the previous site. */
    public static function forgetSiteState(): void
    {
        self::$count_cleared = false;
    }

    public static function clearCountCache(): void
    {
        if (self::$count_cleared) {
            return;
        }

        delete_transient(self::COUNT_CACHE_KEY);
        self::$count_cleared = true;
    }

    public static function onPostTrashToggled(int $post_id): void
    {
        if (get_post_type($post_id) === 'attachment') {
            self::clearCountCache();
        }
    }

    /**
     * @param int|int[] $meta_id
     * @param int       $object_id
     * @param string    $meta_key
     */
    public static function onAltMetaChanged($meta_id, $object_id, $meta_key): void
    {
        if ($meta_key === self::META_KEY) {
            self::clearCountCache();
        }
    }

    /**
     * Images with no alt text, cached until something changes it. A count
     * narrowed to a Pro-scoped user's folders is never cached.
     */
    public function missingCount(): int
    {
        $scoped = (new MediaCounts())->allowedFolderIds() !== null;

        if (!$scoped) {
            $cached = get_transient(self::COUNT_CACHE_KEY);
            if ($cached !== false) {
                return (int) $cached;
            }
        }

        $count = (int) $this->missingQuery(1, 1)->found_posts;

        if ($scoped) {
            return $count;
        }

        set_transient(self::COUNT_CACHE_KEY, $count, DAY_IN_SECONDS);
        self::$count_cleared = false;

        return $count;
    }

    /**
     * @return array{items: array, total: int, page: int, perPage: int, totalPages: int}
     */
    public function missing(int $page, int $per_page): array
    {
        $page     = max(1, $page);
        $per_page = min(50, max(1, $per_page));

        // The total comes from the cached missingCount(), not a recount per page.
        $query = $this->missingQuery($page, $per_page, false);

        $ids   = array_map('intval', $query->posts);
        $total = $this->missingCount();

        _prime_post_caches($ids, false, true);

        $items = array_map(function ($id) {
            $title = get_the_title($id);
            if ($title === '') {
                $title = basename(get_attached_file($id) ?: '');
            }

            return [
                'id'        => $id,
                'title'     => $title,
                'thumbnail' => wp_get_attachment_image_url($id, 'thumbnail') ?: wp_get_attachment_image_url($id, 'medium'),
                'alt'       => get_post_meta($id, self::META_KEY, true),
            ];
        }, $ids);

        return [
            'items'      => $items,
            'total'      => $total,
            'page'       => $page,
            'perPage'    => $per_page,
            'totalPages' => max(1, (int) ceil($total / $per_page)),
        ];
    }

    /** A WP_Query, so the folder-scope filters on posts_where still apply. */
    private function missingQuery(int $page, int $per_page, bool $count = true): \WP_Query
    {
        add_filter('posts_clauses', [$this, 'missingAltClauses'], 10, 2);

        $query = new \WP_Query([
            'no_found_rows'   => !$count,
            'post_type'       => 'attachment',
            'post_status'     => 'inherit',
            'post_mime_type'  => 'image',
            'posts_per_page'  => $per_page,
            'paged'           => $page,
            'orderby'         => ['date' => 'DESC', 'ID' => 'DESC'],
            'fields'          => 'ids',
            self::MISSING_VAR => true,
        ]);

        remove_filter('posts_clauses', [$this, 'missingAltClauses'], 10);

        return $query;
    }

    /**
     * "No alt text, or an empty one" as a NOT EXISTS. A meta_query would join
     * every meta row and need a GROUP BY.
     *
     * @param array<string, string> $clauses
     * @return array<string, string>
     */
    public function missingAltClauses(array $clauses, \WP_Query $query): array
    {
        global $wpdb;

        if (!$query->get(self::MISSING_VAR)) {
            return $clauses;
        }

        $clauses['where'] .= $wpdb->prepare(
            " AND NOT EXISTS (
                 SELECT 1 FROM {$wpdb->postmeta} AS bivomedia_alt
                  WHERE bivomedia_alt.post_id = {$wpdb->posts}.ID
                    AND bivomedia_alt.meta_key = %s
                    AND bivomedia_alt.meta_value <> ''
             )",
            self::META_KEY
        );

        return $clauses;
    }

    /**
     * Items the user can't edit are skipped; anything past MAX_BATCH is ignored.
     *
     * @param  array<int, array{id?: mixed, alt?: mixed}> $items
     * @return int How many were written.
     */
    public function save(array $items): int
    {
        $updated = 0;

        foreach (array_slice($items, 0, self::MAX_BATCH) as $item) {
            if (!is_array($item) || !is_numeric($item['id'] ?? null) || !is_string($item['alt'] ?? '')) {
                continue;
            }

            $id = absint($item['id']);
            if ($id <= 0 || get_post_type($id) !== 'attachment') {
                continue;
            }

            if (!current_user_can('edit_post', $id)) {
                continue;
            }

            $alt = sanitize_text_field((string) ($item['alt'] ?? ''));

            // update_post_meta() also returns false when the value is unchanged.
            if (update_post_meta($id, self::META_KEY, $alt) !== false || get_post_meta($id, self::META_KEY, true) === $alt) {
                $updated++;
            }
        }

        return $updated;
    }
}
