<?php

namespace BivoMedia\Classes\Helpers;

if (!defined('ABSPATH')) exit;

/**
 * Secrets at rest (API keys etc.) via sodium secretbox; WordPress ships
 * sodium_compat, so ext-sodium isn't required.
 *
 * The key is BIVOMEDIA_ENCRYPTION_KEY if defined, else the auth salt, which
 * is only outside the database when wp-config.php defines AUTH_KEY and
 * AUTH_SALT. Salt-encrypted values still decrypt once the constant is added.
 * Each caller passes a context (usually its option name) that the key is
 * bound to. A changed key or salt makes old values read as ''.
 */
final class Encryption
{
    /** Marks an encrypted value; anything without it is plaintext. */
    private const PREFIX = 'bmenc1:';

    public static function encrypt(string $plain, string $context): string
    {
        if ($plain === '' || !function_exists('sodium_crypto_secretbox')) {
            return $plain;
        }

        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

        // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Binary ciphertext stored as text.
        return self::PREFIX . base64_encode($nonce . sodium_crypto_secretbox($plain, $nonce, self::keys($context)[0]));
    }

    /**
     * A value without the prefix is plaintext and returned as is. One that
     * no longer decrypts reads as ''.
     */
    public static function decrypt(string $stored, string $context): string
    {
        if (!self::isEncrypted($stored)) {
            return $stored;
        }

        if (!function_exists('sodium_crypto_secretbox_open')) {
            return '';
        }

        // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- See encrypt().
        $raw = base64_decode(substr($stored, strlen(self::PREFIX)), true);

        if ($raw === false || strlen($raw) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            return '';
        }

        foreach (self::keys($context) as $key) {
            try {
                $plain = sodium_crypto_secretbox_open(
                    substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
                    substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
                    $key
                );
            } catch (\Throwable $e) {
                return '';
            }

            if (is_string($plain)) {
                return $plain;
            }
        }

        return '';
    }

    public static function isEncrypted(string $value): bool
    {
        return strpos($value, self::PREFIX) === 0;
    }

    /**
     * The key to encrypt with first, then the salt-derived fallback for decrypt().
     *
     * @return string[]
     */
    private static function keys(string $context): array
    {
        $salt_key = hash_hmac('sha256', $context, wp_salt('auth'), true);

        if (defined('BIVOMEDIA_ENCRYPTION_KEY') && is_string(BIVOMEDIA_ENCRYPTION_KEY) && BIVOMEDIA_ENCRYPTION_KEY !== '') {
            return [hash_hmac('sha256', $context, BIVOMEDIA_ENCRYPTION_KEY, true), $salt_key];
        }

        return [$salt_key];
    }
}
