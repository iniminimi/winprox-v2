<?php

declare(strict_types=1);

namespace App\Actions\Ota;

use App\Enums\FirmwareRolloutStatus;
use App\Enums\HardwareDeviceType;
use App\Enums\OtaDeviceState;
use App\Models\FirmwareRelease;
use App\Models\FirmwareRollout;
use App\Models\HardwareDevice;
use App\Models\PlatformOtaSetting;
use Illuminate\Support\Collection;

/**
 * Overzicht voor "Updates op afstand": noodrem, releases, uitrollen met tellers
 * en de prikklokken die OTA-firmware draaien. Toestellen zonder recente ping
 * (offline) tellen niet mee in de tellers van een uitrol.
 */
final class ListOtaOverviewAction
{
    /**
     * @return array{
     *     stopped: bool,
     *     releases: Collection<int, FirmwareRelease>,
     *     rollouts: list<array{rollout: FirmwareRollout, updated: int, waiting: int, problems: int, offline: int}>,
     *     devices: Collection<int, HardwareDevice>
     * }
     */
    public function handle(): array
    {
        $releases = FirmwareRelease::query()->with('creator:id,name')->latest('id')->limit(20)->get();

        $devices = HardwareDevice::query()
            ->where('type', HardwareDeviceType::ClockDisplay->value)
            ->whereNotNull('ota_variant')
            ->with(['tenant:id,name', 'otaRollout.release'])
            ->orderBy('serial_number')
            ->limit(200)
            ->get();

        $rollouts = FirmwareRollout::query()
            ->with('release')
            ->with(['devices' => fn ($q) => $q->select(['id', 'ota_rollout_id', 'ota_state', 'firmware_version', 'last_ping_at'])])
            ->orderByRaw('case when status = ? then 0 else 1 end', [FirmwareRolloutStatus::Active->value])
            ->latest('id')
            ->limit(10)
            ->get()
            ->map(function (FirmwareRollout $rollout): array {
                $online = $rollout->devices->reject(fn (HardwareDevice $d): bool => $d->last_ping_at === null || $d->pingStale());

                return [
                    'rollout' => $rollout,
                    'updated' => $online->filter(fn (HardwareDevice $d): bool => $d->firmware_version === $rollout->release?->version)->count(),
                    'waiting' => $online->filter(fn (HardwareDevice $d): bool => $d->firmware_version !== $rollout->release?->version
                        && ! in_array($d->ota_state, [OtaDeviceState::Failed, OtaDeviceState::RolledBack], true))->count(),
                    'problems' => $online->filter(fn (HardwareDevice $d): bool => in_array($d->ota_state, [OtaDeviceState::Failed, OtaDeviceState::RolledBack], true))->count(),
                    'offline' => $rollout->devices->count() - $online->count(),
                ];
            })
            ->all();

        return [
            'stopped' => PlatformOtaSetting::updatesStopped(),
            'releases' => $releases,
            'rollouts' => $rollouts,
            'devices' => $devices,
        ];
    }
}
