<?php

declare(strict_types=1);

namespace App\Actions\Ota;

use App\Enums\FirmwareRolloutMode;
use App\Enums\HardwareDeviceEventType;
use App\Models\FirmwareRelease;
use App\Models\HardwareDevice;
use App\Models\HardwareDeviceEvent;
use App\Models\PlatformOtaSetting;

/**
 * "Nu bijwerken" voor één prikklok: welke versie, en mag het?
 * Versie = de nieuwste goedgekeurde versie van dezelfde variant.
 * Geen knop (met een reden in mensentaal) als:
 * - stopped: de noodrem staat aan;
 * - not_capable: de prikklok heeft nog geen firmware voor updates op afstand;
 * - no_release: er is nog geen goedgekeurde versie voor deze variant;
 * - latest: ze draait die versie al;
 * - requested: bijwerken naar die versie is al gevraagd en loopt;
 * - not_tested: geen testtoestel en die versie meldde nog op geen enkel testtoestel "ok".
 * Vaste aantallen queries, ook voor een hele pagina prikklokken (geen N+1).
 */
final class ResolveFirmwareNowAction
{
    public function __construct(private ListLatestApprovedFirmwareAction $latest) {}

    /**
     * @param  iterable<HardwareDevice>  $devices  met otaRollout geladen voor de reden "requested"
     * @return array<int, array{release: ?FirmwareRelease, reason: ?string}>
     */
    public function handle(iterable $devices): array
    {
        $stopped = PlatformOtaSetting::updatesStopped();
        $latest = $stopped ? [] : $this->latest->handle();
        $tested = null;
        $result = [];

        foreach ($devices as $device) {
            $release = $device->ota_variant !== null ? ($latest[$device->ota_variant] ?? null) : null;
            $reason = match (true) {
                $stopped => 'stopped',
                ! $device->otaCapable() => 'not_capable',
                $release === null => 'no_release',
                $release->version === $device->firmware_version => 'latest',
                $this->requested($device, $release) => 'requested',
                default => null,
            };
            if ($reason === null && ! $device->is_test_device) {
                $tested ??= $this->testedVersions();
                if (! isset($tested[$release->variant->value.':'.$release->version])) {
                    $reason = 'not_tested';
                }
            }
            $result[$device->id] = ['release' => $release, 'reason' => $reason];
        }

        return $result;
    }

    private function requested(HardwareDevice $device, FirmwareRelease $release): bool
    {
        $rollout = $device->otaRollout;

        return $rollout !== null
            && $rollout->isActive()
            && $rollout->mode === FirmwareRolloutMode::Device
            && (int) $rollout->firmware_release_id === (int) $release->id;
    }

    /**
     * Versies die op minstens één testtoestel "ok" meldden ("variant:versie").
     *
     * @return array<string, true>
     */
    private function testedVersions(): array
    {
        $tests = HardwareDevice::query()
            ->where('is_test_device', true)
            ->whereNotNull('ota_variant')
            ->get(['id', 'ota_variant', 'ota_last_result']);
        if ($tests->isEmpty()) {
            return [];
        }
        $variants = $tests->pluck('ota_variant', 'id');

        $results = HardwareDeviceEvent::query()
            ->where('event_type', HardwareDeviceEventType::OtaResult->value)
            ->whereIn('hardware_device_id', $tests->pluck('id'))
            ->get(['hardware_device_id', 'payload'])
            ->map(fn (HardwareDeviceEvent $e): array => [(int) $e->hardware_device_id, (string) ($e->payload['result'] ?? '')])
            ->concat($tests->map(fn (HardwareDevice $d): array => [(int) $d->id, (string) $d->ota_last_result]));

        $tested = [];
        foreach ($results as [$deviceId, $raw]) {
            $parsed = RecordDeviceOtaReportAction::parse($raw);
            if ($parsed !== null && $parsed['kind'] === 'ok') {
                $tested[$variants[$deviceId].':'.$parsed['version']] = true;
            }
        }

        return $tested;
    }
}
