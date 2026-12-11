<?php

namespace BivoMedia\Classes\Services\Migration;

if (!defined('ABSPATH')) exit;

/**
 * Classifies a staged source folder against the destination tree. Read-only;
 * built once per run from one FolderModel::getFolders() call.
 */
class ConflictResolver
{
    public const IDENTITY_MATCH = 'identity_match';
    public const NO_MATCH       = 'no_match';
    public const NAME_MATCH     = 'name_match';
    public const INVALID_PARENT = 'invalid_parent';
    public const CYCLE          = 'cycle';

    public const POLICY_SKIP            = 'skip';
    public const POLICY_REUSE           = 'reuse';
    public const POLICY_CREATE_SEPARATE = 'create_separate';
    public const POLICY_MANUAL          = 'manual';

    /** @var array<string, object> "source|ref" => folder row */
    private array $byIdentity = [];

    /** @var array<string, object> "parentId|normalizedName" => folder row */
    private array $byNameParent = [];

    /**
     * @param object[] $existingFolders A FolderModel::getFolders() result for the destination object type.
     */
    public function __construct(array $existingFolders)
    {
        foreach ($existingFolders as $folder) {
            $this->remember($folder);
        }
    }

    public static function normalize(string $name): string
    {
        return mb_strtolower(trim($name));
    }

    /**
     * @return array{classification: string, folder: ?object}
     */
    public function classify(string $source, string $sourceRef, string $name, int $destinationParentId): array
    {
        $identityKey = $source . '|' . $sourceRef;
        if (isset($this->byIdentity[$identityKey])) {
            return ['classification' => self::IDENTITY_MATCH, 'folder' => $this->byIdentity[$identityKey]];
        }

        $nameKey = $destinationParentId . '|' . self::normalize($name);
        if (isset($this->byNameParent[$nameKey])) {
            return ['classification' => self::NAME_MATCH, 'folder' => $this->byNameParent[$nameKey]];
        }

        return ['classification' => self::NO_MATCH, 'folder' => null];
    }

    /** Index a folder created or matched during the walk. */
    public function remember(object $folder): void
    {
        if (!empty($folder->import_source) && isset($folder->import_source_ref) && $folder->import_source_ref !== '') {
            $this->byIdentity[$folder->import_source . '|' . $folder->import_source_ref] = $folder;
        }

        $key = (int) $folder->parent_id . '|' . self::normalize((string) $folder->name);
        $this->byNameParent[$key] = $folder;
    }

    /**
     * @return array<string, string> policy slug => label
     */
    public static function policies(): array
    {
        /** @filter bivomedia/migration_conflict_policies Filters the conflict-resolution policies offered for a name_match. Params: (array $policies). */
        return apply_filters('bivomedia/migration_conflict_policies', [
            self::POLICY_SKIP            => __('Skip existing', 'bivomedia'),
            self::POLICY_REUSE           => __('Reuse matching folders', 'bivomedia'),
            self::POLICY_CREATE_SEPARATE => __('Create separate folders', 'bivomedia'),
            self::POLICY_MANUAL          => __('Manual resolution', 'bivomedia'),
        ]);
    }
}
