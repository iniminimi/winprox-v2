<?php

declare(strict_types=1);

namespace App\Support\Cameras;

use OpenSSLAsymmetricKey;

/**
 * Versleutelde foto van een camera in de doos:
 *   "WPX1" | tijdelijke publieke sleutel (65) | iv (12) | tag (16) | AES-256-GCM(jpeg)
 * Sleutel = SHA-256(ECDH(tijdelijk, server) || "wpx-photo-v1"), AAD = "WPX1".
 * Alleen wie de privésleutel van de server heeft, kan de foto openen.
 */
final class CameraPhotoCipher
{
    public const MAGIC = 'WPX1';

    private const HEADER = 4 + 65 + 12 + 16;

    public static function looksEncrypted(string $blob): bool
    {
        return strlen($blob) > self::HEADER && str_starts_with($blob, self::MAGIC);
    }

    public static function open(string $blob, OpenSSLAsymmetricKey $serverPrivate): ?string
    {
        if (! self::looksEncrypted($blob)) {
            return null;
        }

        $peer = CameraPublicKey::fromBase64(base64_encode(substr($blob, 4, 65)));
        if ($peer === null) {
            return null;
        }
        $shared = openssl_pkey_derive($peer->openssl(), $serverPrivate, 32);
        if ($shared === false) {
            return null;
        }

        $key = hash('sha256', $shared.'wpx-photo-v1', true);
        $iv = substr($blob, 69, 12);
        $tag = substr($blob, 81, 16);
        $plain = openssl_decrypt(substr($blob, self::HEADER), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, self::MAGIC);

        return $plain === false ? null : $plain;
    }
}
