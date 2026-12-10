<?php

namespace App\Actions\Time;

use App\Enums\BalanceCheckpointReason;
use App\Enums\BalanceCounter;
use App\Models\WorkerBalanceCheckpoint;

/**
 * Start uurregistratie per uitvoerder (Y-m-d), uit het ijkpunt met reden
 * `start`. Zonder start: geen sleutel. Vóór die dag telt niets mee in de
 * overuren, de maandnorm en de weeknorm.
 */
class ResolveWorkerRegistrationStartsAction
{
    /**
     * @param  list<int>  $workerIds
     * @return array<int, string>
     */
    public function handle(int $tenantId, array $workerIds): array
    {
        $workerIds = array_values(array_unique(array_map('intval', $workerIds)));
        if ($workerIds === []) {
            return [];
        }

        $starts = [];
        $rows = WorkerBalanceCheckpoint::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereIn('worker_id', $workerIds)
            ->where('counter', BalanceCounter::Overtime)
            ->where('reason', BalanceCheckpointReason::Start)
            ->get(['worker_id', 'effective_date']);
        foreach ($rows as $row) {
            $starts[(int) $row->worker_id] = $row->effective_date->toDateString();
        }

        return $starts;
    }
}
