<?php

declare(strict_types=1);

namespace App\Data\Ota;

use App\Enums\FirmwareVariant;

/** Upload van een ondertekend pakket: firmware.bin + handtekening.json (scripts/sign_release.py), met getekend bewijs en getekende veranderingstekst. */
readonly class StoreFirmwareReleaseData
{
    public function __construct(
        public FirmwareVariant $variant,
        public string $version,
        public int $size,
        public string $sha256,
        public string $signature,
        public string $testEvidence,
        public string $evidenceSignature,
        public string $changes = '',
        public string $changesSignature = '',
    ) {}

    /**
     * @param  array<string, mixed>  $manifest  JSON van sign_release.py
     */
    public static function fromManifest(array $manifest): self
    {
        return new self(
            variant: FirmwareVariant::from((string) ($manifest['variant'] ?? '')),
            version: (string) ($manifest['version'] ?? ''),
            size: (int) ($manifest['size'] ?? 0),
            sha256: strtolower((string) ($manifest['sha256'] ?? '')),
            signature: (string) ($manifest['sig'] ?? ''),
            testEvidence: trim((string) ($manifest['bewijs'] ?? '')),
            evidenceSignature: (string) ($manifest['bewijs_sig'] ?? ''),
            changes: (string) ($manifest['veranderingen'] ?? ''),
            changesSignature: (string) ($manifest['veranderingen_sig'] ?? ''),
        );
    }
}
