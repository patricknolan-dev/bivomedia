<?php

namespace BivoMedia\Classes\Controllers;

if (!defined('ABSPATH')) exit;

use BivoMedia\Classes\Core\PostTypeSupport;
use BivoMedia\Classes\Helpers\Helper;
use BivoMedia\Classes\Models\FolderItemModel;
use BivoMedia\Classes\Models\FolderModel;
use BivoMedia\Classes\Models\SettingsModel;
use BivoMedia\Classes\Services\DashboardStats;
use BivoMedia\Classes\Services\FolderService;
use BivoMedia\Classes\Services\GalleryService;
use BivoMedia\Classes\Services\Migration\ConflictResolver;
use BivoMedia\Classes\Services\Migration\MigrationService;
use BivoMedia\Classes\Services\OperationLog;

class AdminAjaxHandler
{
    // Built lazily: this class loads on every request, the services only on AJAX.
    private ?FolderService $folderService = null;
    private ?GalleryService $galleryService = null;
    private ?MigrationService $migrationService = null;

    private function folders(): FolderService
    {
        return $this->folderService ??= new FolderService();
    }

    private function gallery(): GalleryService
    {
        return $this->galleryService ??= new GalleryService();
    }

    private function migration(): MigrationService
    {
        return $this->migrationService ??= new MigrationService();
    }

    public function register(): void
    {
        add_action('wp_ajax_bivomedia_admin_ajax', [$this, 'handleRequest']);
    }

    public function handleRequest(): void
    {
        // verifyNonce() exits on failure. PHPCS can't see that, hence the
        // phpcs:ignore notes in the routes.
        Helper::verifyNonce();
        Helper::verifyCapability();

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified by Helper::verifyNonce() above.
        $route = isset($_REQUEST['route']) ? sanitize_text_field(wp_unslash($_REQUEST['route'])) : '';

        /** @filter bivomedia/ajax_routes Filters the AJAX route map. Add custom routes as 'route_name' => callable. */
        $routes = apply_filters('bivomedia/ajax_routes', [
            // Folder routes
            'get_folders'    => [$this, 'getFolders'],

            // Gallery routes
            'gallery_preview' => [$this, 'galleryPreview'],

            // General routes
            'get_stats'      => [$this, 'getStats'],
            'save_settings'   => [$this, 'saveSettings'],
            'get_settings'    => [$this, 'getSettings'],
            'reset_settings'  => [$this, 'resetSettings'],

            // Operation log
            'get_operations'    => [$this, 'getOperations'],
            'operation_conflicts' => [$this, 'operationConflicts'],
            'revert_operation'  => [$this, 'revertOperation'],
            'clear_operations'  => [$this, 'clearOperations'],

            // Migration (import from other plugins / JSON backup)
            'migration_detect'     => [$this, 'migrationDetect'],
            'migration_preview'    => [$this, 'migrationPreview'],
            'migration_run'        => [$this, 'migrationRun'],
            'migration_export_url' => [$this, 'migrationExportUrl'],
        ]);

        if (!isset($routes[$route]) || !is_callable($routes[$route])) {
            // Unanswered pro_* route: Pro is inactive. The UI shows an upgrade prompt on this code.
            if (str_starts_with($route, 'pro_')) {
                wp_send_json_error([
                    'message' => __('This feature requires BivoMedia Pro.', 'bivomedia'),
                    'code'    => 'pro_required',
                ], 403);
            }

            wp_send_json_error(['message' => __('Invalid route.', 'bivomedia')], 400);
        }

        call_user_func($routes[$route]);
    }

    // ── Folder routes ─────────────────────────────────

    /**
     * Every folder tree the admin app needs, by type. `folders` is the Media
     * tree, for callers that only mean Media.
     */
    private function getFolders(): void
    {
        $types = array_keys(PostTypeSupport::getSelectableObjectTypes());

        // A switched-off CPT still has folders.
        $stored = (new FolderModel())->storedObjectTypes();

        $by_type = [];
        // Non-admins see only types they can edit, as in the sidebars and REST.
        $sees_all = current_user_can('manage_options');

        foreach (array_unique(array_merge($types, $stored)) as $object_type) {
            if (!$sees_all && !PostTypeSupport::canEdit($object_type)) {
                continue;
            }
            $by_type[$object_type] = $this->folders()->getFolderTree($object_type);
        }

        wp_send_json_success([
            'foldersByType' => $by_type,
            'folders'       => $by_type[FolderItemModel::TYPE_MEDIA] ?? [],
        ]);
    }

    // ── Gallery routes ────────────────────────────────

    private function galleryPreview(): void
    {
        // Nonce verified in handleRequest().
        // phpcs:disable WordPress.Security.NonceVerification.Missing
        $folder_id = absint($_POST['folder_id'] ?? 0);
        $size      = isset($_POST['size']) ? sanitize_text_field(wp_unslash($_POST['size'])) : 'medium';
        $orderby   = isset($_POST['orderby']) ? sanitize_text_field(wp_unslash($_POST['orderby'])) : 'date';
        $order     = isset($_POST['order']) ? sanitize_text_field(wp_unslash($_POST['order'])) : 'DESC';
        $limit     = intval($_POST['limit'] ?? -1);
        $filters   = (isset($_POST['filters']) ? sanitize_text_field(wp_unslash($_POST['filters'])) : 'yes') !== 'no';
        // phpcs:enable WordPress.Security.NonceVerification.Missing

        if (!$folder_id) {
            wp_send_json_error(['message' => __('Folder ID is required.', 'bivomedia')], 400);
        }

        if (!FolderService::canViewFolder($folder_id)) {
            wp_send_json_error(['message' => __('You do not have permission to view this folder.', 'bivomedia')], 403);
        }

        // Same path the frontend renders through, so the preview stays honest.
        $items = $this->gallery()->getGalleryItems($folder_id, [
            'size'      => $size,
            'orderby'   => $orderby,
            'order'     => $order,
            'limit'     => $limit,
            'with_tags' => $filters,
        ]);

        wp_send_json_success([
            'items'       => $items,
            'folder_id'   => $folder_id,
            'filters'     => $filters ? $this->gallery()->buildFilters($items) : [],
            'tagsEnabled' => $this->gallery()->tagsEnabled(),
        ]);
    }

    // ── Operation log ─────────────────────────────────

    /**
     * Recent operations, newest first. Needs manage_options because the log
     * spans every user's operations.
     */
    private function getOperations(): void
    {
        Helper::verifyCapability('manage_options');

        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Verified by Helper::verifyNonce() in handleRequest().
        $args = $this->operationFilterArgs() + [
            'limit'  => isset($_REQUEST['limit']) ? absint($_REQUEST['limit']) : 50,
            'offset' => isset($_REQUEST['offset']) ? absint($_REQUEST['offset']) : 0,
        ];
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        wp_send_json_success((new OperationLog())->listForHistory($args));
    }

    /**
     * Newer operations an undo would also reverse, for the confirmation.
     */
    private function operationConflicts(): void
    {
        Helper::verifyCapability('manage_options');

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified by Helper::verifyNonce() in handleRequest().
        $id = isset($_REQUEST['id']) ? absint($_REQUEST['id']) : 0;

        if (!$id) {
            wp_send_json_error(['message' => __('No operation specified.', 'bivomedia')], 400);
        }

        wp_send_json_success(['later' => (new OperationLog())->laterConflicts($id)]);
    }

    private function revertOperation(): void
    {
        Helper::verifyCapability('manage_options');

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified by Helper::verifyNonce() in handleRequest().
        $id = isset($_REQUEST['id']) ? absint($_REQUEST['id']) : 0;

        if (!$id) {
            wp_send_json_error(['message' => __('No operation specified.', 'bivomedia')], 400);
        }

        $result = (new OperationLog())->revert($id);

        if (empty($result['success'])) {
            wp_send_json_error(['message' => $result['message'] ?? __('Could not undo that operation.', 'bivomedia')], (int) ($result['status'] ?? 400));
        }

        wp_send_json_success($result);
    }

    /**
     * Empty the log, or the filtered part of it.
     */
    private function clearOperations(): void
    {
        Helper::verifyCapability('manage_options');

        $removed = (new OperationLog())->clear($this->operationFilterArgs());

        wp_send_json_success(['removed' => $removed]);
    }

    /**
     * History's filters, shared by list and clear so both hit the same rows.
     *
     * @return array{operation?: string, status?: string}
     */
    private function operationFilterArgs(): array
    {
        $args = [];

        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Verified by Helper::verifyNonce() in handleRequest().
        foreach (['operation', 'status'] as $key) {
            if (!empty($_REQUEST[$key])) {
                $args[$key] = sanitize_key(wp_unslash($_REQUEST[$key]));
            }
        }
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        return $args;
    }

    private function getStats(): void
    {
        wp_send_json_success(DashboardStats::collect());
    }

    private function saveSettings(): void
    {
        Helper::verifyCapability('manage_options');

        $data = [];

        // From the model, so Pro's fields are included.
        $fields = SettingsModel::getFieldNames();

        // Nonce verified in handleRequest().
        // phpcs:disable WordPress.Security.NonceVerification.Missing
        foreach ($fields as $field) {
            if (!isset($_POST[$field])) {
                continue;
            }

            // save() still casts and clamps. Array fields keep their slug keys.
            $data[$field] = is_array($_POST[$field])
                ? array_map('sanitize_text_field', wp_unslash($_POST[$field]))
                : sanitize_text_field(wp_unslash($_POST[$field]));
        }
        // phpcs:enable WordPress.Security.NonceVerification.Missing

        $settings = SettingsModel::save($data);

        /** @action bivomedia/settings_saved Fires after settings are saved. Param: (array $settings). */
        do_action('bivomedia/settings_saved', $settings);

        wp_send_json_success(['settings' => $settings]);
    }

    /**
     * Open to upload_files for the core fields the Dashboard and preview read.
     * Extension fields (an API key, say) are for administrators only.
     */
    private function getSettings(): void
    {
        $settings = SettingsModel::get();

        if (!current_user_can('manage_options')) {
            $settings = array_intersect_key($settings, SettingsModel::coreDefaults());
        }

        wp_send_json_success(['settings' => $settings]);
    }

    private function resetSettings(): void
    {
        Helper::verifyCapability('manage_options');

        $settings = SettingsModel::reset();

        /** @action bivomedia/settings_reset Fires after settings are reset to defaults. Param: (array $settings). */
        do_action('bivomedia/settings_reset', $settings);

        wp_send_json_success([
            'settings' => $settings,
            'message'  => __('Settings reset to defaults.', 'bivomedia'),
        ]);
    }

    // ── Migration ──────────────────────────────────────

    private function migrationDetect(): void
    {
        Helper::verifyCapability('manage_options');

        if (!SettingsModel::get('enable_plugin_import')) {
            wp_send_json_error(['message' => __('This feature is turned off.', 'bivomedia')], 403);
        }

        wp_send_json_success(['adapters' => $this->migration()->detect()]);
    }

    private function migrationPreview(): void
    {
        Helper::verifyCapability('manage_options');

        // Nonce verified in handleRequest().
        // phpcs:disable WordPress.Security.NonceVerification.Missing
        $source = isset($_POST['source']) ? sanitize_key(wp_unslash($_POST['source'])) : '';
        $object_type = isset($_POST['object_type']) ? sanitize_text_field(wp_unslash($_POST['object_type'])) : 'media';
        // phpcs:enable WordPress.Security.NonceVerification.Missing

        if (!FolderItemModel::isValidType($object_type) || !FolderService::canManageStructure($object_type)) {
            wp_send_json_error(['message' => __('You do not have permission to import folders here.', 'bivomedia')], 403);
        }

        if ($source === 'json') {
            if (!SettingsModel::get('enable_json_export')) {
                wp_send_json_error(['message' => __('This feature is turned off.', 'bivomedia')], 403);
            }
            // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Verified in handleRequest(); $_FILES carries the upload itself, validated and sanitized field-by-field inside MigrationService::validateJsonUpload().
            $result = $this->migration()->previewJsonImport($_FILES['file'] ?? null, $object_type);
        } else {
            if (!SettingsModel::get('enable_plugin_import')) {
                wp_send_json_error(['message' => __('This feature is turned off.', 'bivomedia')], 403);
            }
            $result = $this->migration()->previewPluginImport($source, $object_type);
        }

        if (empty($result['success'])) {
            wp_send_json_error(['message' => $result['message'] ?? __('Could not preview that import.', 'bivomedia')], (int) ($result['status'] ?? 400));
        }

        wp_send_json_success($result);
    }

    private function migrationRun(): void
    {
        Helper::verifyCapability('manage_options');

        // Nonce verified in handleRequest(); every value is sanitized on read.
        // phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        $object_type = isset($_POST['object_type']) ? sanitize_text_field(wp_unslash($_POST['object_type'])) : 'media';
        $policy = isset($_POST['policy']) ? sanitize_key(wp_unslash($_POST['policy'])) : ConflictResolver::POLICY_SKIP;

        $manual = [];
        if (isset($_POST['resolutions']) && is_array($_POST['resolutions'])) {
            foreach (wp_unslash($_POST['resolutions']) as $ref => $choice) {
                $manual[sanitize_text_field($ref)] = sanitize_key($choice);
            }
        }
        // phpcs:enable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

        $result = $this->migration()->run($policy, $manual, $object_type);

        if (empty($result['success'])) {
            wp_send_json_error(['message' => $result['message'] ?? __('Could not run that import.', 'bivomedia')], (int) ($result['status'] ?? 400));
        }

        wp_send_json_success($result);
    }

    /**
     * A signed admin-post URL for the JSON export, since a file download
     * doesn't fit an AJAX JSON response.
     */
    private function migrationExportUrl(): void
    {
        Helper::verifyCapability('manage_options');

        if (!SettingsModel::get('enable_json_export')) {
            wp_send_json_error(['message' => __('This feature is turned off.', 'bivomedia')], 403);
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in handleRequest(); see the note there.
        $object_type = isset($_POST['object_type']) ? sanitize_text_field(wp_unslash($_POST['object_type'])) : 'media';

        if (!FolderItemModel::isValidType($object_type)) {
            wp_send_json_error(['message' => __('Unknown content type.', 'bivomedia')], 400);
        }

        $url = admin_url('admin-post.php?' . http_build_query([
            'action'      => 'bivomedia_export_folders',
            'object_type' => $object_type,
            '_wpnonce'    => wp_create_nonce('bivomedia_export_folders_' . $object_type),
        ]));

        wp_send_json_success(['url' => $url]);
    }
}
