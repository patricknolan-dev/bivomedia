<?php

namespace BivoMedia\Classes\Services;

if (!defined('ABSPATH')) exit;

use BivoMedia\Classes\Core\PostTypeSupport;
use BivoMedia\Classes\Helpers\Helper;
use BivoMedia\Classes\Helpers\Result;
use BivoMedia\Classes\Models\FolderItemModel;
use BivoMedia\Classes\Models\FolderModel;

/**
 * Folder create/update/delete with validation and permission checks; the REST
 * routes are thin wrappers. Failures carry 'status', the HTTP code to answer with.
 */
class FolderService
{
    /** One transient per object type, so a media upload keeps the Posts tree. */
    public const TREE_CACHE_KEY = 'bivomedia_folder_tree_';

    /** Transient prefix for how many objects of a type sit in any folder (MediaCounts). */
    public const COUNT_CACHE_KEY = 'bivomedia_organized_count_';

    /** Cache group whose last_changed moves with every clearCache(); galleries key on it. */
    public const LAST_CHANGED_GROUP = 'bivomedia_folders';

    /** Caps the undo data one bulk delete (up to 200 folders) records in total. */
    private const UNDO_ITEMS_PER_REQUEST = 50000;

    private static int $undoItemsUsed = 0;

    /** @var array<int, array<string, true>> Blog id => object types clearCacheLater() owes a clear. */
    private static array $pendingClears = [];

    private FolderModel $model;

    public function __construct()
    {
        $this->model = new FolderModel();
    }

    public function createFolder(string $name, int $parent_id = 0, string $color = FolderModel::DEFAULT_COLOR, string $object_type = 'media'): array
    {
        $parent_id = absint($parent_id);

        $error = $this->validateName($name);
        if ($error) {
            return $error;
        }

        $name = sanitize_text_field($name);

        if (!$this->canUseType($object_type) || !self::canManageStructure($object_type)) {
            return Result::fail(__('You do not have permission to create folders here.', 'bivomedia'), 403);
        }

        // Folder 0 is the root, which a scoped user may not add to.
        if (!self::canManageFolder($parent_id)) {
            return Result::fail(__('You do not have permission to create folders here.', 'bivomedia'), 403);
        }

        if ($parent_id > 0) {
            $parent = $this->model->getFolder($parent_id);
            if (!$parent) {
                return Result::fail(__('Parent folder not found.', 'bivomedia'));
            }
            // A child under a foreign-type parent is unreachable from either tree.
            if ($parent->object_type !== $object_type) {
                return Result::fail(__('Parent folder belongs to a different content type.', 'bivomedia'));
            }
        }

        // Filter before the duplicate check, so a rewritten name that already
        // exists is caught here rather than by the unique key.
        $name = $this->filteredName($name, 0);
        if ($name === null) {
            return Result::fail(__('Folder name is required.', 'bivomedia'));
        }

        if ($this->model->duplicateExists($name, $parent_id, 0, $object_type)) {
            return Result::fail(__('A folder with this name already exists in the same location.', 'bivomedia'));
        }

        $folder_id = $this->model->createFolder([
            'name'        => $name,
            'parent_id'   => $parent_id,
            'object_type' => $object_type,
            'color'       => Helper::sanitizeColor($color),
        ]);

        if (!$folder_id) {
            return Result::fail(__('Failed to create folder.', 'bivomedia'), 500);
        }

        self::clearCache($object_type);

        /** @action bivomedia/folder_created Fires after a folder is created. Param: (int $folder_id). */
        do_action('bivomedia/folder_created', $folder_id);

        return Result::ok([
            'message' => __('Folder created successfully.', 'bivomedia'),
            'folder'  => $this->model->getFolder($folder_id),
        ]);
    }

    /**
     * Change any of name, parent_id and color. Keys absent from $data are left
     * alone; a key present with null is treated as absent too.
     */
    public function updateFolder(int $id, array $data): array
    {
        $id = absint($id);

        $folder = $this->model->getFolder($id);
        if (!$folder) {
            return Result::fail(__('Folder not found.', 'bivomedia'), 404);
        }

        if (!$this->canUseType((string) $folder->object_type) || !self::canManageStructure((string) $folder->object_type) || !self::canManageFolder($id)) {
            return Result::fail(__('You do not have permission to edit this folder.', 'bivomedia'), 403);
        }

        $update = [];

        if (isset($data['name'])) {
            $error = $this->validateName((string) $data['name']);
            if ($error) {
                return $error;
            }

            $name = sanitize_text_field((string) $data['name']);

            // Filter before the duplicate check, as in createFolder().
            $filtered = $this->filteredName($name, $id);
            if ($filtered === null) {
                return Result::fail(__('Folder name is required.', 'bivomedia'));
            }

            $parent_for_check = isset($data['parent_id']) ? absint($data['parent_id']) : (int) $folder->parent_id;

            if ($this->model->duplicateExists($filtered, $parent_for_check, $id, (string) $folder->object_type)) {
                return Result::fail(__('A folder with this name already exists in the same location.', 'bivomedia'));
            }

            $update['name'] = $filtered;
        }

        if (isset($data['parent_id'])) {
            $new_parent = absint($data['parent_id']);

            if ($new_parent === $id) {
                return Result::fail(__('A folder cannot be its own parent.', 'bivomedia'));
            }

            // Includes the root (0), which a scoped user may not move into.
            if ((int) $folder->parent_id !== $new_parent && !self::canManageFolder($new_parent)) {
                return Result::fail(__('You do not have permission to move folders there.', 'bivomedia'), 403);
            }

            if ($new_parent > 0) {
                if ($this->model->isDescendantOf($new_parent, $id)) {
                    return Result::fail(__('Cannot move folder into one of its subfolders.', 'bivomedia'));
                }

                $parent = $this->model->getFolder($new_parent);
                if (!$parent) {
                    return Result::fail(__('Target parent folder not found.', 'bivomedia'));
                }
                if ($parent->object_type !== $folder->object_type) {
                    return Result::fail(__('Cannot move a folder into another content type\'s folder.', 'bivomedia'));
                }
            }

            // A bare move checks the current name against its new siblings.
            if (!isset($data['name']) && (int) $folder->parent_id !== $new_parent
                && $this->model->duplicateExists((string) $folder->name, $new_parent, $id, (string) $folder->object_type)) {
                return Result::fail(__('A folder with this name already exists in the same location.', 'bivomedia'));
            }

            $update['parent_id'] = $new_parent;
        }

        if (isset($data['color'])) {
            $update['color'] = Helper::sanitizeColor($data['color']);
        }

        if (empty($update)) {
            return Result::fail(__('No changes provided.', 'bivomedia'));
        }

        if (!$this->model->updateFolder($id, $update)) {
            return Result::fail(__('Failed to update folder.', 'bivomedia'), 500);
        }

        self::clearCache((string) $folder->object_type);

        /** @action bivomedia/folder_updated Fires after a folder is updated (name, parent, or color). Param: (int $folder_id). */
        do_action('bivomedia/folder_updated', $id);

        return Result::ok([
            'message' => __('Folder updated successfully.', 'bivomedia'),
            'folder'  => $this->model->getFolder($id),
        ]);
    }

    public function deleteFolder(int $id): array
    {
        $id = absint($id);

        $folder = $this->model->getFolder($id);
        if (!$folder) {
            return Result::fail(__('Folder not found.', 'bivomedia'), 404);
        }

        if (!$this->canUseType((string) $folder->object_type) || !self::canManageStructure((string) $folder->object_type)
            || !self::canManageFolder($id) || !self::canDeleteFolder($id)) {
            return Result::fail(__('You do not have permission to delete this folder.', 'bivomedia'), 403);
        }

        $child_rows = $this->model->getChildren($id);
        $new_parent = (int) $folder->parent_id;

        // Children move up to this folder's parent, so they need a move's
        // checks: scope, and no name clash with the unique key.
        if ($child_rows) {
            if (!self::canManageFolder($new_parent)) {
                return Result::fail(__('You do not have permission to move this folder\'s subfolders to its parent.', 'bivomedia'), 403);
            }

            foreach ($child_rows as $child) {
                if ($this->model->duplicateExists((string) $child->name, $new_parent, (int) $child->id, (string) $folder->object_type)) {
                    return Result::fail(
                        sprintf(
                            /* translators: %s: folder name */
                            __('Cannot delete: a folder named "%s" already exists where its subfolder would move to. Rename or move it first.', 'bivomedia'),
                            $child->name
                        )
                    );
                }
            }
        }

        // Read the undo data before the delete. A folder past the cap is not
        // undoable, so its item ids are never loaded.
        $children   = array_map(static fn($child) => (int) $child->id, $child_rows);
        $item_count = (int) $folder->item_count;
        $reversible = $item_count <= OperationLog::MAX_REVERSIBLE_ITEMS
            && self::$undoItemsUsed + $item_count <= self::UNDO_ITEMS_PER_REQUEST;
        $objects    = $reversible ? (new FolderItemModel())->getFolderObjectIds($id, (string) $folder->object_type) : [];

        if ($reversible) {
            self::$undoItemsUsed += $item_count;
        }

        if (!$this->model->deleteFolder($id)) {
            return Result::fail(__('Failed to delete folder.', 'bivomedia'), 500);
        }

        $operation_id = (new OperationLog())->record(OperationLog::FOLDER_DELETE, [[
            'id'         => $id,
            'title'      => (string) $folder->name,
            'parent_id'  => (int) $folder->parent_id,
            'color'      => (string) $folder->color,
            'created_at' => (string) $folder->created_at,
            'children'   => $children,
            'objects'    => array_map('intval', $objects),
        ]], ['object_type' => (string) $folder->object_type, 'reversible' => $reversible]);

        self::clearCache((string) $folder->object_type);

        /** @action bivomedia/folder_deleted Fires after a folder is permanently deleted. Param: (int $folder_id). */
        do_action('bivomedia/folder_deleted', $id);

        $result = Result::ok([
            'message'     => __('Folder deleted successfully.', 'bivomedia'),
            'object_type' => (string) $folder->object_type,
            'operationId' => $operation_id,
            'undoable'    => $reversible && $operation_id > 0,
        ]);

        // The delete went ahead either way; say now that it can't be undone.
        if (!$reversible) {
            $result['historyNote'] = __('It held too many items to be undone from History.', 'bivomedia');
        } elseif (!$operation_id) {
            $result['historyNote'] = __('It could not be written to History, so it cannot be undone.', 'bivomedia');
        }

        return $result;
    }

    /** Cached per type for an hour. */
    public function getFolderTree(string $object_type = 'media'): array
    {
        self::flushPendingClears();

        $tree = get_transient(self::TREE_CACHE_KEY . $object_type);

        if (!is_array($tree)) {
            $tree = $this->model->getTree($object_type);
            set_transient(self::TREE_CACHE_KEY . $object_type, $tree, HOUR_IN_SECONDS);
        }

        $tree = $this->withoutUnreadableCounts($tree, $object_type);

        /** @filter bivomedia/folder_tree Filters the folder tree. A node may carry can_manage / can_delete; false hides those actions on it in the sidebar. Params: (array $tree, string $object_type). */
        return apply_filters('bivomedia/folder_tree', $tree, $object_type);
    }

    /**
     * The cached counts are site-wide; take out other users' private posts for
     * a user without read_private_posts. Attachments are 'inherit', so media is
     * unaffected.
     */
    private function withoutUnreadableCounts(array $tree, string $object_type): array
    {
        if ($tree === [] || $object_type === FolderItemModel::TYPE_MEDIA) {
            return $tree;
        }

        $post_type   = PostTypeSupport::postTypeFor($object_type);
        $type_object = get_post_type_object($post_type);

        if (!$type_object || current_user_can($type_object->cap->read_private_posts)) {
            return $tree;
        }

        $hidden = (new FolderItemModel())->countFiledPrivateOfOthersByFolder($object_type, $post_type, get_current_user_id());

        return $hidden ? self::subtractCounts($tree, $hidden) : $tree;
    }

    /** @param array<int, int> $hidden folder id => items to take off its count. */
    private static function subtractCounts(array $nodes, array $hidden): array
    {
        foreach ($nodes as &$node) {
            $id = (int) ($node['id'] ?? 0);

            if (isset($hidden[$id])) {
                $node['item_count'] = max(0, (int) ($node['item_count'] ?? 0) - $hidden[$id]);
            }

            if (!empty($node['children'])) {
                $node['children'] = self::subtractCounts($node['children'], $hidden);
            }
        }
        unset($node);

        return $nodes;
    }

    /** Drop the cached tree and count of one type, or of every type when null. */
    public static function clearCache(?string $object_type = null): void
    {
        // Deleting last_changed is the bump: the next read sets a new one.
        wp_cache_delete('last_changed', self::LAST_CHANGED_GROUP);

        if ($object_type !== null) {
            delete_transient(self::TREE_CACHE_KEY . $object_type);
            delete_transient(self::COUNT_CACHE_KEY . $object_type);
            return;
        }

        foreach (array_keys(PostTypeSupport::getSelectableObjectTypes()) as $type) {
            delete_transient(self::TREE_CACHE_KEY . $type);
            delete_transient(self::COUNT_CACHE_KEY . $type);
        }
    }

    /**
     * clearCache() for per-object code in bulk actions: each type is cleared
     * once, before the next cache read or at shutdown.
     */
    public static function clearCacheLater(string $object_type): void
    {
        if (!self::$pendingClears) {
            add_action('shutdown', [self::class, 'flushPendingClears']);
        }

        self::$pendingClears[get_current_blog_id()][$object_type] = true;
    }

    /** Run deferred clears, each on its own site. Call before reading these caches. */
    public static function flushPendingClears(): void
    {
        if (!self::$pendingClears) {
            return;
        }

        $pending = self::$pendingClears;
        self::$pendingClears = [];
        $current = get_current_blog_id();

        foreach ($pending as $blog_id => $types) {
            $switch = $blog_id !== $current && is_multisite();

            if ($switch) {
                switch_to_blog($blog_id);
            }

            foreach (array_keys($types) as $type) {
                self::clearCache((string) $type);
            }

            if ($switch) {
                restore_current_blog();
            }
        }
    }

    /**
     * The REST routes gate on this too, but only here is the folder's own type
     * known; without it a post editor could manage media folders.
     */
    private function canUseType(string $object_type): bool
    {
        return PostTypeSupport::canUseFolders($object_type);
    }

    /**
     * The tree is shared site-wide like a taxonomy, so changing it follows
     * edit_others_posts; filing one's own items needs only canUseFolders().
     */
    public static function canManageStructure(string $object_type): bool
    {
        $post_type = get_post_type_object(PostTypeSupport::postTypeFor($object_type));
        $allowed   = $post_type && current_user_can($post_type->cap->edit_others_posts);

        /** @filter bivomedia/can_manage_folder_structure Whether the current user may create, rename, move or delete folders of a type. Default: the type's edit_others_posts capability. Params: (bool $allowed, string $object_type). */
        return (bool) apply_filters('bivomedia/can_manage_folder_structure', $allowed, $object_type);
    }

    /** Core allows everything; Pro's permissions and locks answer through the filter. */
    public static function canManageFolder(int $folder_id): bool
    {
        /** @filter bivomedia/can_manage_folder Whether the current user may edit a folder. Params: (bool $allowed, int $folder_id). */
        return (bool) apply_filters('bivomedia/can_manage_folder', true, $folder_id);
    }

    /** The folder must exist, hold that type, and be editable by the user. */
    public static function canFileInto(int $folder_id, string $object_type): bool
    {
        if ($folder_id <= 0) {
            return false;
        }

        $folder = (new FolderModel())->getFolder($folder_id);

        return $folder && $folder->object_type === $object_type && self::canManageFolder($folder_id);
    }

    /** File a new upload or post; it is in no folder yet, so nothing is logged. */
    public function fileNewItem(int $object_id, int $folder_id, string $object_type): bool
    {
        if (!self::canFileInto($folder_id, $object_type)) {
            return false;
        }

        if ((new FolderItemModel())->addItem($folder_id, $object_id, $object_type) === null) {
            return false;
        }

        self::clearCache($object_type);

        /** @action bivomedia/media_added Fires after an item is added to a folder. Params: (int $folder_id, int $object_id). */
        do_action('bivomedia/media_added', $folder_id, $object_id);

        return true;
    }

    /**
     * Move items into a folder, or out of every folder with $folder_id 0.
     * Items the user may not move are skipped. Logged for undo.
     *
     * @param  int[] $object_ids
     * @return array Result; on success moved, skipped and operationId.
     */
    public function assignItems(array $object_ids, int $folder_id, string $object_type): array
    {
        // A scoped user may not be allowed to move items into Uncategorized.
        if ($folder_id === 0 && !self::canManageFolder(0)) {
            return Result::fail(__('You do not have permission to move these items out of their folders.', 'bivomedia'), 403);
        }

        if ($folder_id > 0) {
            if (!self::canManageFolder($folder_id)) {
                return Result::fail(__('You do not have permission to edit this folder.', 'bivomedia'), 403);
            }

            // The route is reachable directly; a type mismatch hides the item.
            $folder = $this->model->getFolder($folder_id);
            if (!$folder) {
                return Result::fail(__('Folder not found.', 'bivomedia'), 404);
            }
            if ($folder->object_type !== $object_type) {
                return Result::fail(__('That folder belongs to a different content type.', 'bivomedia'));
            }
        }

        if (!$object_ids) {
            return Result::fail(__('No media items specified.', 'bivomedia'));
        }

        $itemModel = new FolderItemModel();
        $requested = count($object_ids);

        // Read before moveMany() clears it; this is the undo data.
        $previous = $itemModel->getObjectFoldersBulk($object_ids, $object_type);

        // The route takes any ids; skip other types and items the user can't edit.
        _prime_post_caches($object_ids, false, false);
        $post_type = PostTypeSupport::postTypeFor($object_type);
        $object_ids = array_values(array_filter(
            $object_ids,
            static fn(int $id) => get_post_type($id) === $post_type && current_user_can('edit_post', $id)
        ));

        // Leaving a folder edits it too, so source folders get the same check.
        // An unfiled item leaves Uncategorized, checked as folder 0.
        $source_folder_ids = [];
        foreach ($object_ids as $object_id) {
            if (empty($previous[$object_id])) {
                $source_folder_ids[0] = true;
            }
            foreach ($previous[$object_id] ?? [] as $folder) {
                $source_folder_ids[(int) $folder->folder_id] = true;
            }
        }
        $locked = [];
        foreach (array_keys($source_folder_ids) as $source_id) {
            if (!self::canManageFolder($source_id)) {
                $locked[$source_id] = true;
            }
        }
        if ($locked) {
            $object_ids = array_values(array_filter(
                $object_ids,
                static function (int $id) use ($previous, $locked) {
                    if (empty($previous[$id])) {
                        return !isset($locked[0]);
                    }
                    foreach ($previous[$id] as $folder) {
                        if (isset($locked[(int) $folder->folder_id])) {
                            return false;
                        }
                    }
                    return true;
                }
            ));
        }

        if (!$object_ids) {
            return Result::fail(__('You do not have permission to move these items.', 'bivomedia'), 403);
        }

        if (!$itemModel->moveMany($object_ids, $folder_id, $object_type)) {
            return Result::fail(__('Could not move the selected items.', 'bivomedia'), 500);
        }

        $undo = [];

        foreach ($object_ids as $object_id) {
            $was = array_map(
                static fn($folder) => (int) $folder->folder_id,
                $previous[$object_id] ?? []
            );
            $undo[] = [$object_id, $was];

            foreach ($was as $old_folder_id) {
                /** @action bivomedia/media_removed Fires after an item is removed from a folder. Params: (int $folder_id, int $object_id). */
                do_action('bivomedia/media_removed', $old_folder_id, $object_id);
            }

            if ($folder_id > 0) {
                /** @action bivomedia/media_added Fires after an item is added to a folder. Params: (int $folder_id, int $object_id). */
                do_action('bivomedia/media_added', $folder_id, $object_id);
            }
        }

        $log_id = $undo
            ? (new OperationLog())->record(OperationLog::FOLDER_MOVE, $undo, [
                'object_type' => $object_type,
                // The payload only records where items came from.
                'context'     => ['folder_id' => $folder_id],
            ])
            : 0;

        self::clearCache($object_type);

        /** @action bivomedia/media_assigned Fires after media items are assigned to a folder. Params: (int[] $object_ids, int $folder_id). */
        do_action('bivomedia/media_assigned', $object_ids, $folder_id);

        return Result::ok([
            'moved'       => count($object_ids),
            'skipped'     => $requested - count($object_ids),
            'operationId' => $log_id,
        ]);
    }

    /** $user_id lets a gallery check its post's author instead of the current user. */
    public static function canViewFolder(int $folder_id, int $user_id = 0): bool
    {
        /** @filter bivomedia/can_view_folder Whether a user may browse a folder's contents; the current user unless $user_id is given. Params: (bool $allowed, int $folder_id, int $user_id = 0). */
        return (bool) apply_filters('bivomedia/can_view_folder', true, $folder_id, $user_id);
    }

    /** A right of its own on top of editing (Pro's Manage level). */
    public static function canDeleteFolder(int $folder_id): bool
    {
        /** @filter bivomedia/can_delete_folder Whether the current user may delete a folder they can edit. Params: (bool $allowed, int $folder_id). */
        return (bool) apply_filters('bivomedia/can_delete_folder', true, $folder_id);
    }

    /**
     * The name after bivomedia/folder_name, sanitized and capped like the input.
     *
     * @return string|null The usable name, or null when the filter emptied it.
     */
    private function filteredName(string $name, int $folder_id): ?string
    {
        /** @filter bivomedia/folder_name Filters the folder name before saving. Params: (string $name, int $folder_id). */
        $filtered = sanitize_text_field((string) apply_filters('bivomedia/folder_name', $name, $folder_id));

        if ($filtered === '') {
            return null;
        }

        return mb_substr($filtered, 0, 255);
    }

    /**
     * @return array|null A failure result, or null when the name is usable.
     */
    private function validateName(string $name): ?array
    {
        $name = sanitize_text_field($name);

        if ($name === '') {
            return Result::fail(__('Folder name is required.', 'bivomedia'));
        }

        if (mb_strlen($name) > 255) {
            return Result::fail(__('Folder name is too long.', 'bivomedia'));
        }

        return null;
    }
}
