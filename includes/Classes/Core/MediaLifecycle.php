<?php

namespace BivoMedia\Classes\Core;

if (!defined('ABSPATH')) exit;

use BivoMedia\Classes\Models\FolderModel;
use BivoMedia\Classes\Models\FolderItemModel;
use BivoMedia\Classes\Services\FolderService;
use BivoMedia\Classes\Services\MediaReplaceService;

/**
 * Folder memberships through an object's life: filed on upload, set aside on
 * trash, restored on untrash, removed on delete. Each step has a hook.
 */
class MediaLifecycle
{
    /** Postmeta holding what a trashed object belonged to until it is restored. */
    private const TRASHED_MEMBERSHIP_META = '_bivomedia_trashed_membership';

    /** objectTypeOf() memo: type => whether it can hold memberships. */
    private array $tracked_types = [];

    /** For switch_blog: tracked types depend on the site's settings and folders. */
    public function forgetSiteState(): void
    {
        $this->tracked_types = [];
    }

    /** File a new upload into the folder the sidebar's upload hook posted. */
    public function onAttachmentUploaded(int $attachment_id): void
    {
        $folder_id = 0;

        // Rides on core's upload request, which core nonce-checks. Front-end
        // forms fire add_attachment too, hence the capability check.
        // phpcs:disable WordPress.Security.NonceVerification
        if (isset($_POST['bivomedia_folder_id']) && PostTypeSupport::canUseFolders(FolderItemModel::TYPE_MEDIA)) {
            $folder_id = absint($_POST['bivomedia_folder_id']);
        }
        // phpcs:enable WordPress.Security.NonceVerification

        /** @filter bivomedia/upload_folder_id Folder a new upload is filed into; 0 leaves it unfiled. Pro's access rules redirect a scoped user's upload into a folder they can see. Params: (int $folder_id, int $attachment_id). */
        $folder_id = absint(apply_filters('bivomedia/upload_folder_id', $folder_id, $attachment_id));

        if (!(new FolderService())->fileNewItem($attachment_id, $folder_id, FolderItemModel::TYPE_MEDIA)) {
            return;
        }

        /** @action bivomedia/media_uploaded_to_folder Fires when a newly uploaded file is auto-assigned to a folder. */
        do_action('bivomedia/media_uploaded_to_folder', $folder_id, $attachment_id);
    }

    /**
     * Take a trashed object out of its folders (counts are of rows, not live
     * posts) but remember them for untrash.
     *
     * @param int $post_id Object being trashed.
     */
    public function onObjectTrashed(int $post_id): void
    {
        $object_type = $this->objectTypeOf($post_id);
        if ($object_type === null) {
            return;
        }

        $folders = array_map(
            static fn($folder) => (int) $folder->folder_id,
            (new FolderItemModel())->getObjectFoldersBulk([$post_id], $object_type)[$post_id] ?? []
        );
        /** @filter bivomedia/trashed_membership What to keep aside for a trashed object, handed back on bivomedia/membership_restored. Pro adds its tags. Params: (array $kept, int $post_id, string $object_type). */
        $kept = (array) apply_filters('bivomedia/trashed_membership', $folders ? ['folders' => $folders] : [], $post_id, $object_type);

        if (array_filter($kept)) {
            update_post_meta($post_id, self::TRASHED_MEMBERSHIP_META, $kept);
        }

        $this->removeMemberships($post_id, $object_type);
    }

    /**
     * Put a restored object back, skipping folders deleted in the meantime.
     *
     * @param int $post_id Object restored from the Trash.
     */
    public function onObjectUntrashed(int $post_id): void
    {
        $object_type = $this->objectTypeOf($post_id);
        if ($object_type === null) {
            return;
        }

        $kept = get_post_meta($post_id, self::TRASHED_MEMBERSHIP_META, true);
        delete_post_meta($post_id, self::TRASHED_MEMBERSHIP_META);

        if (!is_array($kept)) {
            return;
        }

        $folder_ids = array_map('intval', (array) ($kept['folders'] ?? []));
        $restored   = 0;

        if ($folder_ids) {
            $itemModel = new FolderItemModel();
            foreach (array_keys((new FolderModel())->getNames($folder_ids)) as $folder_id) {
                $restored += $itemModel->addItem($folder_id, $post_id, $object_type) !== null ? 1 : 0;
            }
        }

        /** @action bivomedia/membership_restored Fires when a trashed object is restored, with what bivomedia/trashed_membership kept aside. Params: (array $kept, int $post_id, string $object_type). */
        do_action('bivomedia/membership_restored', $kept, $post_id, $object_type);

        if ($restored) {
            FolderService::clearCacheLater($object_type);
        }
    }

    /**
     * @return string|null The object type, or null for types that never hold
     *                     folders or tags (revisions, menu items, ...).
     */
    private function objectTypeOf(int $post_id): ?string
    {
        $post_type = get_post_type($post_id);

        if (!$post_type || $post_type === 'revision') {
            return null;
        }

        $object_type = PostTypeSupport::objectTypeFor($post_type);

        if (!isset($this->tracked_types[$object_type])) {
            // A type switched off since may still have folders stored.
            $this->tracked_types[$object_type] =
                isset(PostTypeSupport::getSelectableObjectTypes()[$object_type])
                || in_array($object_type, (new FolderModel())->storedObjectTypes(), true);
        }

        return $this->tracked_types[$object_type] ? $object_type : null;
    }

    /**
     * delete_attachment and before_delete_post never both fire for one
     * object: wp_delete_post() hands attachments to wp_delete_attachment().
     *
     * @param int $post_id Object being removed.
     */
    public function onObjectDeleted(int $post_id): void
    {
        $object_type = $this->objectTypeOf($post_id);
        if ($object_type === null) {
            return;
        }

        $this->removeMemberships($post_id, $object_type);

        // Replace backups go too; trash keeps them for a later undo.
        if ($object_type === FolderItemModel::TYPE_MEDIA) {
            MediaReplaceService::deleteBackupsFor($post_id);
        }
    }

    /** The cache clear is deferred: a bulk trash or delete runs this per object. */
    private function removeMemberships(int $post_id, string $object_type): void
    {
        $removed = (new FolderItemModel())->removeObject($post_id, $object_type);
        /** @action bivomedia/object_memberships_removed Fires when an object leaves every folder because it was trashed or deleted. Pro removes its tags. Params: (int $post_id, string $object_type). */
        do_action('bivomedia/object_memberships_removed', $post_id, $object_type);

        if ($removed) {
            FolderService::clearCacheLater($object_type);
        }
    }
}
