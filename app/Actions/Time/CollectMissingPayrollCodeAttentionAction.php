<?php

namespace App\Actions\Time;

use App\Enums\ShiftTypeKind;
use App\Models\PlannedShift;
use App\Models\Tenant;
use App\Models\Worker;
use App\Support\Time\TimeModuleAccess;
use Illuminate\Database\Eloquent\Builder;

/**
 * Afwezigheidsdagen (concept en gepubliceerd) zonder looncode, vanaf de
 * startdatum van de plicht. Voor Alarmen, de dashboardtegel en de teller
 * bij Publiceren. Alleen uitvoerders op de locaties van de kijker.
 */
class CollectMissingPayrollCodeAttentionAction
{
    /**
     * @param  list<int>|null  $actorLocationIds  null = alle locaties
     * @return array{count: int, items: list<array{id: int, worker_id: int, worker_name: string, date: string, kind: string, type_code: ?string, type_label: ?string}>}
     */
    public function handle(
        Tenant $tenant,
        ?array $actorLocationIds,
        int $limit = 200,
        ?int $teamId = null,
        ?int $locationId = null,
    ): array {
        $query = $this->query($tenant, $actorLocationIds, $teamId, $locationId);
        if ($query === null) {
            return ['count' => 0, 'items' => []];
        }

        $count = (clone $query)->count();
        if ($count === 0) {
            return ['count' => 0, 'items' => []];
        }

        $items = $query
            ->with(['worker:id,first_name,last_name', 'shiftType:id,code,label'])
            ->orderBy('work_date')
            ->orderBy('worker_id')
            ->orderBy('id')
            ->limit(max(1, $limit))
            ->get()
            ->map(fn (PlannedShift $shift) => [
                'id' => (int) $shift->id,
                'worker_id' => (int) $shift->worker_id,
                'worker_name' => (string) $shift->worker?->displayName(),
                'date' => $shift->work_date->toDateString(),
                'kind' => $shift->kind->value,
                'type_code' => $shift->shiftType?->code,
                'type_label' => $shift->shiftType?->label,
            ])
            ->values()
            ->all();

        return ['count' => $count, 'items' => $items];
    }

    /**
     * @param  list<int>|null  $actorLocationIds
     */
    public function count(Tenant $tenant, ?array $actorLocationIds): int
    {
        return $this->query($tenant, $actorLocationIds)?->count() ?? 0;
    }

    /**
     * @param  list<int>|null  $actorLocationIds
     * @return Builder<PlannedShift>|null
     */
    private function query(Tenant $tenant, ?array $actorLocationIds, ?int $teamId = null, ?int $locationId = null): ?Builder
    {
        if (! TimeModuleAccess::rosterEnabledForTenantId((int) $tenant->id)) {
            return null;
        }
        $from = $tenant->payrollCodesRequiredFrom();
        if ($from === null) {
            return null;
        }

        $workers = Worker::query()
            ->select('workers.id')
            ->where('workers.tenant_id', $tenant->id)
            ->visibleForLocations($actorLocationIds)
            ->when($locationId !== null, fn (Builder $q) => $q->visibleForLocations([(int) $locationId]))
            ->when($teamId !== null, fn (Builder $q) => $q->where('workers.internal_team_id', $teamId));

        return PlannedShift::query()
            ->where('tenant_id', $tenant->id)
            ->where('kind', '!=', ShiftTypeKind::Work->value)
            ->whereNull('payroll_code_id')
            ->whereDate('work_date', '>=', $from)
            ->whereIn('worker_id', $workers);
    }
}
