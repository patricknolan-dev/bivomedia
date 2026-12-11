<?php

namespace BivoMedia\Classes\Services\Migration\Adapters;

if (!defined('ABSPATH')) exit;

use BivoMedia\Classes\Core\PostTypeSupport;

/**
 * Wicked Folders 4.2.0 — verified directly from classes/wicked-folders.php.
 * Taxonomy per post type in the `wicked_folders_post_types` option,
 * named `wf_{post_type:20}_folders` — confirmed independently by Folders by
 * Premio's own importer, which hardcodes `wf_attachment_folders` for the
 * media case. Media library folders are a Wicked Folders **Pro** feature; if
 * `wf_attachment_folders` happens to exist, it is still picked up, flagged
 * "detected, unverified" rather than claimed as tested.
 */
class WickedFoldersAdapter extends TaxonomyAdapter
{
    public function slug(): string
    {
        return 'wicked_folders';
    }

    public function label(): string
    {
        return __('Wicked Folders', 'bivomedia');
    }

    public function supportedObjectTypes(): array
    {
        return $this->objectTypesForPostTypes($this->enabledPostTypes());
    }

    protected function taxonomyFor(string $objectType): ?string
    {
        $post_type = PostTypeSupport::postTypeFor($objectType);

        if (!in_array($post_type, $this->enabledPostTypes(), true)) {
            return null;
        }

        return 'wf_' . substr($post_type, 0, 20) . '_folders';
    }

    /** @return string[] Post type slugs, as the `wicked_folders_post_types` option stores them. */
    private function enabledPostTypes(): array
    {
        $types = get_option('wicked_folders_post_types', false);

        return is_array($types) ? $types : ['page'];
    }

    public function caveats(): array
    {
        return [
            __('Media library folders are a Wicked Folders Pro feature — if detected here, treat it as unverified rather than tested.', 'bivomedia'),
        ];
    }
}
