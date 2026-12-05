<?php

declare(strict_types=1);

namespace App\Actions\Ota;

use App\Enums\FirmwareReleaseStatus;
use App\Enums\FirmwareRolloutStatus;
use App\Enums\HardwareDeviceType;
use App\Enums\OtaDeviceState;
use App\Models\FirmwareRelease;
use App\Models\FirmwareRollout;
use App\Models\HardwareDevice;
use App\Models\PlatformOtaSetting;
use App\Support\Ota\OtaSchedule;
use Illuminate\Support\Collection;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Overzicht voor "Updates op afstand": noodrem, groepsgrootte, uploadsleutel, versies
 * (met status), uitrollen met fase en tellers, en de prikklokken die OTA-firmware draaien
 * (met "wacht al N nachten"). Toestellen zonder recente ping (offline) tellen niet mee
 * in de tellers van een uitrol.
 */
final class ListOtaOverviewAction
{
    /**
     * @return array{
     *     stopped: bool,
     *     batchSize: int,
     *     uploadKeys: Collection<int, PersonalAccessToken>,
     *     releases: Collection<int, FirmwareRelease>,
     *     rollouts: list<array{rollout: FirmwareRollout, updated: int, waiting: int, problems: int, offline: int, tests: int, testsOk: int}>,
     *     devices: Collection<int, HardwareDevice>,
     *     nights: array<int, int>
     * }
     */
    public function handle(): array
    {
        $releases = FirmwareRelease::query()
            ->with(['creator:id,name', 'reviewer:id,name'])
            ->orderByRaw('case when status = ? then 0 else 1 end', [FirmwareReleaseStatus::Pending->value])
            ->latest('id')
            ->limit(20)
            ->get();

        $devices = HardwareDevice::query()
            ->where('type', HardwareDeviceType::ClockDisplay->value)
            ->whereNotNull('ota_variant')
            ->with(['tenant:id,name', 'otaRollout.release'])
            ->orderByDesc('is_test_device')
            ->orderBy('serial_number')
            ->limit(200)
            ->get();

        $rollouts = FirmwareRollout::query()
            ->with('release')
            ->with(['devices' => fn ($q) => $q->select(['id', 'ota_rollout_id', 'ota_state', 'firmware_version', 'last_ping_at', 'is_test_device'])])
            ->orderByRaw('case when status = ? then 0 else 1 end', [FirmwareRolloutStatus::Active->value])
            ->latest('id')
            ->limit(10)
            ->get()
            ->map(function (FirmwareRollout $rollout): array {
                $version = $rollout->release?->version;
                $online = $rollout->devices->reject(fn (HardwareDevice $d): bool => $d->last_ping_at === null || $d->pingStale());
                $tests = $rollout->devices->where('is_test_device', true);

                return [
                    'rollout' => $rollout,
                    'updated' => $online->filter(fn (HardwareDevice $d): bool => $d->firmware_version === $version)->count(),
                    'waiting' => $online->filter(fn (HardwareDevice $d): bool => $d->firmware_version !== $version
                        && ! in_array($d->ota_state, [OtaDeviceState::Failed, OtaDeviceState::RolledBack], true))->count(),
                    'problems' => $online->filter(fn (HardwareDevice $d): bool => in_array($d->ota_state, [OtaDeviceState::Failed, OtaDeviceState::RolledBack], true))->count(),
                    'offline' => $rollout->devices->count() - $online->count(),
                    'tests' => $tests->count(),
                    'testsOk' => $tests->filter(fn (HardwareDevice $d): bool => $d->firmware_version === $version)->count(),
                ];
            })
            ->all();

        // "Wacht al N nachten": de update staat klaar, maar de prikklok draait ze nog niet.
        $now = now();
        $nights = [];
        foreach ($devices as $device) {
            $rollout = $device->otaRollout;
            if ($rollout === null || ! $rollout->isActive() || $device->firmware_version === $rollout->release?->version) {
                continue;
            }
            $from = OtaSchedule::windowFor($device, $rollout)['from'];
            $nights[$device->id] = OtaSchedule::nightsWaiting($device->ota_offered_at, $now, $from);
        }

        return [
            'stopped' => PlatformOtaSetting::updatesStopped(),
            'batchSize' => PlatformOtaSetting::batchSize(),
            'uploadKeys' => PersonalAccessToken::query()
                ->where('name', CreateFirmwareUploadKeyAction::NAME)
                ->with('tokenable')
                ->latest('id')
                ->get(['id', 'tokenable_type', 'tokenable_id', 'name', 'last_used_at', 'created_at']),
            'releases' => $releases,
            'rollouts' => $rollouts,
            'devices' => $devices,
            'nights' => $nights,
        ];
    }
}
