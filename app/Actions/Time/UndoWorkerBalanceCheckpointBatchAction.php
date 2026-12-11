<?php

namespace App\Actions\Time;

use App\Models\Tenant;
use App\Models\WorkerBalanceCheckpoint;
use App\Support\Time\TimeModuleAccess;
use Illuminate\Support\Facades\DB;

/**
 * Draait een reeks ijkpunten in één keer terug: elk ijkpunt van de reeks wordt
 * gewist (met webhook en audit per ijkpunt). Geeft het aantal terug.
 */
class UndoWorkerBalanceCheckpointBatchAction
{
    public function __construct(private DeleteWorkerBalanceCheckpointAction $delete) {}

    public function handle(Tenant $tenant, string $batchId, ?int $actorUserId): int
    {
        TimeModuleAccess::assertEnabledForTenantId((int) $tenant->id);

        $checkpoints = WorkerBalanceCheckpoint::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('batch_id', $batchId)
            ->get();

        DB::transaction(function () use ($tenant, $checkpoints, $actorUserId): void {
            foreach ($checkpoints as $checkpoint) {
                $this->delete->handle($tenant, $checkpoint, $actorUserId);
            }
        });

        return $checkpoints->count();
    }
}
