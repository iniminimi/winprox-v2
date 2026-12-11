<?php

namespace App\Actions\Time;

use App\Enums\ShiftTypeKind;
use App\Models\PlannedShift;
use App\Models\Tenant;

/**
 * Welke van deze roosterblokken een afwezigheid zonder looncode zijn op of
 * na de startdatum van de plicht. Voor het venster na een bewaring: alleen
 * de blokken die in die bewaring gewijzigd zijn.
 */
class ListMissingPayrollCodesAction
{
    /**
     * @param  list<int>  $plannedShiftIds
     * @return list<array{id: int, worker_id: int, worker_name: string, date: string, kind: string, type_code: ?string, type_label: ?string}>
     */
    public function handle(Tenant $tenant, array $plannedShiftIds): array
    {
        $from = $tenant->payrollCodesRequiredFrom();
        $ids = array_values(array_unique(array_map('intval', $plannedShiftIds)));
        if ($from === null || $ids === []) {
            return [];
        }

        return PlannedShift::query()
            ->with(['worker:id,first_name,last_name', 'shiftType:id,code,label'])
            ->where('tenant_id', $tenant->id)
            ->whereIn('id', $ids)
            ->where('kind', '!=', ShiftTypeKind::Work->value)
            ->whereNull('payroll_code_id')
            ->whereDate('work_date', '>=', $from)
            ->orderBy('work_date')
            ->orderBy('worker_id')
            ->orderBy('id')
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
    }
}
