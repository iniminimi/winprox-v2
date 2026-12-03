<?php

namespace App\Actions\Locations;

use App\Models\Location;
use App\Models\User;
use App\Models\Worker;
use App\Support\Audit\AuditRecorder;
use InvalidArgumentException;

class SyncUserLocationsAction
{
    public function __construct(private AuditRecorder $audit) {}

    /**
     * Medewerker: alle locaties, of minstens één locatie. Nooit geen.
     *
     * @param  list<int>  $locationIds
     * @param  bool|null  $allLocations  null = afleiden: lege lijst betekent alle locaties
     */
    public function handle(User $user, array $locationIds, ?int $actorUserId = null, ?bool $allLocations = null): User
    {
        if ($user->hasUnrestrictedLocationAccess()) {
            $user->locations()->sync([]);
            $user->forceFill(['sees_all_locations' => true])->save();

            return $user->fresh(['locations']);
        }

        $locationIds = array_values(array_unique(array_map('intval', $locationIds)));
        $allLocations ??= $locationIds === [];
        if ($allLocations) {
            $locationIds = [];
        } elseif ($locationIds === []) {
            throw new InvalidArgumentException('location_required');
        }
        $this->assertLocationsBelongToTenant($locationIds, (int) $user->tenant_id);

        $user->locations()->sync($locationIds);
        $user->forceFill(['sees_all_locations' => $allLocations])->save();

        $fresh = $user->fresh(['locations']);

        $this->audit->record(
            userId: $actorUserId,
            tenantId: (int) $fresh->tenant_id,
            action: 'user.locations_synced',
            modelType: User::class,
            modelId: (int) $fresh->id,
            payload: ['id' => $fresh->id, 'location_ids' => $locationIds, 'all_locations' => $allLocations],
        );

        return $fresh;
    }

    /**
     * @param  list<int>  $locationIds
     */
    public function handleForWorker(Worker $worker, array $locationIds, ?int $actorUserId = null): Worker
    {
        $locationIds = array_values(array_unique(array_map('intval', $locationIds)));
        $this->assertLocationsBelongToTenant($locationIds, (int) $worker->tenant_id);

        $worker->locations()->sync($locationIds);

        $fresh = $worker->fresh(['locations']);

        $this->audit->record(
            userId: $actorUserId,
            tenantId: (int) $fresh->tenant_id,
            action: 'worker.locations_synced',
            modelType: Worker::class,
            modelId: (int) $fresh->id,
            payload: ['id' => $fresh->id, 'location_ids' => $locationIds],
        );

        return $fresh;
    }

    /**
     * @param  list<int>  $locationIds
     */
    private function assertLocationsBelongToTenant(array $locationIds, int $tenantId): void
    {
        if ($locationIds === []) {
            return;
        }

        $count = Location::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereIn('id', $locationIds)
            ->count();

        if ($count !== count($locationIds)) {
            throw new InvalidArgumentException('location_invalid');
        }
    }
}
