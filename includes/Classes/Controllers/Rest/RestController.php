<?php

namespace BivoMedia\Classes\Controllers\Rest;

if (!defined('ABSPATH')) exit;

use BivoMedia\Classes\Core\PostTypeSupport;
use BivoMedia\Classes\Models\FolderItemModel;
use BivoMedia\Classes\Services\FolderService;
use BivoMedia\Classes\Services\MediaCounts;
use BivoMedia\Classes\Helpers\Helper;

/**
 * Shared plumbing for the bivomedia/v1 routes: registration, request
 * parsing, the permission checks and the responses the sidebar reads.
 */
abstract class RestController
{
    /** Most objects one assign request may touch; the models chunk the SQL. ASSIGN_BATCH_SIZE (constants.js) must match. */
    protected const MAX_ASSIGN_IDS = 1000;

    protected MediaCounts $counts;

    public function __construct(MediaCounts $counts)
    {
        $this->counts = $counts;
    }

    /** Runs on rest_api_init. */
    abstract public function registerRoutes(): void;

    /**
     * Gated on the type's own edit_posts cap, which a CPT may rename.
     */
    public function assignmentPermission(\WP_REST_Request $request): bool
    {
        return PostTypeSupport::canUseFolders($this->requestObjectType($request));
    }

    protected function route(string $path, string $method, string $handler, callable $permission): void
    {
        register_rest_route(Helper::REST_NAMESPACE, $path, [
            'methods'             => $method,
            'callback'            => [$this, $handler],
            'permission_callback' => $permission,
        ]);
    }

    /** Defaults to media. */
    protected function requestObjectType(\WP_REST_Request $request): string
    {
        $object_type = $request->get_param('object_type');

        return is_string($object_type) && FolderItemModel::isValidType($object_type)
            ? $object_type
            : FolderItemModel::TYPE_MEDIA;
    }

    /**
     * Positive ids from an array or single-value parameter.
     *
     * @return int[]
     */
    protected function requestIds(\WP_REST_Request $request, string $param): array
    {
        $ids = $request->get_param($param);

        if ($ids === null) {
            return [];
        }

        $ids = array_map('absint', (array) $ids);

        return array_values(array_unique(array_filter($ids)));
    }

    /**
     * A 400 naming the first parameter sent with the wrong type, or null.
     * Absent parameters pass; handlers still check ranges and required ones.
     *
     * @param array<string, string> $rules Param => 'string', 'int' (a non-negative whole number) or 'ids' (one or a list of them).
     */
    protected function invalidParams(\WP_REST_Request $request, array $rules): ?\WP_REST_Response
    {
        foreach ($rules as $param => $type) {
            $value = $request->get_param($param);

            if ($value === null) {
                continue;
            }

            if ($type === 'string') {
                $valid = is_string($value);
            } elseif ($type === 'ids' && is_array($value)) {
                $valid = count(array_filter($value, [self::class, 'isWholeNumber'])) === count($value);
            } else {
                $valid = self::isWholeNumber($value);
            }

            if (!$valid) {
                /* translators: %s: request parameter name */
                return $this->error(sprintf(__('Invalid value for %s.', 'bivomedia'), $param));
            }
        }

        return null;
    }

    // Non-negative only: absint() would turn -5 into folder 5.
    private static function isWholeNumber($value): bool
    {
        return (is_int($value) && $value >= 0) || (is_string($value) && preg_match('/^\d+$/', $value));
    }

    /** Counted as sent, so an oversized list is refused before requestIds() walks it. */
    protected function tooManyIds(\WP_REST_Request $request, string $param, int $max): bool
    {
        return count((array) $request->get_param($param)) > $max;
    }

    protected function tooManyItems(int $max): \WP_REST_Response
    {
        return $this->error(sprintf(
            /* translators: %s: maximum number of items per request */
            __('Too many items in one request (maximum %s).', 'bivomedia'),
            number_format_i18n($max)
        ));
    }

    /**
     * The sidebar's refreshed state: its tree and counts, plus any extras.
     */
    protected function treeResponse(string $object_type, array $extra = []): \WP_REST_Response
    {
        $counts = $this->counts->countsFor($object_type);

        return new \WP_REST_Response(['success' => true] + $extra + [
            'folders'            => (new FolderService())->getFolderTree($object_type),
            'totalMedia'         => $counts['total'],
            'uncategorizedCount' => $counts['uncategorized'],
        ]);
    }

    protected function error(string $message, int $status = 400): \WP_REST_Response
    {
        return new \WP_REST_Response(['success' => false, 'message' => $message], $status);
    }

    /** A FolderService result as the refreshed tree, or its error. */
    protected function folderResponse(array $result, string $object_type): \WP_REST_Response
    {
        if (empty($result['success'])) {
            return $this->error($result['message'] ?? __('Request failed.', 'bivomedia'), $result['status'] ?? 400);
        }

        return $this->treeResponse($object_type, array_intersect_key($result, array_flip(['folder', 'undoable', 'historyNote'])));
    }
}
