<?php

namespace BivoMedia\Classes\Core;

if (!defined('ABSPATH')) exit;

use BivoMedia\Classes\Controllers\Rest\AltTextController;
use BivoMedia\Classes\Controllers\Rest\FolderController;
use BivoMedia\Classes\Controllers\Rest\MediaReplaceController;
use BivoMedia\Classes\Services\MediaCounts;

/**
 * Wires the Media Library integration into WordPress: the sidebar assets,
 * attachment query filters, membership lifecycle, attachment-editor
 * controls and the bivomedia/v1 REST routes.
 */
class MediaLibraryIntegration
{
    /** Shared by every collaborator, so the user's folder scope resolves once per request. */
    private MediaCounts $counts;

    public function register(): void
    {
        $this->counts = new MediaCounts();

        $sidebar   = new SidebarAssets($this->counts);
        $queries   = new AttachmentQueryFilters($this->counts);
        $lifecycle = new MediaLifecycle();
        $actions   = new AttachmentActions();

        add_action('admin_enqueue_scripts', [$sidebar, 'enqueueAssets']);
        add_action('admin_enqueue_scripts', [$sidebar, 'enqueuePostTypeSidebarAssets']);
        add_filter('ajax_query_attachments_args', [$queries, 'filterAttachmentQuery']);

        add_action('rest_api_init', [$this, 'registerRestRoutes']);
        add_action('add_attachment', [$lifecycle, 'onAttachmentUploaded']);
        add_action('delete_attachment', [$lifecycle, 'onObjectDeleted']);
        add_action('before_delete_post', [$lifecycle, 'onObjectDeleted']);
        // Not wp_trash_post: it fires before the status changes, so a failed
        // update would strip memberships from a post that stayed live.
        add_action('trashed_post', [$lifecycle, 'onObjectTrashed']);
        add_action('untrashed_post', [$lifecycle, 'onObjectUntrashed']);

        // Both memoise per-site answers.
        add_action('switch_blog', [$this->counts, 'forgetSiteState']);
        add_action('switch_blog', [$lifecycle, 'forgetSiteState']);

        add_filter('posts_where', [$queries, 'scopeAttachmentQuery'], 10, 2);
        add_filter('posts_where', [$queries, 'applyIdScopes'], 10, 2);

        add_action('admin_enqueue_scripts', [$sidebar, 'enqueueModalAssets'], 20);

        // The script follows the media modal, which wp_enqueue_media sets up
        // on every screen the attachment editor can render.
        add_filter('attachment_fields_to_edit', [$actions, 'addReplaceField'], 10, 2);
        add_action('wp_enqueue_media', [$actions, 'enqueueAttachmentActionAssets'], 20);
        // The classic edit screen only sets up the modal for types with
        // thumbnail support, which attachments lack.
        add_action('admin_enqueue_scripts', [$actions, 'enqueueAttachmentEditScreenAssets']);
    }

    /** Routes register in this order. */
    public function registerRestRoutes(): void
    {
        foreach ([MediaReplaceController::class, FolderController::class, AltTextController::class] as $controller) {
            (new $controller($this->counts))->registerRoutes();
        }
    }
}
