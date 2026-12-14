<?php

namespace App\Actions\Time;

use App\Models\PlannedShift;
use App\Support\Time\RosterHistoryLock;
use App\Support\Time\TimeModuleAccess;
use Carbon\Carbon;

/**
 * Hoeveel geplande diensten gebruiken een shifttype vanaf vandaag (of een
 * latere datum)? Een dienst bewaart de uren van zijn type op het moment van
 * plannen, dus wie de uren van het type wijzigt, laat deze diensten op hun
 * huidige uren. Verleden dagen zijn vergrendeld en tellen niet mee.
 */
class CountPlannedShiftsForShiftTypeAction
{
    /**
     * @param  list<int>|null  $actorLocationIds  null = alle locaties
     * @param  string|null  $fromDate  null of vroeger dan vandaag = vanaf vandaag
     * @return array{shifts: int, days: int, workers: int, first: ?string, last: ?string}
     */
    public function handle(int $tenantId, int $shiftTypeId, ?array $actorLocationIds = null, ?string $fromDate = null): array
    {
        TimeModuleAccess::assertEnabledForTenantId($tenantId);

        $from = RosterHistoryLock::today();
        if ($fromDate !== null && $fromDate !== '') {
            $from = max($from, Carbon::parse($fromDate)->toDateString());
        }

        $row = PlannedShift::query()
            ->where('planned_shifts.tenant_id', $tenantId)
            ->where('planned_shifts.shift_type_id', $shiftTypeId)
            ->where('planned_shifts.work_date', '>=', $from)
            ->when($actorLocationIds !== null, fn ($query) => $query->whereHas(
                'worker',
                fn ($workers) => $workers->visibleForLocations($actorLocationIds ?: [0]),
            ))
            ->toBase()
            ->selectRaw('COUNT(*) as shifts, COUNT(DISTINCT work_date) as days, COUNT(DISTINCT worker_id) as workers, MIN(work_date) as first_date, MAX(work_date) as last_date')
            ->first();

        return [
            'shifts' => (int) ($row->shifts ?? 0),
            'days' => (int) ($row->days ?? 0),
            'workers' => (int) ($row->workers ?? 0),
            'first' => $row->first_date !== null ? substr((string) $row->first_date, 0, 10) : null,
            'last' => $row->last_date !== null ? substr((string) $row->last_date, 0, 10) : null,
        ];
    }
}
