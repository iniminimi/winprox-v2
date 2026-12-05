<?php

declare(strict_types=1);

namespace App\Actions\Ota;

use App\Enums\FirmwareReleaseStatus;
use App\Enums\FirmwareRolloutStatus;
use App\Enums\OtaDeviceFilter;
use App\Enums\OtaDeviceState;
use App\Models\FirmwareRelease;
use App\Models\FirmwareRollout;
use App\Models\HardwareDevice;
use App\Models\PlatformOtaSetting;
use Illuminate\Support\Collection;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Overzicht voor "Updates op afstand": noodrem, groepsgrootte, uploadsleutel, versies
 * (met status), uitrollen met fase en tellers, en de tellers van de prikklokken
 * (nieuwste versie, wachten, teruggekeerd, testtoestellen; geteld in de database).
 * De lijst van prikklokken zelf komt op vraag uit ListOtaDevicesAction.
 * Toestellen zonder recente ping (offline) tellen niet mee in de tellers van een uitrol.
 */
final class ListOtaOverviewAction
{
    public function __construct(private ListLatestApprovedFirmwareAction $latest) {}

    /**
     * @return array{
     *     stopped: bool,
     *     batchSize: int,
     *     uploadKeys: Collection<int, PersonalAccessToken>,
     *     releases: Collection<int, FirmwareRelease>,
     *     rollouts: list<array{rollout: FirmwareRollout, updated: int, waiting: int, problems: int, offline: int, tests: int, testsOk: int}>,
     *     counts: array<string, int>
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

        $latest = array_map(fn (FirmwareRelease $r): string => $r->version, $this->latest->handle());
        $counts = [];
        foreach (OtaDeviceFilter::counters() as $filter) {
            $counts[$filter->value] = HardwareDevice::query()->otaClocks()->otaFilter($filter, $latest)->count();
        }

        $rollouts = FirmwareRollout::query()
            ->with('release')
            ->with(['devices' => fn ($q) => $q->select(['id', 'serial_number', 'ota_rollout_id', 'ota_state', 'firmware_version', 'last_ping_at', 'is_test_device'])])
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
            'counts' => $counts,
        ];
    }
}
