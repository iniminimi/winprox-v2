<?php

namespace App\Actions\Time;

use App\Models\Tenant;
use App\Models\WorkerBalanceCheckpoint;
use App\Support\Time\TimeModuleAccess;

/**
 * Laatste reeksen ijkpunten van de organisatie, nieuwste eerst, om terug te
 * draaien. Per reeks: dag, reden, aantal, wanneer, door wie en welke uitvoerders.
 */
class ListRecentBalanceBatchesAction
{
    /**
     * @return list<array{batch_id: string, date: string, reason: string, count: int, created_at: \Illuminate\Support\Carbon, created_by: ?string, worker_ids: list<int>}>
     */
    public function handle(Tenant $tenant, int $limit = 5): array
    {
        TimeModuleAccess::assertEnabledForTenantId((int) $tenant->id);

        $batchIds = WorkerBalanceCheckpoint::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->whereNotNull('batch_id')
            ->groupBy('batch_id')
            ->orderByRaw('MAX(id) DESC')
            ->limit($limit)
            ->pluck('batch_id')
            ->all();
        if ($batchIds === []) {
            return [];
        }

        $rows = WorkerBalanceCheckpoint::query()
            ->withoutGlobalScopes()
            ->with('createdBy:id,name')
            ->where('tenant_id', $tenant->id)
            ->whereIn('batch_id', $batchIds)
            ->get()
            ->groupBy('batch_id');

        $batches = [];
        foreach ($batchIds as $batchId) {
            $group = $rows->get($batchId);
            if ($group === null || $group->isEmpty()) {
                continue;
            }
            $first = $group->first();
            $batches[] = [
                'batch_id' => (string) $batchId,
                'date' => $first->effective_date->toDateString(),
                'reason' => $first->reason->value,
                'count' => $group->count(),
                'created_at' => $first->created_at,
                'created_by' => $first->createdBy?->name,
                'worker_ids' => $group->pluck('worker_id')->map(fn ($id) => (int) $id)->values()->all(),
            ];
        }

        return $batches;
    }
}
