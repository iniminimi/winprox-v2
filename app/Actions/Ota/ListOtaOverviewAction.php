<?php

declare(strict_types=1);

namespace App\Actions\Ota;

use App\Enums\FirmwareReleaseStatus;
use App\Enums\FirmwareRolloutMode;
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
 * Versies: bovenaan alleen wat telt, namelijk wat op goedkeuring wacht en de nieuwste
 * goedgekeurde versie per variant (die krijgen de prikklokken). Oudere goedgekeurde en
 * afgewezen versies blijven bewaard en staan onder "Oude flashes". Uitrollen idem:
 * lopende uitrollen en de laatste uitrol van een nieuwste versie bovenaan, de rest eronder.
 * De lijst van prikklokken zelf komt op vraag uit ListOtaDevicesAction.
 * Toestellen zonder recente ping (offline) tellen niet mee in de tellers van een uitrol.
 */
final class ListOtaOverviewAction
{
    /** Hoeveel oude versies en uitrollen "Oude flashes" toont (nieuwste eerst; alles blijft bewaard). */
    public const OLD_LIMIT = 50;

    public function __construct(private ListLatestApprovedFirmwareAction $latest) {}

    /**
     * @return array{
     *     stopped: bool,
     *     batchSize: int,
     *     uploadKeys: Collection<int, PersonalAccessToken>,
     *     releases: Collection<int, FirmwareRelease>,
     *     oldReleases: Collection<int, FirmwareRelease>,
     *     oldReleasesCount: int,
     *     rollouts: list<array{rollout: FirmwareRollout, updated: int, waiting: int, problems: int, offline: int, tests: int, testsOk: int, done: bool}>,
     *     oldRollouts: list<array{rollout: FirmwareRollout, updated: int, waiting: int, problems: int, offline: int, tests: int, testsOk: int, done: bool}>,
     *     counts: array<string, int>
     * }
     */
    public function handle(): array
    {
        $latestReleases = $this->latest->handle();
        $currentIds = array_values(array_map(fn (FirmwareRelease $r): int => (int) $r->id, $latestReleases));

        $releases = FirmwareRelease::query()
            ->with(['creator:id,name', 'reviewer:id,name'])
            ->where(fn ($q) => $q->where('status', FirmwareReleaseStatus::Pending->value)->orWhereIn('id', $currentIds))
            ->orderByRaw('case when status = ? then 0 else 1 end', [FirmwareReleaseStatus::Pending->value])
            ->latest('id')
            ->get();

        $old = FirmwareRelease::query()
            ->where('status', '!=', FirmwareReleaseStatus::Pending->value)
            ->whereNotIn('id', $currentIds);
        $oldReleasesCount = (clone $old)->count();
        $oldReleases = $old->with(['creator:id,name', 'reviewer:id,name'])
            ->latest('id')
            ->limit(self::OLD_LIMIT)
            ->get();

        $latest = array_map(fn (FirmwareRelease $r): string => $r->version, $latestReleases);
        $counts = [];
        foreach (OtaDeviceFilter::counters() as $filter) {
            $counts[$filter->value] = HardwareDevice::query()->otaClocks()->otaFilter($filter, $latest)->count();
        }

        $rollouts = FirmwareRollout::query()
            ->with('release')
            ->with(['devices' => fn ($q) => $q->select(['id', 'serial_number', 'ota_rollout_id', 'ota_state', 'firmware_version', 'last_ping_at', 'is_test_device'])])
            ->orderByRaw('case when status = ? then 0 else 1 end', [FirmwareRolloutStatus::Active->value])
            ->latest('id')
            ->limit(self::OLD_LIMIT)
            ->get();

        // Bovenaan: lopende uitrollen en de laatste uitrol van een nieuwste versie. De rest is geschiedenis.
        $seen = [];
        [$currentRollouts, $oldRollouts] = $rollouts->partition(function (FirmwareRollout $rollout) use ($currentIds, &$seen): bool {
            if ($rollout->isActive()) {
                return true;
            }
            $releaseId = (int) $rollout->firmware_release_id;
            if (! in_array($releaseId, $currentIds, true) || isset($seen[$releaseId])) {
                return false;
            }
            $seen[$releaseId] = true;

            return true;
        });

        return [
            'stopped' => PlatformOtaSetting::updatesStopped(),
            'batchSize' => PlatformOtaSetting::batchSize(),
            'uploadKeys' => PersonalAccessToken::query()
                ->where('name', CreateFirmwareUploadKeyAction::NAME)
                ->with('tokenable')
                ->latest('id')
                ->get(['id', 'tokenable_type', 'tokenable_id', 'name', 'last_used_at', 'created_at']),
            'releases' => $releases,
            'oldReleases' => $oldReleases,
            'oldReleasesCount' => $oldReleasesCount,
            'rollouts' => $currentRollouts->map(fn (FirmwareRollout $r): array => $this->rolloutRow($r))->values()->all(),
            'oldRollouts' => $oldRollouts->map(fn (FirmwareRollout $r): array => $this->rolloutRow($r))->values()->all(),
            'counts' => $counts,
        ];
    }

    /**
     * @return array{rollout: FirmwareRollout, updated: int, waiting: int, problems: int, offline: int, tests: int, testsOk: int, done: bool}
     */
    private function rolloutRow(FirmwareRollout $rollout): array
    {
        $version = $rollout->release?->version;
        $online = $rollout->devices->reject(fn (HardwareDevice $d): bool => $d->last_ping_at === null || $d->pingStale());
        $tests = $rollout->devices->where('is_test_device', true);
        $waiting = $online->filter(fn (HardwareDevice $d): bool => $d->firmware_version !== $version
            && ! in_array($d->ota_state, [OtaDeviceState::Failed, OtaDeviceState::RolledBack], true))->count();
        $problems = $online->filter(fn (HardwareDevice $d): bool => in_array($d->ota_state, [OtaDeviceState::Failed, OtaDeviceState::RolledBack], true))->count();

        // Afgerond: alles is aangeboden en geen prikklok die online is, wacht nog of heeft een probleem.
        // De uitrol blijft wel open, zodat een prikklok die terug online komt de update nog krijgt.
        $offered = $rollout->mode === FirmwareRolloutMode::Device
            || ($rollout->mode !== null && $rollout->phase === 2 && $rollout->next_batch_at === null);

        return [
            'rollout' => $rollout,
            'updated' => $online->filter(fn (HardwareDevice $d): bool => $d->firmware_version === $version)->count(),
            'waiting' => $waiting,
            'problems' => $problems,
            'offline' => $rollout->devices->count() - $online->count(),
            'tests' => $tests->count(),
            'testsOk' => $tests->filter(fn (HardwareDevice $d): bool => $d->firmware_version === $version)->count(),
            'done' => $rollout->isActive() && $offered && $waiting === 0 && $problems === 0,
        ];
    }
}
