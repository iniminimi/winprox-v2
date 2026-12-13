<?php

declare(strict_types=1);

namespace App\Actions\Ota;

use App\Enums\FirmwareRolloutMode;
use App\Enums\HardwareDeviceEventType;
use App\Enums\OtaDeviceState;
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
 * - not_tested: geen testtoestel en die versie draait nog op geen enkel gezond testtoestel
 *   (een "ok" na een update op afstand, of het testtoestel draait ze en pingt, bv. na een
 *   USB-flash met de toesteltest).
 * state: de toestand die de pagina toont, tegenover de nieuwste versie. Draait de prikklok
 * die al, dan "bijgewerkt" (ook na een USB-flash, waar geen "ok" van komt). Een oud
 * "bijgewerkt" van een vorige versie valt weg: dan zegt de reden wat er nog moet gebeuren.
 * Ook "mislukt" of "teruggekeerd" voor een oudere versie dan de nieuwste valt weg: die update
 * is vervangen. result: het laatste resultaat, alleen als het over de nieuwste of de
 * draaiende versie gaat.
 * Vaste aantallen queries, ook voor een hele pagina prikklokken (geen N+1).
 */
final class ResolveFirmwareNowAction
{
    public function __construct(private ListLatestApprovedFirmwareAction $latest) {}

    /**
     * @param  iterable<HardwareDevice>  $devices  met otaRollout geladen voor de reden "requested"
     * @return array<int, array{release: ?FirmwareRelease, reason: ?string, state: ?OtaDeviceState, result: ?string}>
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
            $result[$device->id] = [
                'release' => $release,
                'reason' => $reason,
                'state' => $this->state($device, $reason, $release),
                'result' => $this->currentResult($device, $release),
            ];
        }

        return $result;
    }

    private function state(HardwareDevice $device, ?string $reason, ?FirmwareRelease $release): ?OtaDeviceState
    {
        $state = $device->ota_state;
        if ($reason === 'latest' && $state !== OtaDeviceState::RollbackRequested) {
            return OtaDeviceState::Updated;
        }
        // Een mislukte of teruggekeerde update van een oudere versie is voorbij: de nieuwste vervangt ze.
        $resultVersion = $this->resultVersion($device);
        if ($release !== null && $resultVersion !== null && $resultVersion !== $release->version
            && in_array($state, [OtaDeviceState::Failed, OtaDeviceState::RolledBack], true)) {
            return null;
        }

        return $state === OtaDeviceState::Updated ? null : $state;
    }

    /** Laatste resultaat, alleen als het over de nieuwste of de draaiende versie gaat (geen oude flashes). */
    private function currentResult(HardwareDevice $device, ?FirmwareRelease $release): ?string
    {
        $version = $this->resultVersion($device);
        if ($version === null) {
            return null;
        }

        return in_array($version, array_filter([$release?->version, $device->firmware_version]), true)
            ? (string) $device->ota_last_result
            : null;
    }

    private function resultVersion(HardwareDevice $device): ?string
    {
        return RecordDeviceOtaReportAction::parse($device->ota_last_result)['version'] ?? null;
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
            ->get(['id', 'ota_variant', 'ota_last_result', 'firmware_version', 'ota_state', 'last_ping_at']);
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
        // Een testtoestel dat de versie draait en pingt, telt ook (USB-flash met de
        // toesteltest geeft geen "ok"). Zelfde regel als de testfase van een uitrol.
        foreach ($tests as $test) {
            if ($test->firmware_version !== null && $test->last_ping_at !== null
                && ! in_array($test->ota_state, [OtaDeviceState::Failed, OtaDeviceState::RolledBack], true)) {
                $tested[$test->ota_variant.':'.$test->firmware_version] = true;
            }
        }
        foreach ($results as [$deviceId, $raw]) {
            $parsed = RecordDeviceOtaReportAction::parse($raw);
            if ($parsed !== null && $parsed['kind'] === 'ok') {
                $tested[$variants[$deviceId].':'.$parsed['version']] = true;
            }
        }

        return $tested;
    }
}
