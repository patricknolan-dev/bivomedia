<?php

namespace BivoMedia\Classes\Services\Migration;

if (!defined('ABSPATH')) exit;

/**
 * A source a folder tree can be imported from: a third-party plugin or the
 * JSON backup. Implementations must never write to their source.
 */
interface MigrationAdapter
{
    /** Stable slug: 'filebird', 'real_media_library', 'folders', 'wicked_folders', 'wp_media_folder'. */
    public function slug(): string;

    public function label(): string;

    /** @return array{active: bool, hasData: bool} Whether the source plugin is active, and whether it has anything to import. */
    public function isAvailable(): array;

    /** @return string[] Object type slugs this source can supply folders for. */
    public function supportedObjectTypes(): array;

    /**
     * The whole source tree for one type, as a flat parent-referenced list.
     * Sources are same-site, so item_ids are real ids and unresolved_items is 0.
     *
     * @return array<int, array{source_ref: string, name: string, parent_source_ref: ?string, item_ids: int[], unresolved_items: int, color?: ?string}>
     */
    public function readTree(string $objectType): array;

    /** 'verified' (read from the plugin's own source) or 'corroborated' (only via other plugins' importers). */
    public function verificationLevel(): string;

    /** @return string[] Short notes shown in the UI about what this source does not carry over. */
    public function caveats(): array;
}
