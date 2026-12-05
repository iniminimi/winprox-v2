<?php

declare(strict_types=1);

namespace App\Data\Ota;

/** Per prikklok: vinkje testtoestel en een eigen tijdvenster (HH:MM, beide of geen). */
readonly class DeviceOtaSettingsData
{
    public function __construct(
        public bool $isTestDevice,
        public ?string $windowFrom = null,
        public ?string $windowUntil = null,
    ) {}

    /**
     * @param  array<string, mixed>  $validated  UpdateDeviceOtaSettingsRequest::ruleSet()
     */
    public static function fromValidated(array $validated): self
    {
        $from = trim((string) ($validated['window_from'] ?? ''));
        $until = trim((string) ($validated['window_until'] ?? ''));

        return new self(
            isTestDevice: (bool) ($validated['is_test_device'] ?? false),
            windowFrom: $from !== '' ? $from : null,
            windowUntil: $until !== '' ? $until : null,
        );
    }
}
