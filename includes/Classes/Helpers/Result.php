<?php

namespace BivoMedia\Classes\Helpers;

if (!defined('ABSPATH')) exit;

/**
 * The array every service returns. A failure carries the message and the
 * HTTP status the REST or AJAX caller should answer with.
 */
final class Result
{
    /**
     * @param  array<string, mixed> $extra Payload keys alongside 'success' => true.
     * @return array<string, mixed>
     */
    public static function ok(array $extra = []): array
    {
        return ['success' => true] + $extra;
    }

    /**
     * @return array{success: false, message: string, status: int}
     */
    public static function fail(string $message, int $status = 400): array
    {
        return ['success' => false, 'message' => $message, 'status' => $status];
    }
}
