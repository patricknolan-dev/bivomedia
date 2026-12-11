<?php

namespace BivoMedia\Classes\Services\Migration;

if (!defined('ABSPATH')) exit;

use BivoMedia\Classes\Core\PostTypeSupport;
use BivoMedia\Classes\Helpers\Helper;
use BivoMedia\Classes\Helpers\Result;
use BivoMedia\Classes\Models\AttachmentModel;
use BivoMedia\Classes\Models\FolderItemModel;
use BivoMedia\Classes\Models\FolderModel;
use BivoMedia\Classes\Models\SettingsModel;
use BivoMedia\Classes\Services\FolderService;
use BivoMedia\Classes\Services\Migration\Adapters\FileBirdAdapter;
use BivoMedia\Classes\Services\Migration\Adapters\FoldersAdapter;
use BivoMedia\Classes\Services\Migration\Adapters\JsonAdapter;
use BivoMedia\Classes\Services\Migration\Adapters\RealMediaLibraryAdapter;
use BivoMedia\Classes\Services\Migration\Adapters\WickedFoldersAdapter;
use BivoMedia\Classes\Services\Migration\Adapters\WpMediaFolderAdapter;

/**
 * Stage, preview, run, shared by every source. A transient holds the staged
 * tree between preview and run; another is the process lock.
 */
class MigrationService
{
    private const LOCK_KEY    = 'bivomedia_migration_lock';
    private const LOCK_TTL    = 60;
    private const STAGE_TTL   = HOUR_IN_SECONDS;

    /** @return array<string, MigrationAdapter> slug => adapter, JSON excluded (it is only uploaded). */
    private function adapters(): array
    {
        $adapters = [
            new FileBirdAdapter(),
            new RealMediaLibraryAdapter(),
            new FoldersAdapter(),
            new WickedFoldersAdapter(),
            new WpMediaFolderAdapter(),
        ];

        $map = [];
        foreach ($adapters as $adapter) {
            $map[$adapter->slug()] = $adapter;
        }

        /** @filter bivomedia/migration_adapters Filters the registered import sources. Params: (array $adapters) slug => MigrationAdapter. */
        return apply_filters('bivomedia/migration_adapters', $map);
    }

    /**
     * @return array<int, array{slug: string, label: string, active: bool, hasData: bool, verification: string, objectTypes: string[], caveats: string[]}>
     */
    public function detect(): array
    {
        $rows = [];

        foreach ($this->adapters() as $adapter) {
            $availability = $adapter->isAvailable();

            $rows[] = [
                'slug'         => $adapter->slug(),
                'label'        => $adapter->label(),
                'active'       => (bool) ($availability['active'] ?? false),
                'hasData'      => (bool) ($availability['hasData'] ?? false),
                'verification' => $adapter->verificationLevel(),
                'objectTypes'  => $adapter->supportedObjectTypes(),
                'caveats'      => $adapter->caveats(),
            ];
        }

        return $rows;
    }

    public function previewPluginImport(string $slug, string $objectType): array
    {
        $adapters = $this->adapters();

        if (!isset($adapters[$slug])) {
            return Result::fail(__('Unknown import source.', 'bivomedia'));
        }

        $adapter = $adapters[$slug];

        if (!in_array($objectType, $adapter->supportedObjectTypes(), true)) {
            return Result::fail(__('This source does not have folders of that content type.', 'bivomedia'));
        }

        $availability = $adapter->isAvailable();
        if (empty($availability['active'])) {
            return Result::fail(__('That plugin is not active on this site.', 'bivomedia'));
        }

        return $this->stageAndPreview($slug, $objectType, $adapter->readTree($objectType), $adapter->caveats());
    }

    /**
     * @param array|null $file One entry of $_FILES, read by the AJAX route.
     */
    public function previewJsonImport(?array $file, string $objectType): array
    {
        $validated = $this->validateJsonUpload($file);
        if (empty($validated['success'])) {
            return $validated;
        }

        $adapter = new JsonAdapter();
        $tree = $adapter->buildTree($validated['decoded'], $objectType);

        return $this->stageAndPreview('json', $objectType, $tree, []);
    }

    public function exportJson(string $objectType): array
    {
        if (!FolderItemModel::isValidType($objectType)) {
            return Result::fail(__('Unknown content type.', 'bivomedia'), 400);
        }

        /** @filter bivomedia/migration_export_max_items Filters the largest number of items a JSON export or import will process. Params: (int $count). */
        $max_items = (int) apply_filters('bivomedia/migration_export_max_items', 100000);
        $install_uuid = self::installUuid();
        $item_model = new FolderItemModel();
        $attachment_model = new AttachmentModel();
        $folders = (new FolderModel())->getFolders($objectType);
        $post_type = PostTypeSupport::postTypeFor($objectType);
        $is_media = $objectType === FolderItemModel::TYPE_MEDIA;
        $upload_base = trailingslashit(wp_get_upload_dir()['basedir']);

        $out_folders = [];
        $total_items = 0;

        foreach ($folders as $folder) {
            $folder_id = (int) $folder->id;
            $export_id = Uuid::v5($install_uuid, 'folder:' . $folder_id);
            $parent_export_id = ((int) $folder->parent_id > 0)
                ? Uuid::v5($install_uuid, 'folder:' . (int) $folder->parent_id)
                : null;

            $object_ids = array_map('intval', $item_model->getFolderObjectIds($folder_id, $objectType));
            $total_items += count($object_ids);
            if ($total_items > $max_items) {
                return Result::fail(__('This folder structure is too large to export in one file.', 'bivomedia'), 413);
            }

            // Batched, uncached reads keep big libraries out of the object cache.
            $found = $is_media
                ? $attachment_model->attachedFilesByIds($object_ids)
                : $attachment_model->slugsByIds($object_ids);

            $items = [];
            foreach ($object_ids as $object_id) {
                if (!isset($found[$object_id])) {
                    continue;
                }

                $items[] = $is_media
                    ? self::mediaExportItem($object_id, $found[$object_id], $upload_base)
                    : self::postExportItem($object_id, $found[$object_id], $post_type);
            }

            $row = [
                'export_id'        => $export_id,
                'parent_export_id' => $parent_export_id,
                'name'             => (string) $folder->name,
                'object_type'      => $objectType,
                'color'            => (string) $folder->color,
                'items'            => $items,
            ];

            /** @filter bivomedia/export_folder_structure Filters one folder's exported row. Params: (array $row, int $folder_id). */
            $out_folders[] = apply_filters('bivomedia/export_folder_structure', $row, $folder_id);
        }

        return Result::ok(['export' => [
            'bivomedia_export' => true,
            'schema_version'   => 1,
            'format_version'   => '1.0.0',
            'plugin_version'   => defined('BIVOMEDIA_VERSION') ? BIVOMEDIA_VERSION : '0.0.0',
            'exported_at'      => current_time('c'),
            'source_install'   => $install_uuid,
            'object_types'     => [$objectType],
            'folders'          => $out_folders,
        ]]);
    }

    /**
     * @param array<string, string> $manualResolutions source_ref => policy, for name_match cases the user resolved individually.
     */
    public function run(string $policy, array $manualResolutions, string $objectType): array
    {
        if (get_transient(self::LOCK_KEY)) {
            return Result::fail(__('A migration is already running. Try again in a minute.', 'bivomedia'));
        }

        set_transient(self::LOCK_KEY, microtime(), self::LOCK_TTL);

        try {
            $staged = get_transient($this->stageKey());

            if (!is_array($staged) || !isset($staged['tree'], $staged['source'], $staged['object_type'])) {
                return Result::fail(__('Nothing is staged to import. Preview it again first.', 'bivomedia'));
            }

            if ($staged['object_type'] !== $objectType) {
                return Result::fail(__('The content type changed since this was staged. Preview it again.', 'bivomedia'));
            }

            // Re-checked here: the feature may have been turned off since the preview.
            $setting = $staged['source'] === 'json' ? 'enable_json_export' : 'enable_plugin_import';
            if (!SettingsModel::get($setting)) {
                return Result::fail(__('This feature is turned off.', 'bivomedia'), 403);
            }

            if (!FolderItemModel::isValidType($objectType) || !FolderService::canManageStructure($objectType)) {
                return Result::fail(__('You do not have permission to import folders here.', 'bivomedia'), 403);
            }

            if (!array_key_exists($policy, ConflictResolver::policies())) {
                $policy = ConflictResolver::POLICY_SKIP;
            }

            if (function_exists('set_time_limit')) {
                // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Refused on some hosts; the request simply runs under the default limit.
                @set_time_limit(0);
            }
            wp_suspend_cache_addition(true);

            $result = $this->walk($staged['tree'], $objectType, $staged['source'], false, $policy, $manualResolutions);

            delete_transient($this->stageKey());
            FolderService::clearCache($objectType);

            /** @action bivomedia/migration_completed Fires after an import finishes. Params: (string $source, array $summary). */
            do_action('bivomedia/migration_completed', $staged['source'], $result);

            unset($result['destinationIdOf']);

            return Result::ok([
                'source'     => $staged['source'],
                'objectType' => $objectType,
                'summary'    => $result,
            ]);
        } finally {
            delete_transient(self::LOCK_KEY);
        }
    }

    // ── Shared staging ────────────────────────────────

    /**
     * @param array<int, array{source_ref: string, name: string, parent_source_ref: ?string, item_ids: int[], unresolved_items: int}> $tree
     * @param string[] $caveats
     */
    private function stageAndPreview(string $source, string $objectType, array $tree, array $caveats): array
    {
        $dry = $this->walk($tree, $objectType, $source, true);

        set_transient($this->stageKey(), [
            'source'      => $source,
            'object_type' => $objectType,
            'tree'        => $tree,
            'staged_at'   => time(),
        ], self::STAGE_TTL);

        $item_count = 0;
        $unresolved_items = 0;
        foreach ($tree as $node) {
            $item_count += count($node['item_ids']);
            $unresolved_items += (int) ($node['unresolved_items'] ?? 0);
        }

        return Result::ok([
            'source'     => $source,
            'objectType' => $objectType,
            'caveats'    => $caveats,
            'counts'     => [
                'folders'         => count($tree),
                'willCreate'      => $dry['created'],
                'willMatch'       => $dry['matched'],
                'items'           => $item_count,
                'unresolvedItems' => $unresolved_items,
            ],
            'conflicts'  => $dry['conflicts'],
            'errors'     => $dry['errors'],
            'policies'   => ConflictResolver::policies(),
        ]);
    }

    /** The size cap for an uploaded JSON import file, before the server's own upload limit. */
    public static function importMaxBytes(): int
    {
        /** @filter bivomedia/migration_import_max_bytes Filters the size cap for an uploaded JSON import file. Params: (int $bytes). */
        return (int) apply_filters('bivomedia/migration_import_max_bytes', 20 * MB_IN_BYTES);
    }

    private function stageKey(): string
    {
        return 'bivomedia_migration_staged_' . get_current_user_id();
    }

    // ── The shared tree walk ────

    /**
     * A dry run only classifies and reports; a real run creates, reuses or
     * skips by the conflict policy. Parents are resolved before children.
     *
     * @param array<int, array{source_ref: string, name: string, parent_source_ref: ?string, item_ids: int[], unresolved_items: int, color?: ?string}> $tree
     * @param array<string, string> $manualResolutions
     * @return array{created: int, matched: int, skipped: int, conflicts: array, errors: array, unresolvedItems: int, destinationIdOf: array<string, int>}
     */
    private function walk(
        array $tree,
        string $objectType,
        string $source,
        bool $dryRun,
        string $policy = ConflictResolver::POLICY_SKIP,
        array $manualResolutions = []
    ): array {
        $resolver = new ConflictResolver((new FolderModel())->getFolders($objectType));

        $byRef = [];
        $unresolvedItems = 0;
        foreach ($tree as $node) {
            $byRef[$node['source_ref']] = $node;
            $unresolvedItems += (int) ($node['unresolved_items'] ?? 0);
        }

        $destinationIdOf = [];
        $summary = [
            'created'         => 0,
            'matched'         => 0,
            'skipped'         => 0,
            'conflicts'       => [],
            'errors'          => [],
            'unresolvedItems' => $unresolvedItems,
        ];

        $placeholder = 0;

        $visit = function (
            string $ref,
            array $ancestry
        ) use (
            &$visit,
            &$byRef,
            &$destinationIdOf,
            &$summary,
            &$placeholder,
            $resolver,
            $objectType,
            $source,
            $dryRun,
            $policy,
            $manualResolutions
        ) {
            if (isset($destinationIdOf[$ref])) {
                return;
            }

            if (in_array($ref, $ancestry, true)) {
                $summary['errors'][] = ['source_ref' => $ref, 'classification' => ConflictResolver::CYCLE];
                $destinationIdOf[$ref] = 0;
                return;
            }

            $node = $byRef[$ref] ?? null;
            if ($node === null) {
                return;
            }

            $parent_ref = $node['parent_source_ref'] ?? null;
            $destination_parent_id = 0;

            if ($parent_ref !== null && $parent_ref !== '') {
                if (!isset($byRef[$parent_ref])) {
                    $summary['errors'][] = [
                        'source_ref'     => $ref,
                        'name'           => $node['name'],
                        'classification' => ConflictResolver::INVALID_PARENT,
                    ];
                } else {
                    if (!isset($destinationIdOf[$parent_ref])) {
                        $visit($parent_ref, array_merge($ancestry, [$ref]));
                    }
                    $destination_parent_id = $destinationIdOf[$parent_ref] ?? 0;
                }
            }

            $classified = $resolver->classify($source, $ref, $node['name'], $destination_parent_id);

            switch ($classified['classification']) {
                case ConflictResolver::IDENTITY_MATCH:
                    $folder = $classified['folder'];
                    $destinationIdOf[$ref] = (int) $folder->id;

                    if (!$dryRun) {
                        if ((string) $folder->name !== $node['name'] || (int) $folder->parent_id !== $destination_parent_id) {
                            $renamed = (new FolderService())->updateFolder((int) $folder->id, [
                                'name'      => $node['name'],
                                'parent_id' => $destination_parent_id,
                            ]);
                            if (empty($renamed['success'])) {
                                $summary['errors'][] = [
                                    'source_ref' => $ref,
                                    'name'       => $node['name'],
                                    'message'    => $renamed['message'] ?? __('Could not update this folder to match its source.', 'bivomedia'),
                                ];
                            }
                        }

                        (new FolderItemModel())->addMany((int) $folder->id, $node['item_ids'], $objectType);
                        /** @action bivomedia/migration_folder_imported Fires once per folder an import touched. Params: (string $source, int $destination_folder_id). */
                        do_action('bivomedia/migration_folder_imported', $source, (int) $folder->id);
                    }

                    $summary['matched']++;
                    break;

                case ConflictResolver::NAME_MATCH:
                    $folder = $classified['folder'];

                    if ($dryRun) {
                        $summary['conflicts'][] = [
                            'source_ref'         => $ref,
                            'name'               => $node['name'],
                            'existingFolderId'   => (int) $folder->id,
                            'existingFolderName' => (string) $folder->name,
                        ];
                        $destinationIdOf[$ref] = (int) $folder->id;
                        break;
                    }

                    $effective_policy = $manualResolutions[$ref] ?? $policy;

                    if ($effective_policy === ConflictResolver::POLICY_REUSE) {
                        // Never claim a reused folder without filing its items.
                        $reused = Helper::transaction(function () use ($folder, $source, $ref, $node, $objectType): bool {
                            global $wpdb;

                            if (!(new FolderModel())->stampIdentity((int) $folder->id, $source, $ref)) {
                                return false;
                            }
                            (new FolderItemModel())->addMany((int) $folder->id, $node['item_ids'], $objectType);

                            return $wpdb->last_error === '';
                        });

                        if (!$reused) {
                            $summary['errors'][] = [
                                'source_ref' => $ref,
                                'name'       => $node['name'],
                                'message'    => __('Could not import into the existing folder.', 'bivomedia'),
                            ];
                            $destinationIdOf[$ref] = (int) $folder->id;
                            break;
                        }

                        $resolver->remember((object) [
                            'id'                => $folder->id,
                            'name'              => $folder->name,
                            'parent_id'         => $folder->parent_id,
                            'import_source'     => $source,
                            'import_source_ref' => $ref,
                        ]);
                        $destinationIdOf[$ref] = (int) $folder->id;
                        $summary['matched']++;
                        do_action('bivomedia/migration_folder_imported', $source, (int) $folder->id);
                    } elseif ($effective_policy === ConflictResolver::POLICY_CREATE_SEPARATE) {
                        $new_id = $this->createAndStamp($node, $destination_parent_id, $objectType, $source, $ref, true, $resolver, $summary);
                        $destinationIdOf[$ref] = $new_id;
                    } else {
                        // Skip, or manual with no choice made: leave the folder alone.
                        $destinationIdOf[$ref] = (int) $folder->id;
                        $summary['skipped']++;
                        $summary['conflicts'][] = [
                            'source_ref'         => $ref,
                            'name'               => $node['name'],
                            'existingFolderId'   => (int) $folder->id,
                            'existingFolderName' => (string) $folder->name,
                            'resolution'         => 'skip',
                        ];
                    }
                    break;

                case ConflictResolver::NO_MATCH:
                default:
                    if ($dryRun) {
                        $placeholder--;
                        $destinationIdOf[$ref] = $placeholder;
                        $summary['created']++;
                        break;
                    }

                    $destinationIdOf[$ref] = $this->createAndStamp($node, $destination_parent_id, $objectType, $source, $ref, false, $resolver, $summary);
                    break;
            }
        };

        foreach ($tree as $node) {
            $ref = $node['source_ref'];
            $parent_ref = $node['parent_source_ref'] ?? null;
            if ($parent_ref === null || $parent_ref === '' || !isset($byRef[$parent_ref])) {
                $visit($ref, []);
            }
        }

        foreach ($tree as $node) {
            $visit($node['source_ref'], []);
        }

        return $summary + ['destinationIdOf' => $destinationIdOf];
    }

    /** Create, stamp and fill the folder for one node; returns 0 on failure. */
    private function createAndStamp(
        array $node,
        int $destinationParentId,
        string $objectType,
        string $source,
        string $ref,
        bool $disambiguateName,
        ConflictResolver $resolver,
        array &$summary
    ): int {
        $name = $disambiguateName
            ? $this->makeCopyName($node['name'], $destinationParentId, $objectType)
            : $node['name'];

        $color = $node['color'] ?? FolderModel::DEFAULT_COLOR;

        // One transaction: an unstamped folder would be created again next run.
        $new_id  = 0;
        $message = '';
        $ok = Helper::transaction(function () use ($name, $destinationParentId, $color, $objectType, $source, $ref, $node, &$new_id, &$message): bool {
            global $wpdb;

            $result = (new FolderService())->createFolder($name, $destinationParentId, (string) ($color ?: FolderModel::DEFAULT_COLOR), $objectType);
            if (empty($result['success'])) {
                $message = (string) ($result['message'] ?? '');
                return false;
            }

            $new_id = (int) $result['folder']->id;
            if (!(new FolderModel())->stampIdentity($new_id, $source, $ref)) {
                return false;
            }

            (new FolderItemModel())->addMany($new_id, $node['item_ids'], $objectType);

            return $wpdb->last_error === '';
        });

        if (!$ok) {
            $summary['errors'][] = [
                'source_ref' => $ref,
                'name'       => $node['name'],
                'message'    => $message !== '' ? $message : __('Failed to create this folder.', 'bivomedia'),
            ];
            return 0;
        }

        $resolver->remember((object) [
            'id'                => $new_id,
            'name'              => $name,
            'parent_id'         => $destinationParentId,
            'import_source'     => $source,
            'import_source_ref' => $ref,
        ]);
        $summary['created']++;

        /** @action bivomedia/migration_folder_imported Fires once per folder an import touched. Params: (string $source, int $destination_folder_id). */
        do_action('bivomedia/migration_folder_imported', $source, $new_id);

        return $new_id;
    }

    private function makeCopyName(string $name, int $parentId, string $objectType): string
    {
        $model = new FolderModel();

        if (!$model->duplicateExists($name, $parentId, 0, $objectType)) {
            return $name;
        }

        $suffix = 2;
        do {
            $candidate = sprintf('%s (%d)', $name, $suffix);
            $suffix++;
        } while ($model->duplicateExists($candidate, $parentId, 0, $objectType));

        return $candidate;
    }

    // ── JSON upload validation ─────────────────

    /**
     * @param array|null $file One entry of $_FILES.
     * @return array{success: bool, message?: string, status?: int, decoded?: array}
     */
    private function validateJsonUpload(?array $file): array
    {
        // Checked before tmp_name, which PHP leaves empty for an oversized file.
        $code = (int) ($file['error'] ?? UPLOAD_ERR_OK);
        if ($file && ($code === UPLOAD_ERR_INI_SIZE || $code === UPLOAD_ERR_FORM_SIZE)) {
            return Result::fail(__('That file is too large to upload.', 'bivomedia'));
        }

        if (!$file || $code === UPLOAD_ERR_NO_FILE || empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
            return Result::fail(__('No file was uploaded.', 'bivomedia'));
        }

        if ($code !== UPLOAD_ERR_OK) {
            return Result::fail(__('The upload did not complete.', 'bivomedia'));
        }

        $max_bytes = self::importMaxBytes();

        if ((int) ($file['size'] ?? 0) > $max_bytes) {
            return Result::fail(__('That file is larger than this site allows for a folder-structure import.', 'bivomedia'));
        }

        // Only parsed, never stored, so json_decode() is the content check.
        // wp_check_filetype_and_ext() would refuse .json, which isn't in the
        // default upload allow-list.
        $checked = wp_check_filetype((string) ($file['name'] ?? ''), ['json' => 'application/json']);
        if (($checked['ext'] ?? '') !== 'json') {
            return Result::fail(__('That file is not a BivoMedia folder-structure export (.json).', 'bivomedia'));
        }

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_read -- A small, already size-capped and type-checked file, read once.
        $contents = file_get_contents($file['tmp_name']);
        if ($contents === false || strlen($contents) > $max_bytes) {
            return Result::fail(__('Could not read the uploaded file.', 'bivomedia'));
        }

        $decoded = json_decode($contents, true, 64, JSON_BIGINT_AS_STRING);
        if (!is_array($decoded) || json_last_error() !== JSON_ERROR_NONE) {
            return Result::fail(__('That file is not valid JSON.', 'bivomedia'));
        }

        if (empty($decoded['bivomedia_export'])) {
            return Result::fail(__('That file is not a BivoMedia folder-structure export.', 'bivomedia'));
        }

        if ((int) ($decoded['schema_version'] ?? 0) !== 1) {
            return Result::fail(__('This file needs a different version of BivoMedia to import.', 'bivomedia'));
        }

        if (!is_array($decoded['folders'] ?? null)) {
            return Result::fail(__('That file is missing its folder list.', 'bivomedia'));
        }

        /** This filter is documented in MigrationService::exportJson(). */
        $max_folders = (int) apply_filters('bivomedia/migration_export_max_items', 100000);
        if (count($decoded['folders']) > $max_folders) {
            return Result::fail(__('That file has more folders than this site allows importing at once.', 'bivomedia'));
        }

        foreach ($decoded['folders'] as $folder) {
            if (!is_array($folder) || !isset($folder['export_id'], $folder['name'], $folder['object_type']) || !is_array($folder['items'] ?? [])) {
                return Result::fail(__('That file has a malformed folder entry.', 'bivomedia'));
            }
        }

        return Result::ok(['decoded' => $decoded]);
    }

    // ── Export item shaping ────────────────────────────

    /**
     * @param array{mime: string, path: string} $file From AttachmentModel::attachedFilesByIds().
     */
    private static function mediaExportItem(int $attachment_id, array $file, string $uploadBase): array
    {
        $path = $file['path'];

        return [
            'path'     => $path,
            'filename' => wp_basename($path),
            'mime'     => $file['mime'],
            'size'     => self::attachmentFileSize($uploadBase, $path),
            'id_hint'  => $attachment_id,
        ];
    }

    private static function postExportItem(int $post_id, string $slug, string $postType): array
    {
        return [
            'slug'      => $slug,
            'post_type' => $postType,
            'id_hint'   => $post_id,
        ];
    }

    private static function attachmentFileSize(string $uploadBase, string $relativePath): int
    {
        if ($relativePath === '') {
            return 0;
        }

        $path = $uploadBase . $relativePath;

        return file_exists($path) ? (int) filesize($path) : 0;
    }

    private static function installUuid(): string
    {
        $uuid = get_option('bivomedia_install_uuid');
        if (!$uuid) {
            $uuid = wp_generate_uuid4();
            update_option('bivomedia_install_uuid', $uuid, false);
        }

        return (string) $uuid;
    }
}
