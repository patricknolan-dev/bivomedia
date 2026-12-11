<?php

namespace BivoMedia\Classes\Core;

if (!defined('ABSPATH')) exit;

use BivoMedia\Classes\Helpers\Helper;
use BivoMedia\Classes\Services\MediaReplaceService;

/**
 * Controls added to WordPress's own attachment editor (Replace File here,
 * Rename from Pro) and the script behind them.
 */
class AttachmentActions
{
    /**
     * Replace File control. `attachment_fields_to_edit` covers both the media
     * modal's details pane and the classic edit screen.
     *
     * @param  array    $fields
     * @param  \WP_Post $post
     * @return array
     */
    public function addReplaceField(array $fields, $post): array
    {
        if (!MediaReplaceService::isEnabled()) {
            return $fields;
        }

        if (!current_user_can('edit_post', $post->ID) || !current_user_can('upload_files')) {
            return $fields;
        }

        $id = (int) $post->ID;

        $html = sprintf(
            '<div class="bivomedia-replace" data-bivomedia-replace="%1$d">'
                . '<input type="file" id="bivomedia-replace-file-%1$d" aria-label="%2$s" />'
                . '<button type="button" class="button bivomedia-replace__button">%3$s</button>'
                . '<label class="bivomedia-replace__keep-name-label">'
                    . '<input type="checkbox" class="bivomedia-replace__keep-name" checked /> %4$s'
                . '</label>'
                . '<span class="bivomedia-replace__status" role="status"></span>'
            . '</div>',
            $id,
            esc_attr__('Replacement file', 'bivomedia'),
            esc_html__('Replace', 'bivomedia'),
            esc_html__('Keep the current file name where possible', 'bivomedia')
        );

        $fields['bivomedia_replace'] = [
            'label' => __('Replace File', 'bivomedia'),
            'input' => 'html',
            'html'  => $html,
            'helps' => __('Swaps the file but keeps this attachment, its folders, and everywhere it is used. The old file is kept so the replacement can be undone from History.', 'bivomedia'),
        ];

        return $fields;
    }

    /**
     * Script behind the Replace control. Other controls (Pro's Rename) reuse
     * its helpers from bivomedia/attachment_actions_enqueued.
     */
    public function enqueueAttachmentActionAssets(): void
    {
        if (wp_script_is('bivomedia-attachment-actions', 'enqueued')) {
            return;
        }

        if (!current_user_can('upload_files')) {
            return;
        }

        /** @filter bivomedia/attachment_actions Whether any attachment-editor control needs its script. Pro adds its own here. Params: (bool $needed). */
        if (!apply_filters('bivomedia/attachment_actions', MediaReplaceService::isEnabled())) {
            return;
        }

        if (!Assets::enqueueEntry('bivomedia-attachment-actions', 'src/media-library/attachment-actions.js')) {
            return;
        }

        wp_localize_script('bivomedia-attachment-actions', 'BivoMediaReplace', [
            'restUrl'       => rest_url(Helper::REST_NAMESPACE . '/'),
            'nonce'         => wp_create_nonce('wp_rest'),
            // A file over post_max_size never reaches PHP, so the browser checks.
            'maxUploadSize' => wp_max_upload_size(),
            // Built in PHP because it names the server's limit.
            'tooLarge'      => MediaReplaceService::tooLargeMessage(),
        ]);

        /** @action bivomedia/attachment_actions_enqueued Fires after the attachment-editor script is enqueued; controls that build on it depend on the bivomedia-attachment-actions handle. */
        do_action('bivomedia/attachment_actions_enqueued');
    }

    /** post.php for an attachment does not always fire wp_enqueue_media. */
    public function enqueueAttachmentEditScreenAssets(string $hook): void
    {
        if ($hook !== 'post.php' || get_post_type() !== 'attachment') {
            return;
        }

        $this->enqueueAttachmentActionAssets();
    }
}
