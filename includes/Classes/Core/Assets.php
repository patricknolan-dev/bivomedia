<?php

namespace BivoMedia\Classes\Core;

use BivoMedia\Classes\Services\TransStrings;

if (!defined('ABSPATH')) exit;

/**
 * Loads Vite bundles from the manifest, or from the dev server (DevServer,
 * not shipped) while BIVOMEDIA_DEV is on. Every screen enqueues through here.
 */
class Assets
{
    /** Script data flag that marks a handle for the module-type rewrite. */
    private const MODULE_FLAG = 'bivomedia_module';

    /** @var array<string, mixed>|null */
    private static ?array $manifest = null;

    /** @var array<string, true> Plugins whose strings this page already has. */
    private static array $stringsAdded = [];

    public function register(): void
    {
        // Not a string replace on the tag: without html5 script support it
        // already has type='text/javascript', which beats a second type.
        add_filter('wp_script_attributes', [$this, 'addModuleType']);
    }

    /** Always false in a release, where DevServer does not exist. */
    public static function isDev(): bool
    {
        return class_exists(DevServer::class) && DevServer::isActive();
    }

    /** Built file for a manifest entry, relative to assets/, or '' if unknown. */
    public static function manifestFile(string $entry): string
    {
        return self::manifest()[$entry]['file'] ?? '';
    }

    /** Print a registered script's tag with type="module". */
    public static function markModule(string $handle): void
    {
        wp_script_add_data($handle, self::MODULE_FLAG, true);
    }

    /**
     * @param  string   $handle Script handle.
     * @param  string   $src    Manifest key, e.g. src/media-library/main.js.
     * @param  string[] $deps
     * @return bool     Whether anything was enqueued.
     */
    public static function enqueueEntry(string $handle, string $src, array $deps = []): bool
    {
        if (self::isDev()) {
            DevServer::enqueueEntry($handle, $src, $deps);
            self::addStrings($handle, 'bivomedia', [TransStrings::class, 'getStrings']);

            return true;
        }

        $manifest = self::manifest();
        $entry    = $manifest[$src] ?? null;

        if (!$entry) {
            return false;
        }

        self::enqueueEntryStyles($manifest, $entry);

        wp_enqueue_script($handle, BIVOMEDIA_PLUGIN_URL . 'assets/' . $entry['file'], $deps, BIVOMEDIA_VERSION, true);
        self::markModule($handle);
        self::addStrings($handle, 'bivomedia', [TransStrings::class, 'getStrings']);

        return true;
    }

    /**
     * Merge a plugin's TransStrings map into window.BivoMediaI18n once per
     * page. Modules run after every classic script, so one copy serves all.
     *
     * @param callable(): array<string, string> $strings
     */
    public static function addStrings(string $handle, string $key, callable $strings): void
    {
        if (isset(self::$stringsAdded[$key])) {
            return;
        }

        self::$stringsAdded[$key] = true;

        wp_add_inline_script(
            $handle,
            'window.BivoMediaI18n = Object.assign(window.BivoMediaI18n || {}, ' . wp_json_encode($strings()) . ');',
            'before'
        );
    }

    /**
     * @param array<string, mixed> $attributes wp_get_script_tag() attributes; 'id' is "{handle}-js".
     * @return array<string, mixed>
     */
    public function addModuleType(array $attributes): array
    {
        $id = (string) ($attributes['id'] ?? '');

        if (!str_ends_with($id, '-js')) {
            return $attributes;
        }

        $handle = substr($id, 0, -3);

        if (!wp_scripts()->get_data($handle, self::MODULE_FLAG)) {
            return $attributes;
        }

        $attributes['type'] = 'module';

        return $attributes;
    }

    /**
     * Enqueue an entry's stylesheets, including its shared chunks' CSS. The
     * handle comes from the file so a shared chunk loads once, and ?ver matches
     * what vite.config.js appends so Vite's loader doesn't add it again.
     *
     * @param array<string, mixed> $manifest
     * @param array<string, mixed> $entry
     * @param array<string, bool>  $seen     Guards a chunk imported twice.
     */
    private static function enqueueEntryStyles(array $manifest, array $entry, array &$seen = []): void
    {
        foreach ($entry['css'] ?? [] as $css_file) {
            $handle = 'bivomedia-css-' . md5($css_file);

            if (isset($seen[$handle])) {
                continue;
            }

            wp_enqueue_style($handle, BIVOMEDIA_PLUGIN_URL . 'assets/' . $css_file, [], BIVOMEDIA_VERSION);
            $seen[$handle] = true;
        }

        foreach ($entry['imports'] ?? [] as $import_key) {
            if (isset($manifest[$import_key])) {
                self::enqueueEntryStyles($manifest, $manifest[$import_key], $seen);
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    private static function manifest(): array
    {
        if (self::$manifest === null) {
            $path = BIVOMEDIA_PLUGIN_DIR . 'assets/manifest.json';
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- The plugin's own build manifest on disk, not a remote request.
            $decoded = file_exists($path) ? json_decode(file_get_contents($path), true) : null;

            self::$manifest = is_array($decoded) ? $decoded : [];
        }

        return self::$manifest;
    }
}
