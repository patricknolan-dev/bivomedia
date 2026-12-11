<?php

namespace BivoMedia\Classes\Services\Migration;

if (!defined('ABSPATH')) exit;

/**
 * UUID v5 (namespace + name, SHA-1 based): the only piece of RFC 4122 this
 * plugin needs, for deterministic export ids — the same input always
 * produces the same id, so re-exporting a site twice does not mint new ones.
 */
final class Uuid
{
    public static function v5(string $namespaceUuid, string $name): string
    {
        $hex = str_replace(['-', '{', '}'], '', $namespaceUuid);
        $bytes = '';
        $length = strlen($hex);
        for ($i = 0; $i < $length; $i += 2) {
            $bytes .= chr((int) hexdec(substr($hex, $i, 2)));
        }

        $hash = sha1($bytes . $name);

        return sprintf(
            '%08s-%04s-%04x-%04x-%12s',
            substr($hash, 0, 8),
            substr($hash, 8, 4),
            (hexdec(substr($hash, 12, 4)) & 0x0fff) | 0x5000,
            (hexdec(substr($hash, 16, 4)) & 0x3fff) | 0x8000,
            substr($hash, 20, 12)
        );
    }
}
