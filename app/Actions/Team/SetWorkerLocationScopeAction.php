<?php

namespace App\Actions\Team;

use App\Actions\Locations\SyncUserLocationsAction;
use App\Models\Location;
use App\Models\User;
use App\Models\Worker;
use App\Support\Audit\AuditRecorder;
use Illuminate\Validation\ValidationException;

/**
 * Waar een uitvoerder mag inklokken: overal (ook nieuwe vestigingen) of op
 * één of meer gekozen vestigingen. Zonder vlag is minstens één vestiging
 * verplicht.
 *
 * Een medewerker met beperkte vestigingen (actor) zet de vlag niet aan of
 * uit, vinkt alleen eigen vestigingen aan/uit en behoudt gekoppelde
 * vestigingen buiten zijn bereik. Een nieuwe uitvoerder krijgt dan standaard
 * zijn vestigingen; anders standaard overal. Een organisatie zonder
 * vestigingen houdt altijd overal.
 */
class SetWorkerLocationScopeAction
{
    public function __construct(
        private AuditRecorder $audit,
        private SyncUserLocationsAction $syncLocations,
    ) {}

    /**
     * @param  bool|null  $clocksAllLocations  null = standaard (nieuw) of behouden (bestaand)
     * @param  list<int>|null  $locationIds  null = standaard (nieuw) of behouden (bestaand)
     */
    public function handle(
        Worker $worker,
        ?bool $clocksAllLocations,
        ?array $locationIds,
        bool $isNew,
        ?int $actorUserId = null,
    ): Worker {
        $actor = $actorUserId !== null ? User::query()->find($actorUserId) : null;
        $allowed = $actor?->accessibleLocationIds();

        $existing = $isNew ? [] : $worker->assignedLocationIds();
        $currentFlag = ! $isNew && (bool) $worker->clocks_all_locations;
        $requested = $locationIds !== null
            ? array_values(array_unique(array_map('intval', $locationIds)))
            : null;

        $tenantHasLocations = Location::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', (int) $worker->tenant_id)
            ->exists();

        if (! $tenantHasLocations) {
            $flag = true;
            $ids = [];
        } elseif ($allowed !== null) {
            $flag = $currentFlag;
            if ($flag) {
                $ids = $existing;
            } else {
                $chosen = array_values(array_intersect($requested ?? ($isNew ? $allowed : $existing), $allowed));
                $hidden = array_values(array_diff($existing, $allowed));
                $ids = array_values(array_unique([...$chosen, ...$hidden]));
            }
        } else {
            $flag = $clocksAllLocations
                ?? ($requested === null ? ($isNew || $currentFlag) : $requested === []);
            $ids = $flag ? [] : ($requested ?? $existing);
        }

        if (! $flag && $ids === []) {
            throw ValidationException::withMessages([
                'location_ids' => [__('team.errors.worker_locations_required')],
            ]);
        }

        if ($flag !== (bool) $worker->clocks_all_locations) {
            $worker->forceFill(['clocks_all_locations' => $flag])->save();
        }

        $sortedIds = $ids;
        $sortedExisting = $existing;
        sort($sortedIds);
        sort($sortedExisting);
        if ($sortedIds !== $sortedExisting) {
            $this->syncLocations->handleForWorker($worker, $ids, $actorUserId);
            $worker->unsetRelation('locations');
        }

        if ($flag !== $currentFlag || $sortedIds !== $sortedExisting) {
            $this->audit->record(
                userId: $actorUserId,
                tenantId: (int) $worker->tenant_id,
                action: 'worker.location_scope_updated',
                modelType: Worker::class,
                modelId: (int) $worker->id,
                payload: [
                    'id' => $worker->id,
                    'clocks_all_locations' => $flag,
                    'location_ids' => $ids,
                ],
            );
        }

        return $worker;
    }
}
