<?php

namespace BivoMedia\Classes\Core;

if (!defined('ABSPATH')) exit;

use BivoMedia\Classes\Models\FolderItemModel;
use BivoMedia\Classes\Services\FileSizeIndexService;
use BivoMedia\Classes\Services\FolderService;
use BivoMedia\Classes\Services\MediaCounts;

/**
 * Attachment and list-table query filters: the sidebar's folder and sort
 * parameters, and the current user's folder scope.
 */
class AttachmentQueryFilters
{
    /**
     * Private query vars carrying a prepared id subquery instead of a long
     * post__in. A theme could forward client args into them, so only SQL
     * passed through trust() is applied.
     */
    public const IN_SQL_VAR     = 'bivomedia_in_sql';
    public const NOT_IN_SQL_VAR = 'bivomedia_not_in_sql';

    /** @var array<string, true> */
    private static array $trusted = [];

    private MediaCounts $counts;

    public function __construct(MediaCounts $counts)
    {
        $this->counts = $counts;
    }

    /** Apply the sidebar's folder and sort params to the grid's query. */
    public function filterAttachmentQuery(array $query): array
    {
        // WP strips unknown keys via array_intersect_key() before this filter,
        // so custom params come from $_REQUEST['query']. No nonce, like core's
        // own handler: it only narrows a read-only query with checked values.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Capability-gated read-only query filter; core's handler is nonce-free too.
        $raw_query = isset($_REQUEST['query']) && is_array($_REQUEST['query'])
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- See above.
            ? map_deep(wp_unslash($_REQUEST['query']), 'sanitize_text_field')
            : [];

        /** @filter bivomedia/media_library_scope_sql Prepared SQL selecting the attachment ids the grid shows instead of a folder's, or null to filter by folder as usual. Pro's tag filter answers here. Params: (string|null $sql, array $raw_query). */
        $scope_sql = apply_filters('bivomedia/media_library_scope_sql', null, $raw_query);

        if (is_string($scope_sql) && $scope_sql !== '') {
            $query[self::IN_SQL_VAR] = self::trust($scope_sql);
        } elseif (isset($raw_query['bivomedia_folder_id'])) {
            $folder_id = intval($raw_query['bivomedia_folder_id']);

            /** @filter bivomedia/media_library_query Filters the attachment query args in the Media Library. */
            $query = apply_filters('bivomedia/media_library_query', $query, $folder_id);

            $itemModel = new FolderItemModel();

            if ($folder_id === -1) {
                // Uncategorized.
                $query[self::NOT_IN_SQL_VAR] = self::trust($itemModel->organizedSql(FolderItemModel::TYPE_MEDIA));
            } elseif ($folder_id > 0) {
                if (!FolderService::canViewFolder($folder_id)) {
                    $query['post__in'] = [0];
                } else {
                    $query[self::IN_SQL_VAR] = self::trust($itemModel->inFoldersSql([$folder_id], FolderItemModel::TYPE_MEDIA));
                }
            }
            // 0 is All Media.
        }

        // Before orderby: the size and type sorts need the direction.
        if (isset($raw_query['bivomedia_order'])) {
            $order = strtoupper(sanitize_text_field($raw_query['bivomedia_order']));
            if (in_array($order, ['ASC', 'DESC'], true)) {
                $query['order'] = $order;
            }
        }

        if (isset($raw_query['bivomedia_orderby'])) {
            $query = $this->applySort($query, sanitize_text_field($raw_query['bivomedia_orderby']));
        }

        return $query;
    }

    /**
     * Size and type can't be plain `orderby` values: size lives in metadata
     * and parse_orderby() drops `post_mime_type`. The SQL filters build them.
     */
    private function applySort(array $query, string $orderby): array
    {
        switch ($orderby) {
            case 'date':
            case 'title':
            case 'modified':
                $query['orderby'] = $orderby;
                break;

            // Older names, still in saved preferences.
            case 'filesize':
            case 'meta_value_num':
                $query['bivomedia_sort'] = 'filesize';
                $this->registerSortFilters();
                (new FileSizeIndexService())->scheduleBackfill();
                break;

            case 'mimetype':
            case 'post_mime_type':
                $query['bivomedia_sort'] = 'mimetype';
                $this->registerSortFilters();
                break;
        }

        return $query;
    }

    /** Hooked only for a request that asked for one of these sorts. */
    private function registerSortFilters(): void
    {
        if (has_filter('posts_join', [$this, 'joinSortTables'])) {
            return;
        }

        add_filter('posts_join', [$this, 'joinSortTables'], 10, 2);
        add_filter('posts_orderby', [$this, 'orderBySortColumn'], 10, 2);
        add_filter('posts_request', [$this, 'hintSizeSort'], 10, 2);
        add_filter('posts_request_ids', [$this, 'hintSizeSort'], 10, 2);
    }

    /** LEFT JOIN so attachments the backfill hasn't reached still appear. */
    public function joinSortTables(string $join, \WP_Query $query): string
    {
        global $wpdb;

        if ($query->get('bivomedia_sort') !== 'filesize') {
            return $join;
        }

        // A subquery reads only the size rows via the meta_key index. CAST
        // because meta_value is longtext ("900" > "2365000").
        $join .= $wpdb->prepare(
            " LEFT JOIN (SELECT post_id, CAST(meta_value AS UNSIGNED) AS size
                           FROM {$wpdb->postmeta}
                          WHERE meta_key = %s) AS bivomedia_filesize
                     ON bivomedia_filesize.post_id = {$wpdb->posts}.ID ",
            FileSizeIndexService::META_KEY
        );

        return $join;
    }

    /**
     * Stop MySQL merging the size subquery into a per-row join (about 2x
     * slower at 100k). The hint must follow SELECT directly. Full-row queries
     * take it on posts_request_ids: changing posts_request stops WP splitting.
     */
    public function hintSizeSort(string $request, \WP_Query $query): string
    {
        if ($query->get('bivomedia_sort') !== 'filesize') {
            return $request;
        }

        if (current_filter() === 'posts_request' && !in_array($query->get('fields'), ['ids', 'id=>parent'], true)) {
            return $request;
        }

        return (string) preg_replace('/^\s*SELECT\b/i', 'SELECT /*+ NO_MERGE(bivomedia_filesize) */', $request, 1);
    }

    /** Bare ORDER BY clause for the two sorts WP_Query can't express; core adds the prefix. */
    public function orderBySortColumn(string $orderby, \WP_Query $query): string
    {
        global $wpdb;

        $sort = $query->get('bivomedia_sort');

        if ($sort !== 'filesize' && $sort !== 'mimetype') {
            return $orderby;
        }

        // Interpolated into SQL below.
        $order = strtoupper((string) $query->get('order'));
        $order = in_array($order, ['ASC', 'DESC'], true) ? $order : 'DESC';

        if ($sort === 'mimetype') {
            return "{$wpdb->posts}.post_mime_type {$order}, {$wpdb->posts}.post_date DESC";
        }

        // IS NULL first so un-indexed items sort last in both directions.
        return "bivomedia_filesize.size IS NULL ASC, "
             . "bivomedia_filesize.size {$order}, "
             . "{$wpdb->posts}.post_date DESC";
    }

    /** Mark PHP-built SQL as safe for IN_SQL_VAR / NOT_IN_SQL_VAR. */
    public static function trust(?string $sql): ?string
    {
        if ($sql !== null && $sql !== '') {
            self::$trusted[$sql] = true;
        }

        return $sql;
    }

    public function applyIdScopes(string $where, \WP_Query $query): string
    {
        global $wpdb;

        $in = $query->get(self::IN_SQL_VAR);
        if (is_string($in) && isset(self::$trusted[$in])) {
            $where .= " AND {$wpdb->posts}.ID IN ({$in})";
        }

        $not_in = $query->get(self::NOT_IN_SQL_VAR);
        if (is_string($not_in) && isset(self::$trusted[$not_in])) {
            $where .= " AND {$wpdb->posts}.ID NOT IN ({$not_in})";
        }

        return $where;
    }

    /**
     * Keep only files in the current user's folders, for every admin and REST
     * attachment query (grid, list mode, search, block editor picker).
     */
    public function scopeAttachmentQuery(string $where, \WP_Query $query): string
    {
        if (!is_admin() && !(defined('REST_REQUEST') && REST_REQUEST)) {
            return $where;
        }

        $post_type = $query->get('post_type');
        if (!in_array('attachment', is_array($post_type) ? $post_type : [$post_type], true)) {
            return $where;
        }

        $allowed = $this->counts->allowedFolderIds();
        if ($allowed === null) {
            return $where;
        }

        global $wpdb;

        $visible = (new FolderItemModel())->inFoldersSql($allowed, FolderItemModel::TYPE_MEDIA);
        if ($visible === null) {
            return $where . ' AND 1=0';
        }

        return $where . " AND {$wpdb->posts}.ID IN ({$visible})";
    }
}
