<?php

namespace BivoMedia\Classes\Helpers;

if (!defined('ABSPATH')) exit;

use BivoMedia\Classes\Models\FolderModel;

class Helper
{
    /** transaction() nesting depth: only the outermost call owns the transaction. */
    private static int $transaction_depth = 0;

    public static function verifyNonce(): void
    {
        $nonce = isset($_REQUEST['nonce'])
            ? sanitize_text_field(wp_unslash($_REQUEST['nonce']))
            : '';

        // Usually a page rendered under a login that has since changed; the
        // code lets the admin app ask for a reload.
        if (!wp_verify_nonce($nonce, 'bivomedia_nonce')) {
            wp_send_json_error([
                'message' => __('Your login session has changed. Reload the page and try again.', 'bivomedia'),
                'code'    => 'stale_session',
            ], 403);
        }
    }

    public static function verifyCapability(string $capability = 'upload_files'): void
    {
        // 'forbidden' lets the admin app replace the screen, not just show an error.
        if (!current_user_can($capability)) {
            wp_send_json_error([
                'message' => __('You do not have permission to perform this action.', 'bivomedia'),
                'code'    => 'forbidden',
            ], 403);
        }
    }

    /** A valid #rrggbb, or the folder default for anything else. */
    public static function sanitizeColor($color): string
    {
        return sanitize_hex_color((string) $color) ?: FolderModel::DEFAULT_COLOR;
    }

    public const REST_NAMESPACE = 'bivomedia/v1';

    public static function isPro(): bool
    {
        /** @filter bivomedia/is_pro Whether this is a Pro installation. Default false. */
        return (bool) apply_filters('bivomedia/is_pro', false);
    }

    /**
     * maybe_unserialize() that never builds objects, for values users may
     * have written. Objects come back as __PHP_Incomplete_Class.
     *
     * @param  mixed $value
     * @return mixed The value unchanged when not serialized; false when malformed.
     */
    public static function safeUnserialize($value)
    {
        if (!is_string($value) || !is_serialized($value)) {
            return $value;
        }

        // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize, WordPress.PHP.NoSilencedErrors.Discouraged -- allowed_classes=false is the point; silenced like maybe_unserialize().
        return @unserialize(trim($value), ['allowed_classes' => false]);
    }

    /**
     * Run $fn in one transaction: rolled back when it returns false or
     * throws, committed otherwise. A nested START TRANSACTION would commit
     * the outer one, so inner calls join it and only the outermost result
     * decides.
     *
     * @template T
     * @param  callable(): T $fn
     * @return T
     */
    public static function transaction(callable $fn)
    {
        global $wpdb;

        $outermost = self::$transaction_depth === 0;
        self::$transaction_depth++;

        if ($outermost) {
            $wpdb->query('START TRANSACTION');
        }

        try {
            $result = $fn();
        } catch (\Throwable $e) {
            self::$transaction_depth--;
            if ($outermost) {
                $wpdb->query('ROLLBACK');
            }
            throw $e;
        }

        self::$transaction_depth--;

        if ($outermost) {
            if ($result === false) {
                $wpdb->query('ROLLBACK');
            } else {
                $wpdb->query('COMMIT');
            }
        }

        return $result;
    }
}
