<?php

namespace BivoMedia\Classes\Core;

if (!defined('ABSPATH')) exit;

use BivoMedia\Classes\Models\FolderItemModel;
use BivoMedia\Classes\Models\SettingsModel;
use BivoMedia\Classes\Services\Migration\MigrationService;

/**
 * The actual JSON file download, reached through a signed admin-post link
 * (handed out by AdminAjaxHandler::migrationExportUrl()) rather than an AJAX
 * JSON response — the same two-step pattern Pro's FolderDownloadModule uses
 * for its ZIP export, for the same reason: a file download is a browser
 * navigation, not a fetch().
 */
class MigrationExportHandler
{
    public function register(): void
    {
        add_action('admin_post_bivomedia_export_folders', [$this, 'handleDownload']);
    }

    public function handleDownload(): void
    {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- The nonce is verified immediately below; this read builds the value it is checked against.
        $object_type = isset($_GET['object_type']) ? sanitize_text_field(wp_unslash($_GET['object_type'])) : 'media';
        $nonce = isset($_GET['_wpnonce']) ? sanitize_text_field(wp_unslash($_GET['_wpnonce'])) : '';
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        if (!wp_verify_nonce($nonce, 'bivomedia_export_folders_' . $object_type)) {
            wp_die(esc_html__('Security check failed.', 'bivomedia'));
        }

        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Permission denied.', 'bivomedia'), '', ['response' => 403]);
        }

        if (!SettingsModel::get('enable_json_export')) {
            wp_die(esc_html__('This feature is turned off.', 'bivomedia'), '', ['response' => 403]);
        }

        if (!FolderItemModel::isValidType($object_type)) {
            wp_die(esc_html__('Unknown content type.', 'bivomedia'), '', ['response' => 400]);
        }

        $result = (new MigrationService())->exportJson($object_type);

        if (empty($result['success'])) {
            wp_die(esc_html($result['message'] ?? __('Could not build the export.', 'bivomedia')), '', ['response' => (int) ($result['status'] ?? 500)]);
        }

        $filename = 'bivomedia-folders-' . $object_type . '-' . gmdate('Y-m-d') . '.json';

        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: no-cache, must-revalidate');
        header('X-Content-Type-Options: nosniff');

        echo wp_json_encode($result['export'], JSON_UNESCAPED_SLASHES);
        exit;
    }
}
