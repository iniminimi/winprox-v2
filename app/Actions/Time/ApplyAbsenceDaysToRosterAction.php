<?php

namespace App\Actions\Time;

use App\Enums\PlannedShiftStatus;
use App\Enums\ShiftTypeKind;
use App\Models\AbsenceRequest;
use App\Models\PlannedShift;
use App\Models\ShiftType;
use App\Models\Tenant;
use App\Support\Time\TimeModuleAccess;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class ApplyAbsenceDaysToRosterAction
{
    /**
     * @return list<array{
     *     date: string,
     *     planned_shift_id: int,
     *     kind: string,
     *     code: ?string,
     *     label: ?string,
     *     start: ?string,
     *     end: ?string,
     *     shift_type_id: ?int,
     *     payroll_code_id: ?int,
     *     unit_id: ?int,
     *     unit_code: ?string,
     *     unit_name: ?string,
     *     location_id: ?int,
     *     break_minutes: int,
     *     glide_in_start?: ?string,
     *     glide_in_end?: ?string,
     *     glide_break_start?: ?string,
     *     glide_break_end?: ?string,
     *     glide_out_start?: ?string,
     *     glide_out_end?: ?string,
     *     planned_minutes?: ?int,
     *     description: ?string,
     *     status: string
     * }>
     */
    public function handle(Tenant $tenant, AbsenceRequest $request): array
    {
        TimeModuleAccess::assertEnabledForTenantId((int) $tenant->id);

        $shiftType = $request->shiftType;
        if (! $shiftType instanceof ShiftType) {
            throw new \InvalidArgumentException('no_shift_type');
        }

        $kind = $request->kind;
        if (! $kind instanceof ShiftTypeKind || ! $kind->isRequestableAbsence()) {
            throw new \InvalidArgumentException('invalid_kind');
        }

        $from = CarbonImmutable::parse($request->date_from->toDateString())->startOfDay();
        $to = CarbonImmutable::parse($request->date_to->toDateString())->startOfDay();

        return DB::transaction(function () use ($tenant, $request, $shiftType, $kind, $from, $to) {
            $existing = PlannedShift::query()
                ->with('shiftType')
                ->where('tenant_id', $tenant->id)
                ->where('worker_id', $request->worker_id)
                ->whereDate('work_date', '>=', $from->toDateString())
                ->whereDate('work_date', '<=', $to->toDateString())
                ->orderBy('work_date')
                ->orderBy('id')
                ->get();

            $snapshot = [];
            foreach ($existing as $shift) {
                $snapshot[] = [
                    'date' => $shift->work_date->toDateString(),
                    'planned_shift_id' => (int) $shift->id,
                    'kind' => $shift->kind->value,
                    'code' => $shift->shiftType?->code,
                    'label' => $shift->shiftType?->label,
                    'start' => $shift->start_time,
                    'end' => $shift->end_time,
                    'shift_type_id' => $shift->shift_type_id !== null ? (int) $shift->shift_type_id : null,
                    'payroll_code_id' => $shift->payroll_code_id !== null ? (int) $shift->payroll_code_id : null,
                    'unit_id' => $shift->unit_id !== null ? (int) $shift->unit_id : null,
                    'unit_code' => $shift->unit_code,
                    'unit_name' => $shift->unit_name,
                    'location_id' => $shift->location_id !== null ? (int) $shift->location_id : null,
                    'break_minutes' => (int) $shift->break_minutes,
                    ...$shift->glideAttributes(),
                    'description' => $shift->description,
                    'status' => $shift->status->value,
                ];
            }

            PlannedShift::query()
                ->where('tenant_id', $tenant->id)
                ->where('worker_id', $request->worker_id)
                ->whereDate('work_date', '>=', $from->toDateString())
                ->whereDate('work_date', '<=', $to->toDateString())
                ->delete();

            for ($day = $from; $day->lte($to); $day = $day->addDay()) {
                PlannedShift::query()->create([
                    'tenant_id' => $tenant->id,
                    'worker_id' => $request->worker_id,
                    'work_date' => $day->toDateString(),
                    'shift_type_id' => $shiftType->id,
                    'payroll_code_id' => $request->payroll_code_id,
                    'kind' => $kind,
                    'unit_id' => null,
                    'unit_code' => null,
                    'unit_name' => null,
                    'location_id' => null,
                    'start_time' => null,
                    'end_time' => null,
                    'day_portion' => $this->isHalfDay($request) ? 0.5 : null,
                    'break_minutes' => 0,
                    'status' => PlannedShiftStatus::Published,
                ]);
            }

            return $snapshot;
        });
    }

    private function isHalfDay(AbsenceRequest $request): bool
    {
        return $request->day_portion !== null
            && (int) round(((float) $request->day_portion) * 2) === 1
            && $request->date_from->toDateString() === $request->date_to->toDateString();
    }
}
