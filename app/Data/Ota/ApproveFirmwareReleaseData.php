<?php

declare(strict_types=1);

namespace App\Data\Ota;

use App\Enums\FirmwareRolloutMode;

/** Goedkeuren: wanneer de uitrol start. Datum (Y-m-d) en uur (H:i) alleen bij "Op een tijdstip", in Europe/Brussels. */
readonly class ApproveFirmwareReleaseData
{
    public function __construct(
        public FirmwareRolloutMode $mode,
        public ?string $date = null,
        public ?string $time = null,
    ) {}

    /**
     * @param  array<string, mixed>  $validated  ApproveFirmwareReleaseRequest::ruleSet()
     */
    public static function fromValidated(array $validated): self
    {
        $mode = FirmwareRolloutMode::from((string) $validated['mode']);

        return new self(
            mode: $mode,
            date: $mode === FirmwareRolloutMode::Scheduled ? (string) $validated['date'] : null,
            time: $mode === FirmwareRolloutMode::Scheduled ? (string) $validated['time'] : null,
        );
    }
}
