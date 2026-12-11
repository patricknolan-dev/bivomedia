<?php

namespace BivoMedia\Classes\Services\Migration\Adapters;

if (!defined('ABSPATH')) exit;

use BivoMedia\Classes\Core\PostTypeSupport;
use BivoMedia\Classes\Services\Migration\MigrationAdapter;

/**
 * Shared base for every source that stores its folders as a standard
 * WordPress taxonomy (Folders by Premio, Wicked Folders, WP Media Folder) —
 * one class reused for three sources, the same way FileBird's own
 * TermFolderImport is one class reused for the taxonomy-based plugins it
 * imports from. Only taxonomy name resolution differs per subclass.
 */
abstract class TaxonomyAdapter implements MigrationAdapter
{
    /** The taxonomy for one object type, or null when this source does not cover it. */
    abstract protected function taxonomyFor(string $objectType): ?string;

    /** A term's folder color, if this source stores one. Null leaves the destination's default color. */
    protected function colorForTerm(\WP_Term $term): ?string
    {
        return null;
    }

    /** Shared by the two sources whose folders are enabled per post type in an option. */
    protected function objectTypesForPostTypes(array $postTypes): array
    {
        $types = [];
        foreach ($postTypes as $post_type) {
            $types[] = PostTypeSupport::objectTypeFor($post_type);
        }

        return array_values(array_unique($types));
    }

    public function isAvailable(): array
    {
        $active = false;
        $hasData = false;

        foreach ($this->supportedObjectTypes() as $objectType) {
            $taxonomy = $this->taxonomyFor($objectType);
            if (!$taxonomy || !taxonomy_exists($taxonomy)) {
                continue;
            }

            $active = true;

            $count = wp_count_terms(['taxonomy' => $taxonomy, 'hide_empty' => false]);
            if (!is_wp_error($count) && (int) $count > 0) {
                $hasData = true;
            }
        }

        return ['active' => $active, 'hasData' => $hasData];
    }

    public function readTree(string $objectType): array
    {
        $taxonomy = $this->taxonomyFor($objectType);
        if (!$taxonomy || !taxonomy_exists($taxonomy)) {
            return [];
        }

        $terms = get_terms(['taxonomy' => $taxonomy, 'hide_empty' => false]);
        if (is_wp_error($terms) || !$terms) {
            return [];
        }

        $tree = [];

        foreach ($terms as $term) {
            $item_ids = get_objects_in_term($term->term_id, $taxonomy);

            $tree[] = [
                'source_ref'        => (string) $term->term_id,
                'name'               => (string) $term->name,
                'parent_source_ref' => $term->parent ? (string) $term->parent : null,
                'item_ids'           => is_wp_error($item_ids) ? [] : array_map('intval', $item_ids),
                'unresolved_items'   => 0,
                'color'              => $this->colorForTerm($term),
            ];
        }

        return $tree;
    }

    public function verificationLevel(): string
    {
        return 'verified';
    }

    public function caveats(): array
    {
        return [];
    }
}
