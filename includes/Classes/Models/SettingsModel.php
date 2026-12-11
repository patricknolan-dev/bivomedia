<?php

namespace BivoMedia\Classes\Models;

if (!defined('ABSPATH')) exit;

use BivoMedia\Classes\Core\PostTypeSupport;

class SettingsModel
{
    /** get() memo for the request; null until first resolved. @var array<string, mixed>|null */
    private static ?array $resolved = null;

    /** Whether the option hooks that clear the memo are registered. */
    private static bool $watching_option = false;

    private const OPTION_KEY = 'bivomedia_settings';

    /** The only copy of each allow-list; both apps get them via their JS config. */
    public const SORT_OPTIONS = ['date', 'title', 'modified', 'filesize', 'mimetype'];
    public const TREE_VIEWS   = ['classic', 'compact', 'minimal'];

    private static array $defaults = [
        'enable_colors'        => true,
        'enable_tags'          => true,
        'enable_alt_text_view' => true,
        'enable_upload_folder' => true,
        'enable_modal_sidebar' => true,
        'enable_media_replace' => true,
        'enable_media_rename'  => true,
        'enable_smart_folders' => true,
        'enable_plugin_import' => true,
        'enable_json_export'   => true,
        'default_tree_view'    => 'classic',
        'gallery_layout'       => 'grid',
        'items_per_page'       => 40,
        'default_sort'         => 'date',
        'default_sort_order'   => 'desc',
        'folder_object_types'  => ['media', 'post', 'page'],
        'default_folder_media' => 0,
        'default_folder_post'  => 0,
        'default_folder_page'  => 0,
        // Keyed by post-type slug, since which CPTs exist is only known at runtime.
        'default_folder_custom' => [],
        // Off: uninstall keeps folders, tags and history unless asked otherwise.
        'clear_all_data'       => false,
    ];

    private static array $fields = [
        'enable_colors'        => 'bool',
        'enable_tags'          => 'bool',
        'enable_alt_text_view' => 'bool',
        'enable_upload_folder' => 'bool',
        'enable_modal_sidebar' => 'bool',
        'enable_media_replace' => 'bool',
        'enable_media_rename'  => 'bool',
        'enable_smart_folders' => 'bool',
        'enable_plugin_import' => 'bool',
        'enable_json_export'   => 'bool',
        'default_tree_view'    => 'string',
        'gallery_layout'       => 'string',
        'items_per_page'       => 'int',
        'default_sort'         => 'string',
        'default_sort_order'   => 'string',
        'folder_object_types'  => 'array',
        'default_folder_media' => 'int',
        'default_folder_post'  => 'int',
        'default_folder_page'  => 'int',
        'default_folder_custom' => 'int_map',
        'clear_all_data'       => 'bool',
    ];

    /** Field types, core plus extensions. */
    private static function getFields(): array
    {
        /** @filter bivomedia/settings_fields Filters the settings field definitions. Pro can add custom fields. */
        return apply_filters('bivomedia/settings_fields', self::$fields);
    }

    /**
     * Defaults before any extension adds to them.
     *
     * @return array<string, mixed>
     */
    public static function coreDefaults(): array
    {
        return self::$defaults;
    }

    /** Defaults, core plus extensions. */
    public static function getDefaults(): array
    {
        /** @filter bivomedia/settings_defaults Filters the default settings values. Pro can add defaults for custom fields. */
        return apply_filters('bivomedia/settings_defaults', self::$defaults);
    }

    /**
     * Every field name a request may set: anything with a type or a default,
     * so an extension that registers only one still gets its field saved.
     *
     * @return string[]
     */
    public static function getFieldNames(): array
    {
        return array_values(array_unique(array_merge(
            array_keys(self::getFields()),
            array_keys(self::getDefaults())
        )));
    }

    /** All settings, merged with defaults and cast, or a single key. */
    public static function get(?string $key = null)
    {
        if (self::$resolved === null) {
            self::$resolved = self::resolve();
        }

        return $key === null ? self::$resolved : (self::$resolved[$key] ?? null);
    }

    /** Hooked to the option's own actions, so a write from anywhere counts. */
    public static function clearCache(): void
    {
        self::$resolved = null;
    }

    /**
     * Merge, filter and cast once per request; list tables read it per row.
     *
     * @return array<string, mixed>
     */
    private static function resolve(): array
    {
        if (!self::$watching_option) {
            self::$watching_option = true;
            foreach (['add_option_', 'update_option_', 'delete_option_'] as $hook) {
                add_action($hook . self::OPTION_KEY, [self::class, 'clearCache']);
            }
        }

        $defaults = self::getDefaults();
        $fields   = self::getFields();
        $stored   = get_option(self::OPTION_KEY, []);

        if (!is_array($stored)) {
            $stored = [];
        }

        $settings = array_merge($defaults, $stored);

        foreach ($fields as $field => $type) {
            if (!isset($settings[$field])) {
                $settings[$field] = $defaults[$field] ?? null;
                continue;
            }

            $settings[$field] = match ($type) {
                'bool'   => (bool) $settings[$field],
                'int'    => (int) $settings[$field],
                'string' => (string) $settings[$field],
                'array'  => is_array($settings[$field]) ? array_values($settings[$field]) : [],
                // Slug-keyed map of ints; keys are preserved, unlike 'array'.
                'int_map' => is_array($settings[$field]) ? array_map('intval', $settings[$field]) : [],
                default  => $settings[$field],
            };
        }

        return $settings;
    }

    public static function save(array $data): array
    {
        $current = self::get();
        $fields  = self::getFields();
        $sanitized = [];

        // A field with a default but no registered type is saved as text.
        foreach (self::getDefaults() as $field => $default) {
            if (!isset($fields[$field])) {
                $fields[$field] = 'string';
            }
        }

        foreach ($fields as $field => $type) {
            if (!array_key_exists($field, $data)) {
                $sanitized[$field] = $current[$field] ?? null;
                continue;
            }

            $sanitized[$field] = match ($type) {
                'bool'   => filter_var($data[$field], FILTER_VALIDATE_BOOLEAN),
                'int'    => absint($data[$field]),
                'string' => sanitize_text_field($data[$field]),
                'array'  => is_array($data[$field]) ? array_map('sanitize_text_field', $data[$field]) : [],
                'int_map' => self::sanitizeIntMap($data[$field]),
                default  => sanitize_text_field($data[$field]),
            };
        }

        if (!in_array($sanitized['default_tree_view'] ?? '', self::TREE_VIEWS, true)) {
            $sanitized['default_tree_view'] = 'classic';
        }

        // Only types registered and eligible right now can be persisted.
        $sanitized['folder_object_types'] = array_values(array_intersect(
            $sanitized['folder_object_types'] ?? [],
            array_keys(PostTypeSupport::getSelectableObjectTypes())
        ));

        // Drop entries for types that are no longer selectable.
        $sanitized['default_folder_custom'] = array_intersect_key(
            $sanitized['default_folder_custom'] ?? [],
            PostTypeSupport::getEligibleCustomPostTypes()
        );

        if (!in_array($sanitized['gallery_layout'] ?? '', ['grid', 'masonry'], true)) {
            $sanitized['gallery_layout'] = 'grid';
        }

        // Older names for size and type, so a saved preference survives.
        $sort_aliases = ['meta_value_num' => 'filesize', 'post_mime_type' => 'mimetype'];
        $sort = $sanitized['default_sort'] ?? '';
        $sort = $sort_aliases[$sort] ?? $sort;

        if (!in_array($sort, self::SORT_OPTIONS, true)) {
            $sort = 'date';
        }

        $sanitized['default_sort'] = $sort;

        if (!in_array($sanitized['default_sort_order'] ?? '', ['asc', 'desc'], true)) {
            $sanitized['default_sort_order'] = 'desc';
        }

        if (isset($sanitized['items_per_page'])) {
            $sanitized['items_per_page'] = max(10, min(100, $sanitized['items_per_page']));
        }

        /** @filter bivomedia/settings_validate Allows Pro to validate/sanitize its own settings before saving. */
        $sanitized = apply_filters('bivomedia/settings_validate', $sanitized, $data);

        update_option(self::OPTION_KEY, $sanitized);

        return $sanitized;
    }

    /**
     * @param mixed $value Raw slug-keyed map of integers.
     * @return array
     */
    private static function sanitizeIntMap($value): array
    {
        if (!is_array($value)) {
            return [];
        }

        $map = [];
        foreach ($value as $key => $entry) {
            $slug = sanitize_key((string) $key);
            if ($slug === '') {
                continue;
            }
            $map[$slug] = absint($entry);
        }

        return $map;
    }

    public static function register(): void
    {
        add_action('bivomedia/folder_deleted', [self::class, 'forgetDefaultFolder']);
        // Settings are per site; switch_to_blog() and its restore both fire this.
        add_action('switch_blog', [self::class, 'clearCache']);
    }

    /**
     * A deleted folder must not stay anyone's default, or uploads would
     * silently stop being filed.
     *
     * @param int $folder_id The folder that was just deleted.
     */
    public static function forgetDefaultFolder(int $folder_id): void
    {
        $settings = self::get();
        $changed  = [];

        foreach (['default_folder_media', 'default_folder_post', 'default_folder_page'] as $key) {
            if ((int) ($settings[$key] ?? 0) === $folder_id) {
                $changed[$key] = 0;
            }
        }

        $custom = is_array($settings['default_folder_custom'] ?? null) ? $settings['default_folder_custom'] : [];
        $kept   = array_filter($custom, static fn($id) => (int) $id !== $folder_id);
        if (count($kept) !== count($custom)) {
            $changed['default_folder_custom'] = $kept;
        }

        if ($changed) {
            self::save($changed);
        }
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    public static function sortOptions(): array
    {
        $labels = [
            'date'     => __('Date', 'bivomedia'),
            'title'    => __('Name', 'bivomedia'),
            'modified' => __('Modified', 'bivomedia'),
            'filesize' => __('Size', 'bivomedia'),
            'mimetype' => __('Type', 'bivomedia'),
        ];

        return array_map(
            static fn(string $value) => ['value' => $value, 'label' => $labels[$value]],
            self::SORT_OPTIONS
        );
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    public static function treeViews(): array
    {
        $labels = [
            'classic' => __('Classic', 'bivomedia'),
            'compact' => __('Compact', 'bivomedia'),
            'minimal' => __('Minimal', 'bivomedia'),
        ];

        return array_map(
            static fn(string $value) => ['value' => $value, 'label' => $labels[$value]],
            self::TREE_VIEWS
        );
    }

    public static function reset(): array
    {
        delete_option(self::OPTION_KEY);

        return self::getDefaults();
    }
}
