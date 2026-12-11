<?php

namespace BivoMedia\Classes\Core;

if (!defined('ABSPATH')) exit;

use BivoMedia\Classes\Models\FolderItemModel;
use BivoMedia\Classes\Models\SettingsModel;

/**
 * Maps post types to object types ('media', 'post', 'page', or a CPT's slug)
 * and answers which can have folders. Anything reading registered post types
 * must run on or after `init`.
 */
class PostTypeSupport
{
    /** Object type names a custom post type may not claim. */
    private const RESERVED = ['media', 'post', 'page', 'attachment'];

    /**
     * CPTs eligible for folders, as slug => label; empty unless Pro adds some.
     * Each must be a registered type with an admin UI and not a reserved name.
     *
     * @return array
     */
    public static function getEligibleCustomPostTypes(): array
    {
        /** @filter bivomedia/folder_post_types Filters the custom post types offered folders, as slug => label. Empty unless Pro adds them. */
        $types = apply_filters('bivomedia/folder_post_types', []);

        if (!is_array($types)) {
            return [];
        }

        $eligible = [];

        foreach ($types as $name => $label) {
            $post_type = is_string($name) ? get_post_type_object($name) : null;

            if (!$post_type || !$post_type->show_ui || in_array($name, self::RESERVED, true)) {
                continue;
            }

            $eligible[$name] = (string) $label;
        }

        return $eligible;
    }

    /**
     * @return array Every object type that may be offered folders, as type => label.
     */
    public static function getSelectableObjectTypes(): array
    {
        return [
            FolderItemModel::TYPE_MEDIA => __('Media', 'bivomedia'),
            FolderItemModel::TYPE_POST  => __('Posts', 'bivomedia'),
            FolderItemModel::TYPE_PAGE  => __('Pages', 'bivomedia'),
        ] + self::getEligibleCustomPostTypes();
    }

    /**
     * @param string $post_type Post type slug.
     * @return string
     */
    public static function objectTypeFor(string $post_type): string
    {
        return $post_type === 'attachment' ? FolderItemModel::TYPE_MEDIA : $post_type;
    }

    /**
     * @param string $object_type Object type slug.
     * @return string
     */
    public static function postTypeFor(string $object_type): string
    {
        return $object_type === FolderItemModel::TYPE_MEDIA ? 'attachment' : $object_type;
    }

    /**
     * Switched on in "Use folders with".
     *
     * @param string $object_type Object type slug.
     * @return bool
     */
    public static function isEnabled(string $object_type): bool
    {
        $enabled = SettingsModel::get('folder_object_types');

        return is_array($enabled) && in_array($object_type, $enabled, true);
    }

    /**
     * @return array CPTs both eligible and switched on.
     */
    public static function getEnabledCustomPostTypes(): array
    {
        $enabled = SettingsModel::get('folder_object_types');

        if (!is_array($enabled)) {
            return [];
        }

        return array_intersect_key(self::getEligibleCustomPostTypes(), array_flip($enabled));
    }

    /**
     * @param string $object_type Object type slug.
     * @return string Plural label.
     */
    public static function labelFor(string $object_type): string
    {
        $labels = self::getSelectableObjectTypes();

        if (isset($labels[$object_type])) {
            return $labels[$object_type];
        }

        $post_type = get_post_type_object(self::postTypeFor($object_type));

        return $post_type ? ($post_type->labels->name ?? $post_type->label) : $object_type;
    }

    /**
     * E.g. "All Posts", from the type's own all_items label. Attachments'
     * is just "Media", so media has its own.
     */
    public static function allItemsLabelFor(string $object_type): string
    {
        if ($object_type === FolderItemModel::TYPE_MEDIA) {
            return __('All Media', 'bivomedia');
        }

        $post_type = get_post_type_object(self::postTypeFor($object_type));
        $label     = $post_type->labels->all_items ?? '';

        return $label !== '' ? (string) $label : self::labelFor($object_type);
    }

    /** Gates the workspace menu; type-specific checks use canUseFolders(). */
    public static function canUseAnyFolders(): bool
    {
        foreach (array_keys(self::getSelectableObjectTypes()) as $object_type) {
            if (self::canUseFolders($object_type)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Folders are on for the type and canEdit() allows the current user.
     *
     * @param string $object_type Object type slug.
     * @return bool
     */
    public static function canUseFolders(string $object_type): bool
    {
        return self::isEnabled($object_type) && self::canEdit($object_type);
    }

    /**
     * The user can edit the type (its own edit_posts cap, which a CPT may
     * rename) and no filter has switched folders off for them.
     *
     * @param string $object_type Object type slug.
     * @return bool
     */
    public static function canEdit(string $object_type): bool
    {
        if ($object_type === FolderItemModel::TYPE_MEDIA) {
            $allowed = current_user_can('upload_files');
        } else {
            $post_type = get_post_type_object(self::postTypeFor($object_type));
            $allowed   = $post_type ? current_user_can($post_type->cap->edit_posts) : false;
        }

        if (!$allowed) {
            return false;
        }

        /** @filter bivomedia/can_use_folders Whether the current user may use folders at all. Pro's access rules answer "No access" here. Params: (bool $allowed, string $object_type). */
        return (bool) apply_filters('bivomedia/can_use_folders', true, $object_type);
    }

    /**
     * CPTs share a slug-keyed map, since their set is only known at runtime.
     *
     * @param string $object_type Object type slug.
     * @return int
     */
    public static function defaultFolderFor(string $object_type): int
    {
        if (in_array($object_type, FolderItemModel::CORE_TYPES, true)) {
            return (int) SettingsModel::get('default_folder_' . $object_type);
        }

        $custom = SettingsModel::get('default_folder_custom');

        return is_array($custom) ? (int) ($custom[$object_type] ?? 0) : 0;
    }
}
