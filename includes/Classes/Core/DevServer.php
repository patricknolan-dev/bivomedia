<?php

namespace BivoMedia\Classes\Core;

if (!defined('ABSPATH')) exit;

/**
 * The Vite dev server. `.distignore` leaves this file out of the release, so
 * no released install loads scripts from outside the plugin. Files are served
 * fresh, so none carries a version.
 */
class DevServer
{
    private const URL = 'http://localhost:5173/';
    private const CLIENT_HANDLE = 'bivomedia-vite-client';

    /** On while `BIVOMEDIA_DEV` is defined and true in wp-config.php. */
    public static function isActive(): bool
    {
        return defined('BIVOMEDIA_DEV') && BIVOMEDIA_DEV;
    }

    /** @param string[] $deps */
    public static function enqueueEntry(string $handle, string $src, array $deps = []): void
    {
        self::enqueueClient();
        wp_enqueue_script($handle, self::URL . $src, $deps, null, true);
        Assets::markModule($handle);
    }

    /** The Vite HMR client, needed once per page. */
    public static function enqueueClient(): void
    {
        wp_enqueue_script(self::CLIENT_HANDLE, self::URL . '@vite/client', [], null, false);
        Assets::markModule(self::CLIENT_HANDLE);
    }

    public static function registerScript(string $handle, string $src): void
    {
        wp_register_script($handle, self::URL . $src, [], null, true);
        Assets::markModule($handle);
    }

    public static function registerStyle(string $handle, string $src): void
    {
        wp_register_style($handle, self::URL . $src, [], null);
    }
}
