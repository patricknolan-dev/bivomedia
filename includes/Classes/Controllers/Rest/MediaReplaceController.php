<?php

namespace BivoMedia\Classes\Controllers\Rest;

if (!defined('ABSPATH')) exit;

use BivoMedia\Classes\Services\MediaReplaceService;

/**
 * Replace File: swap the file behind an attachment.
 */
class MediaReplaceController extends RestController
{
    public function registerRoutes(): void
    {
        if (MediaReplaceService::isEnabled()) {
            $this->route('/media/(?P<id>\d+)/replace', 'POST', 'handleReplaceMedia', function (\WP_REST_Request $request) {
                // Per-attachment rather than a blanket capability: replacing a
                // file is editing that post, and nothing else.
                return current_user_can('edit_post', (int) $request['id'])
                    && current_user_can('upload_files');
            });
        }
    }

    /**
     * Swap the file behind an attachment, keeping the attachment.
     */
    public function handleReplaceMedia(\WP_REST_Request $request): \WP_REST_Response
    {
        $attachment_id = (int) $request['id'];
        $files         = $request->get_file_params();

        if (empty($files['file'])) {
            return new \WP_REST_Response(
                ['success' => false, 'message' => __('Choose a file to upload.', 'bivomedia')],
                400
            );
        }

        // Absent means keep it: the fewest URLs change that way, which is the
        // safe default for a file already published.
        $keep_name = $request->get_param('keep_name') === null
            || filter_var($request->get_param('keep_name'), FILTER_VALIDATE_BOOLEAN);

        $result = (new MediaReplaceService())->replace($attachment_id, $files['file'], $keep_name);
        $status = empty($result['success']) ? (int) ($result['status'] ?? 400) : 200;
        unset($result['status']);

        return new \WP_REST_Response($result, $status);
    }
}
