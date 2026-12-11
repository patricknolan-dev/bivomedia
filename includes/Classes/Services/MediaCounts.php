<?php

namespace BivoMedia\Classes\Services;

if (!defined('ABSPATH')) exit;

use BivoMedia\Classes\Core\PostTypeSupport;
use BivoMedia\Classes\Models\FolderItemModel;

/**
 * Library totals and the current user's folder scope. One instance is shared
 * per request, so the scope filter resolves once.
 */
class MediaCounts
{
    /** allowedFolderIds() memo: false until resolved, then int[]|null. */
    private $allowed_folder_ids = false;

    /**
     * @param string $object_type Object type slug.
     * @return array{total: int, uncategorized: int}
     */
    public function countsFor(string $object_type): array
    {
        $post_type = PostTypeSupport::postTypeFor($object_type);

        // As core's list tables count: leaves out others' private posts.
        $status_counts = (array) wp_count_posts($post_type, 'readable');

        if ($object_type === FolderItemModel::TYPE_MEDIA) {
            $total = (int) ($status_counts['inherit'] ?? 0);
        } else {
            // Everything but trash and the auto-drafts WP creates on "Add New".
            unset($status_counts['trash'], $status_counts['auto-draft']);
            $total = (int) array_sum($status_counts);
        }

        $itemModel = new FolderItemModel();

        // A scoped user's library is their folders; nothing is uncategorized.
        $allowed = $this->allowedFolderIds();
        if ($allowed !== null) {
            return ['total' => $itemModel->countInFolders($allowed, $object_type), 'uncategorized' => 0];
        }

        $organized = $this->organizedCount($object_type);

        // The organized count is site-wide and cached; take out what the
        // readable total left out, or Uncategorized comes up short.
        $type_object = get_post_type_object($post_type);
        if ($object_type !== FolderItemModel::TYPE_MEDIA && $type_object && !current_user_can($type_object->cap->read_private_posts)) {
            $organized -= $itemModel->countFiledPrivateOfOthers($object_type, $post_type, get_current_user_id());
        }

        return [
            'total'         => $total,
            'uncategorized' => max(0, $total - $organized),
        ];
    }

    /**
     * Objects of a type in at least one folder. Read on nearly every screen,
     * so cached beside the tree and dropped with it by clearCache().
     */
    private function organizedCount(string $object_type): int
    {
        FolderService::flushPendingClears();

        $key    = FolderService::COUNT_CACHE_KEY . $object_type;
        $cached = get_transient($key);

        if ($cached !== false) {
            return (int) $cached;
        }

        $count = (new FolderItemModel())->getTotalCount($object_type);
        set_transient($key, $count, HOUR_IN_SECONDS);

        return $count;
    }

    /**
     * The folders the current user is limited to, or null for all. Pro's
     * access rules answer; core has no scope.
     *
     * @return int[]|null
     */
    public function allowedFolderIds(): ?array
    {
        if ($this->allowed_folder_ids === false) {
            /** @filter bivomedia/allowed_folder_ids Folder ids the current user is limited to (descendants included), or null for no limit. Files outside them, and unfiled files, are hidden from that user. Params: (int[]|null $folder_ids). */
            $ids = apply_filters('bivomedia/allowed_folder_ids', null);

            $this->allowed_folder_ids = is_array($ids) ? array_values(array_map('intval', $ids)) : null;
        }

        return $this->allowed_folder_ids;
    }

    /** For switch_blog: the scope is the site's own folders and access rules. */
    public function forgetSiteState(): void
    {
        $this->allowed_folder_ids = false;
    }
}
