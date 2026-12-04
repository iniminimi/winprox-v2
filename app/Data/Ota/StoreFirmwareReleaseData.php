<?php

declare(strict_types=1);

namespace App\Data\Ota;

use App\Enums\FirmwareVariant;

/** Upload van een ondertekend pakket: firmware.bin + manifest van scripts/sign_release.py. */
readonly class StoreFirmwareReleaseData
{
    public function __construct(
        public FirmwareVariant $variant,
        public string $version,
        public int $size,
        public string $sha256,
        public string $signature,
        public string $testEvidence,
    ) {}

    /**
     * @param  array<string, mixed>  $manifest  JSON van sign_release.py
     */
    public static function fromManifest(array $manifest, string $testEvidence): self
    {
        return new self(
            variant: FirmwareVariant::from((string) ($manifest['variant'] ?? '')),
            version: (string) ($manifest['version'] ?? ''),
            size: (int) ($manifest['size'] ?? 0),
            sha256: strtolower((string) ($manifest['sha256'] ?? '')),
            signature: (string) ($manifest['sig'] ?? ''),
            testEvidence: trim($testEvidence),
        );
    }
}
