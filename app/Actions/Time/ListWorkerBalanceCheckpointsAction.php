<?php

namespace App\Actions\Time;

use App\Enums\BalanceCounter;
use App\Models\Tenant;
use App\Models\Worker;
use App\Models\WorkerBalanceCheckpoint;
use App\Support\Time\TimeModuleAccess;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * Ijkpunten van één uitvoerder, nieuwste eerst.
 */
class ListWorkerBalanceCheckpointsAction
{
    /**
     * @return Collection<int, WorkerBalanceCheckpoint>
     */
    public function handle(Tenant $tenant, Worker $worker): Collection
    {
        TimeModuleAccess::assertEnabledForTenantId((int) $tenant->id);

        if ((int) $worker->tenant_id !== (int) $tenant->id) {
            throw new InvalidArgumentException('worker_tenant_mismatch');
        }

        return WorkerBalanceCheckpoint::query()
            ->withoutGlobalScopes()
            ->with('createdBy:id,name')
            ->where('tenant_id', $tenant->id)
            ->where('worker_id', $worker->id)
            ->where('counter', BalanceCounter::Overtime)
            ->orderByDesc('effective_date')
            ->get();
    }
}
