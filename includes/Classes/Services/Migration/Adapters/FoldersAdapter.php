<?php

namespace BivoMedia\Classes\Services\Migration\Adapters;

if (!defined('ABSPATH')) exit;

use BivoMedia\Classes\Core\PostTypeSupport;

/**
 * Folders by Premio 3.2.6 — verified directly from
 * includes/Folders/{Init,Settings}.php. A standard taxonomy per
 * enabled post type, read from the `folders_settings` option (plain list of
 * post type slugs, default ['page', 'post', 'attachment']):
 * post → post_folder, page → folder, attachment → media_folder,
 * any other post type → "{post_type}_folder".
 */
class FoldersAdapter extends TaxonomyAdapter
{
    public function slug(): string
    {
        return 'folders';
    }

    public function label(): string
    {
        return __('Folders by Premio', 'bivomedia');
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

        if ($post_type === 'post') {
            return 'post_folder';
        }
        if ($post_type === 'page') {
            return 'folder';
        }
        if ($post_type === 'attachment') {
            return 'media_folder';
        }

        return $post_type . '_folder';
    }

    /** @return string[] Post type slugs, as the `folders_settings` option stores them. */
    private function enabledPostTypes(): array
    {
        $settings = get_option('folders_settings', false);

        return is_array($settings) ? $settings : ['page', 'post', 'attachment'];
    }

    /** `folder_info` term meta's `has_color` is a hex string, or '' when unset. */
    protected function colorForTerm(\WP_Term $term): ?string
    {
        $info = get_term_meta($term->term_id, 'folder_info', true);
        $color = is_array($info) ? ($info['has_color'] ?? '') : '';

        return $color !== '' ? (string) $color : null;
    }

    public function caveats(): array
    {
        return [__('Folder colors carry over; sticky, pinned, locked and active-state flags have no equivalent here and are dropped.', 'bivomedia')];
    }
}
