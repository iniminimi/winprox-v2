<?php

declare(strict_types=1);

namespace App\Support\Ota;

/**
 * Leest esp_app_desc uit een ESP32-firmware.bin en controleert de handtekening.
 * Zelfde regels als scripts/sign_release.py en src/ota.cpp in winprox-clock:
 * - esp_app_desc staat op 0x20 (beeldkop 24 B + segmentkop 8 B), magic 0xABCD5432;
 * - version (32 B) op +16, project_name (32 B) op +48;
 * - handtekening = base64 DER ECDSA P-256 over sha256(firmware.bin);
 * - bewijs_sig = base64 DER ECDSA P-256/SHA-256 over evidenceMessage() (alleen de server);
 * - veranderingen_sig = idem over changesMessage(): "wat is er veranderd" (alleen de server).
 */
final class FirmwareImage
{
    private const DESC_OFFSET = 0x20;

    private const DESC_MAGIC = 0xABCD5432;

    /**
     * @return array{version: string, project: string}|null
     */
    public static function describe(string $bytes): ?array
    {
        if (strlen($bytes) < self::DESC_OFFSET + 80 || ord($bytes[0]) !== 0xE9) {
            return null;
        }
        $magic = unpack('V', substr($bytes, self::DESC_OFFSET, 4));
        if ($magic === false || $magic[1] !== self::DESC_MAGIC) {
            return null;
        }

        return [
            'version' => self::cString(substr($bytes, self::DESC_OFFSET + 16, 32)),
            'project' => self::cString(substr($bytes, self::DESC_OFFSET + 48, 32)),
        ];
    }

    public static function signatureValid(string $bytes, string $signatureBase64, string $publicKeyPem): bool
    {
        $signature = base64_decode($signatureBase64, true);
        if ($signature === false || $signature === '') {
            return false;
        }
        $key = openssl_pkey_get_public($publicKeyPem);
        if ($key === false) {
            return false;
        }

        return openssl_verify($bytes, $signature, $key, OPENSSL_ALGO_SHA256) === 1;
    }

    /** Tekst onder bewijs_sig; zelfde als evidence_message() in scripts/sign_release.py. */
    public static function evidenceMessage(string $variant, string $version, string $sha256, string $evidence): string
    {
        return "winprox-ota-bewijs\n{$variant}\n{$version}\n{$sha256}\n{$evidence}";
    }

    /** Tekst onder veranderingen_sig; zelfde als changes_message() in scripts/sign_release.py. */
    public static function changesMessage(string $variant, string $version, string $sha256, string $changes): string
    {
        return "winprox-ota-veranderingen\n{$variant}\n{$version}\n{$sha256}\n{$changes}";
    }

    private static function cString(string $raw): string
    {
        $end = strpos($raw, "\0");

        return $end === false ? $raw : substr($raw, 0, $end);
    }
}
