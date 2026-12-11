<?php

namespace BivoMedia\Classes\Providers;

if (!defined('ABSPATH')) exit;

/**
 * Base for Pro and third-party extensions, registered through the
 * `bivomedia/providers` filter on `plugins_loaded`.
 *
 * @since 1.0.0
 *
 * @example
 * // In your Pro plugin's main file:
 * add_filter('bivomedia/providers', function (array $providers) {
 *     $providers[] = new \BivoMediaPro\Providers\ProProvider();
 *     return $providers;
 * });
 */
abstract class BaseProvider
{
    /**
     * Runs before the core registers its hooks, so a provider's callbacks run
     * first at equal priority. Only add hooks here; wait for
     * `bivomedia/loaded` if you need the core registered.
     */
    abstract public function boot(): void;

    public function getName(): string
    {
        return static::class;
    }

    public function getVersion(): string
    {
        return '1.0.0';
    }

    /**
     * @param array $routes Route name => callable pairs.
     */
    protected function registerRoutes(array $routes): void
    {
        add_filter('bivomedia/ajax_routes', function (array $existing) use ($routes) {
            return array_merge($existing, $routes);
        });
    }
}
