<?php

namespace App\Actions\Time;

use App\Enums\PlannedShiftStatus;
use App\Enums\ShiftTypeKind;
use App\Models\AbsenceRequest;
use App\Models\PlannedShift;
use App\Models\ShiftType;
use App\Models\Tenant;
use App\Support\Time\TimeModuleAccess;
use Illuminate\Support\Facades\DB;

class RestoreAbsenceDaysToRosterAction
{
    public function handle(Tenant $tenant, AbsenceRequest $request): void
    {
        TimeModuleAccess::assertEnabledForTenantId((int) $tenant->id);

        $from = $request->date_from->toDateString();
        $to = $request->date_to->toDateString();
        $snapshot = is_array($request->replaced_shifts) ? $request->replaced_shifts : [];

        // Halve dag: de werkdienst bleef bij goedkeuring staan, dus alleen de
        // afwezigheden van die dag gaan weg. Een oudere momentopname met de
        // werkdienst erin (goedgekeurd vóór deze regel) komt gewoon terug.
        $halfDay = ApplyAbsenceDaysToRosterAction::isHalfDay($request);

        DB::transaction(function () use ($tenant, $request, $from, $to, $snapshot, $halfDay): void {
            PlannedShift::query()
                ->where('tenant_id', $tenant->id)
                ->where('worker_id', $request->worker_id)
                ->whereDate('work_date', '>=', $from)
                ->whereDate('work_date', '<=', $to)
                ->when($halfDay, fn ($query) => $query->where('kind', '!=', ShiftTypeKind::Work))
                ->delete();

            foreach ($snapshot as $row) {
                if (! is_array($row) || ! isset($row['date'])) {
                    continue;
                }

                $kind = ShiftTypeKind::tryFrom((string) ($row['kind'] ?? '')) ?? ShiftTypeKind::Work;
                $status = PlannedShiftStatus::tryFrom((string) ($row['status'] ?? ''))
                    ?? PlannedShiftStatus::Published;

                PlannedShift::query()->create([
                    'tenant_id' => $tenant->id,
                    'worker_id' => $request->worker_id,
                    'work_date' => $row['date'],
                    'shift_type_id' => $row['shift_type_id'] ?? null,
                    'payroll_code_id' => $row['payroll_code_id'] ?? null,
                    'kind' => $kind,
                    'unit_id' => $row['unit_id'] ?? null,
                    'unit_code' => $row['unit_code'] ?? null,
                    'unit_name' => $row['unit_name'] ?? null,
                    'location_id' => $row['location_id'] ?? null,
                    'start_time' => $row['start'] ?? null,
                    'end_time' => $row['end'] ?? null,
                    'break_minutes' => (int) ($row['break_minutes'] ?? 0),
                    'day_portion' => PlannedShift::isHalfPortion($row['day_portion'] ?? null) ? 0.5 : null,
                    // Oudere snapshots hebben geen glijvelden: dan een vaste dienst.
                    ...array_map(
                        fn ($value) => $value === '' ? null : $value,
                        array_intersect_key($row, ShiftType::emptyGlide()) + ShiftType::emptyGlide(),
                    ),
                    'description' => $row['description'] ?? null,
                    'status' => $status,
                ]);
            }
        });
    }
}
