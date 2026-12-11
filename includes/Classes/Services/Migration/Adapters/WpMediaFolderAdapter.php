<?php

namespace BivoMedia\Classes\Services\Migration\Adapters;

if (!defined('ABSPATH')) exit;

use BivoMedia\Classes\Models\FolderItemModel;

/**
 * WP Media Folder (by JoomUnited) is not installed in this environment, so
 * its schema was not read directly — but it does not need to be guessed:
 * FileBird's, PixelVault's and Folders by Premio's own importers all target
 * the same thing, a standard hierarchical `wpmf-category` taxonomy on
 * attachments. Flagged "corroborated", one notch below the other four
 * adapters' "verified directly against the plugin's own installed source".
 */
class WpMediaFolderAdapter extends TaxonomyAdapter
{
    private const TAXONOMY = 'wpmf-category';

    public function slug(): string
    {
        return 'wp_media_folder';
    }

    public function label(): string
    {
        return __('WP Media Folder (JoomUnited)', 'bivomedia');
    }

    public function supportedObjectTypes(): array
    {
        return [FolderItemModel::TYPE_MEDIA];
    }

    protected function taxonomyFor(string $objectType): ?string
    {
        return $objectType === FolderItemModel::TYPE_MEDIA ? self::TAXONOMY : null;
    }

    public function verificationLevel(): string
    {
        return 'corroborated';
    }

    public function caveats(): array
    {
        return [__('BivoMedia reads this plugin\'s folders the same way other import tools do, but hasn\'t tested it against a live install. Check the preview before you import.', 'bivomedia')];
    }
}
