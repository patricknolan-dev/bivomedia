<?php

namespace BivoMedia\Classes\Controllers\Rest;

if (!defined('ABSPATH')) exit;

use BivoMedia\Classes\Models\FolderModel;
use BivoMedia\Classes\Services\FolderService;

/**
 * Folder routes: the tree, folder CRUD, and filing items into a folder.
 */
class FolderController extends RestController
{
    /** Most folders one bulk delete may take; each is its own delete and log entry. */
    private const MAX_DELETE_FOLDERS = 200;

    public function registerRoutes(): void
    {
        $this->route('/assign-media', 'POST', 'handleAssignMedia', [$this, 'assignmentPermission']);

        // Gated on the tree the request names. FolderService also checks
        // update and delete against the folder's own type.
        $this->route('/folders', 'GET', 'handleGetFolders', [$this, 'assignmentPermission']);
        $this->route('/folders', 'POST', 'handleCreateFolder', [$this, 'assignmentPermission']);
        $this->route('/folders/(?P<id>\d+)', 'PUT', 'handleUpdateFolder', [$this, 'assignmentPermission']);
        $this->route('/folders/(?P<id>\d+)', 'DELETE', 'handleDeleteFolder', [$this, 'assignmentPermission']);
        $this->route('/folders/delete', 'POST', 'handleDeleteFolders', [$this, 'assignmentPermission']);
    }

    public function handleAssignMedia(\WP_REST_Request $request): \WP_REST_Response
    {
        if ($this->tooManyIds($request, 'object_ids', self::MAX_ASSIGN_IDS) || $this->tooManyIds($request, 'media_ids', self::MAX_ASSIGN_IDS)) {
            return $this->tooManyItems(self::MAX_ASSIGN_IDS);
        }

        $invalid = $this->invalidParams($request, ['folder_id' => 'int', 'object_ids' => 'ids', 'media_ids' => 'ids']);
        if ($invalid) {
            return $invalid;
        }

        // Not absint(): the sidebar spells "Uncategorized" as -1 and smart
        // views as lower negatives, and absint(-1) would file into folder 1.
        $folder_id   = (int) $request->get_param('folder_id');
        $object_type = $this->requestObjectType($request);

        if ($folder_id < 0) {
            return $this->error(__('Invalid folder ID.', 'bivomedia'));
        }

        // 'media_ids' is an older alias of 'object_ids'.
        $object_ids = $this->requestIds($request, 'object_ids') ?: $this->requestIds($request, 'media_ids');

        $result = (new FolderService())->assignItems($object_ids, $folder_id, $object_type);

        if (empty($result['success'])) {
            return $this->error($result['message'] ?? __('Could not move the selected items.', 'bivomedia'), $result['status'] ?? 400);
        }

        return $this->treeResponse($object_type, array_intersect_key($result, array_flip(['moved', 'skipped', 'operationId'])));
    }

    public function handleGetFolders(\WP_REST_Request $request): \WP_REST_Response
    {
        return $this->treeResponse($this->requestObjectType($request));
    }

    public function handleCreateFolder(\WP_REST_Request $request): \WP_REST_Response
    {
        $invalid = $this->invalidParams($request, ['name' => 'string', 'parent_id' => 'int', 'color' => 'string']);
        if ($invalid) {
            return $invalid;
        }

        $object_type = $this->requestObjectType($request);

        $result = (new FolderService())->createFolder(
            (string) $request->get_param('name'),
            absint($request->get_param('parent_id')),
            (string) ($request->get_param('color') ?? FolderModel::DEFAULT_COLOR),
            $object_type
        );

        return $this->folderResponse($result, $object_type);
    }

    public function handleUpdateFolder(\WP_REST_Request $request): \WP_REST_Response
    {
        $invalid = $this->invalidParams($request, ['name' => 'string', 'parent_id' => 'int', 'color' => 'string']);
        if ($invalid) {
            return $invalid;
        }

        $id = absint($request->get_param('id'));

        if (!$id) {
            return $this->error(__('Invalid folder ID.', 'bivomedia'));
        }

        $result = (new FolderService())->updateFolder($id, [
            'name'      => $request->get_param('name'),
            'parent_id' => $request->get_param('parent_id'),
            'color'     => $request->get_param('color'),
        ]);

        // The folder's own tree, not the request's claim.
        $object_type = isset($result['folder']) ? (string) $result['folder']->object_type : $this->requestObjectType($request);

        return $this->folderResponse($result, $object_type);
    }

    /**
     * Delete several folders with one rebuilt tree in the response. Each still
     * gets its own checks and undo entry.
     */
    public function handleDeleteFolders(\WP_REST_Request $request): \WP_REST_Response
    {
        if ($this->tooManyIds($request, 'ids', self::MAX_DELETE_FOLDERS)) {
            return $this->tooManyItems(self::MAX_DELETE_FOLDERS);
        }

        $invalid = $this->invalidParams($request, ['ids' => 'ids']);
        if ($invalid) {
            return $invalid;
        }

        $ids = $this->requestIds($request, 'ids');

        if (!$ids) {
            return $this->error(__('No folders specified.', 'bivomedia'));
        }

        $service = new FolderService();
        $deleted = 0;
        $failed  = 0;
        $reason  = '';
        $status  = 400;
        $no_undo = 0;

        foreach ($ids as $id) {
            $result = $service->deleteFolder($id);

            if (!empty($result['success'])) {
                $deleted++;
                $no_undo += empty($result['undoable']) ? 1 : 0;
                continue;
            }

            if ($reason === '') {
                $reason = (string) ($result['message'] ?? '');
                $status = (int) ($result['status'] ?? 400);
            }
            $failed++;
        }

        // Nothing deleted: fail with the first refusal, like the single delete.
        if ($deleted === 0) {
            return $this->error($reason !== '' ? $reason : __('Could not delete the selected folders.', 'bivomedia'), $status);
        }

        $extra = [
            'deleted' => $deleted,
            'failed'  => $failed,
            'message' => $reason,
        ];

        if ($no_undo) {
            $extra['historyNote'] = sprintf(
                /* translators: %d: number of deleted folders that History cannot restore. */
                _n('%d of them cannot be undone from History.', '%d of them cannot be undone from History.', $no_undo, 'bivomedia'),
                $no_undo
            );
        }

        return $this->treeResponse($this->requestObjectType($request), $extra);
    }

    public function handleDeleteFolder(\WP_REST_Request $request): \WP_REST_Response
    {
        $id = absint($request->get_param('id'));

        if (!$id) {
            return $this->error(__('Invalid folder ID.', 'bivomedia'));
        }

        $result = (new FolderService())->deleteFolder($id);

        return $this->folderResponse($result, $result['object_type'] ?? $this->requestObjectType($request));
    }
}
