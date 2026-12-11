<?php

namespace BivoMedia\Classes\Services\Migration\Adapters;

if (!defined('ABSPATH')) exit;

use BivoMedia\Classes\Core\PostTypeSupport;
use BivoMedia\Classes\Models\FolderItemModel;
use BivoMedia\Classes\Services\Migration\AttachmentMatcher;
use BivoMedia\Classes\Services\Migration\MigrationAdapter;

/**
 * BivoMedia's own JSON export. Its tree comes from an uploaded file, so
 * readTree() is a stub and MigrationService::previewJsonImport() calls
 * buildTree() with the validated upload.
 */
class JsonAdapter implements MigrationAdapter
{
    public function slug(): string
    {
        return 'json';
    }

    public function label(): string
    {
        return __('BivoMedia JSON backup', 'bivomedia');
    }

    public function supportedObjectTypes(): array
    {
        return array_keys(PostTypeSupport::getSelectableObjectTypes());
    }

    /** Never detected; this source is reached only by uploading a file. */
    public function isAvailable(): array
    {
        return ['active' => false, 'hasData' => false];
    }

    public function readTree(string $objectType): array
    {
        return [];
    }

    public function verificationLevel(): string
    {
        return 'verified';
    }

    public function caveats(): array
    {
        return [];
    }

    /**
     * source_ref is "{source_install}:{export_id}", so two sites' exports
     * can't collide in the import_identity unique key.
     *
     * @param array $decoded A validated export (MigrationService::previewJsonImport()).
     * @return array<int, array{source_ref: string, name: string, parent_source_ref: ?string, item_ids: int[], unresolved_items: int}>
     */
    public function buildTree(array $decoded, string $objectType): array
    {
        $source_install = (string) ($decoded['source_install'] ?? '');
        $post_type = PostTypeSupport::postTypeFor($objectType);
        $tree = [];

        $folders = [];
        foreach ((array) ($decoded['folders'] ?? []) as $folder) {
            if (is_array($folder) && (string) ($folder['object_type'] ?? '') === $objectType && (string) ($folder['export_id'] ?? '') !== '') {
                $folders[] = $folder;
            }
        }

        $items_of = static fn(array $folder): array => is_array($folder['items'] ?? null) ? $folder['items'] : [];

        // Matched for every folder at once; a lookup per folder rescans every path.
        $media_matches = $objectType === FolderItemModel::TYPE_MEDIA
            ? AttachmentMatcher::matchMediaItemLists(array_map($items_of, $folders))
            : [];

        foreach ($folders as $index => $folder) {
            $matched = $objectType === FolderItemModel::TYPE_MEDIA
                ? $media_matches[$index]
                : AttachmentMatcher::matchPostItems($items_of($folder), $post_type);

            $export_id = (string) $folder['export_id'];
            $parent_export_id = $folder['parent_export_id'] ?? null;

            $tree[] = [
                'source_ref'        => $source_install . ':' . $export_id,
                'name'               => (string) ($folder['name'] ?? ''),
                'parent_source_ref' => $parent_export_id ? $source_install . ':' . $parent_export_id : null,
                'item_ids'           => $matched['ids'],
                'unresolved_items'   => $matched['unresolved'],
                'color'              => isset($folder['color']) ? (string) $folder['color'] : null,
            ];
        }

        return $tree;
    }
}
