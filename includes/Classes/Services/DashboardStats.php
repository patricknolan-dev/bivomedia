<?php

namespace BivoMedia\Classes\Services;

if (!defined('ABSPATH')) exit;

use BivoMedia\Classes\Models\FolderItemModel;
use BivoMedia\Classes\Models\FolderModel;
use BivoMedia\Classes\Models\SettingsModel;

/**
 * The library numbers the Dashboard's health panel shows.
 */
class DashboardStats
{
    /**
     * @return array<string, int|null>
     */
    public static function collect(): array
    {
        $itemModel = new FolderItemModel();
        $allowed   = (new MediaCounts())->allowedFolderIds();

        if ($allowed === null) {
            $total_folders = (new FolderModel())->countAll();
            $total_items   = $itemModel->countAll();
            $total_media   = (int) wp_count_posts('attachment')->inherit;

            $organized_media = $itemModel->getTotalCount(FolderItemModel::TYPE_MEDIA);

            // Posts, pages and CPTs, the latter stored under their own slug.
            $organized_posts = $itemModel->countOrganizedExcept(FolderItemModel::TYPE_MEDIA);
        } else {
            // A scoped user's library is what their folders hold; nothing is unfiled.
            $total_folders   = count($allowed);
            $total_media     = $itemModel->countInFolders($allowed, FolderItemModel::TYPE_MEDIA);
            $organized_media = $total_media;
            $organized_posts = 0;
            foreach ((new FolderModel())->storedObjectTypes() as $object_type) {
                if ($object_type !== FolderItemModel::TYPE_MEDIA) {
                    $organized_posts += $itemModel->countInFolders($allowed, $object_type);
                }
            }
            $total_items = $total_media + $organized_posts;
        }

        // With the setting off the alt-text editor is refused, so skip the count.
        $missing_alt_text = SettingsModel::get('enable_alt_text_view')
            ? (new AltTextService())->missingCount()
            : null;

        /** @filter bivomedia/dashboard_stats The Dashboard's library numbers. Pro adds total_tags. Params: (array $stats). */
        return apply_filters('bivomedia/dashboard_stats', [
            'total_folders'    => $total_folders,
            'total_items'      => $total_items,
            'total_media'      => $total_media,
            'organized_media'  => $organized_media,
            'organized_posts'  => $organized_posts,
            'unorganized'      => max(0, $total_media - $organized_media),
            'missing_alt_text' => $missing_alt_text,
        ]);
    }
}
