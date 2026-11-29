<?php

declare(strict_types=1);

namespace App\Support\Cameras;

/**
 * Publieke sleutel van een camera: ECDSA P-256, ongecomprimeerd punt
 * (65 bytes, begint met 0x04), als base64 verstuurd. De vingerafdruk
 * (sha256 van die 65 bytes) is de identiteit; de MAC is alleen een label.
 */
final class CameraPublicKey
{
    /** SubjectPublicKeyInfo-kop voor een P-256-punt van 65 bytes. */
    private const SPKI_PREFIX = '3059301306072a8648ce3d020106082a8648ce3d030107034200';

    private function __construct(private string $raw) {}

    public static function fromBase64(string $value): ?self
    {
        $raw = base64_decode(trim($value), true);
        if ($raw === false || strlen($raw) !== 65 || $raw[0] !== "\x04") {
            return null;
        }

        $key = new self($raw);

        return openssl_pkey_get_public($key->pem()) !== false ? $key : null;
    }

    public function base64(): string
    {
        return base64_encode($this->raw);
    }

    public function fingerprint(): string
    {
        return hash('sha256', $this->raw);
    }

    /** Korte camera-ID voor op het scherm en in WinProx. */
    public function shortId(): string
    {
        return self::shortIdFor($this->fingerprint());
    }

    public static function shortIdFor(string $fingerprint): string
    {
        return strtoupper(implode('-', str_split(substr($fingerprint, 0, 8), 4)));
    }

    /** DER-handtekening (zoals mbedTLS ze maakt) over $message met SHA-256. */
    public function verifies(string $message, string $signatureBase64): bool
    {
        $signature = base64_decode(trim($signatureBase64), true);
        if ($signature === false || $signature === '') {
            return false;
        }

        return openssl_verify($message, $signature, $this->pem(), OPENSSL_ALGO_SHA256) === 1;
    }

    public function openssl(): \OpenSSLAsymmetricKey
    {
        $key = openssl_pkey_get_public($this->pem());
        assert($key !== false);

        return $key;
    }

    private function pem(): string
    {
        $der = hex2bin(self::SPKI_PREFIX).$this->raw;

        return "-----BEGIN PUBLIC KEY-----\n"
            .chunk_split(base64_encode($der), 64, "\n")
            ."-----END PUBLIC KEY-----\n";
    }
}
