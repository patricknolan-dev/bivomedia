<?php

namespace BivoMedia\Classes\Core;

if (!defined('ABSPATH')) exit;

/**
 * Fresh nonces for a screen left open past their lifetime. Core's heartbeat
 * applies wp_refresh_nonces once the page's own nonces are 12 hours old (or
 * expired); a bundle that asks, by sending `bivomedia_nonces`, gets new ones
 * and swaps them into its config — see src/shared/nonceRefresh.js.
 */
class NonceRefresh
{
    public function register(): void
    {
        add_filter('wp_refresh_nonces', [$this, 'refresh'], 10, 2);
    }

    /**
     * @param array<string, mixed> $response
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function refresh($response, $data)
    {
        if (!is_array($response) || !is_array($data) || empty($data['bivomedia_nonces'])) {
            return $response;
        }

        $response['bivomedia_nonces'] = [
            'bivomedia_nonce' => wp_create_nonce('bivomedia_nonce'),
            'wp_rest'         => wp_create_nonce('wp_rest'),
        ];

        return $response;
    }
}
