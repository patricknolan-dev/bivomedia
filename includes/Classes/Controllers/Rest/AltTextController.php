<?php

namespace BivoMedia\Classes\Controllers\Rest;

if (!defined('ABSPATH')) exit;

use BivoMedia\Classes\Models\SettingsModel;
use BivoMedia\Classes\Services\AltTextService;

/**
 * The sidebar's Missing Alt Text view: the list and the batch save.
 */
class AltTextController extends RestController
{
    public function registerRoutes(): void
    {
        // Off means off: the sidebar hides the view, and the endpoints behind
        // it close too (per-attachment edit rights are checked in the service).
        $alt_text_permission = fn () => SettingsModel::get('enable_alt_text_view') && current_user_can('upload_files');

        $this->route('/alt-text/missing', 'GET', 'handleGetMissingAltText', $alt_text_permission);
        $this->route('/alt-text/count', 'GET', 'handleGetMissingAltTextCount', $alt_text_permission);
        $this->route('/alt-text', 'POST', 'handleSaveAltText', $alt_text_permission);
    }

    public function handleGetMissingAltText(\WP_REST_Request $request): \WP_REST_Response
    {
        $invalid = $this->invalidParams($request, ['page' => 'int', 'per_page' => 'int']);
        if ($invalid) {
            return $invalid;
        }

        $page = (new AltTextService())->missing(
            absint($request->get_param('page') ?: 1),
            absint($request->get_param('per_page') ?: 20)
        );

        return new \WP_REST_Response(['success' => true] + $page);
    }

    /** The view's badge after uploads, deletes and edits made outside the view. */
    public function handleGetMissingAltTextCount(): \WP_REST_Response
    {
        return new \WP_REST_Response([
            'success'      => true,
            'missingCount' => (new AltTextService())->missingCount(),
        ]);
    }

    public function handleSaveAltText(\WP_REST_Request $request): \WP_REST_Response
    {
        $items = $request->get_param('items');

        if (!is_array($items) || empty($items)) {
            return $this->error(__('No items provided.', 'bivomedia'));
        }

        if (count($items) > AltTextService::MAX_BATCH) {
            return $this->tooManyItems(AltTextService::MAX_BATCH);
        }

        $service = new AltTextService();

        return new \WP_REST_Response([
            'success'      => true,
            'updated'      => $service->save($items),
            'missingCount' => $service->missingCount(),
        ]);
    }
}
