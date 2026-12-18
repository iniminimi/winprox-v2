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
     *     day_portion?: ?float,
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

        $halfDay = self::isHalfDay($request);

        return DB::transaction(function () use ($tenant, $request, $shiftType, $kind, $from, $to, $halfDay) {
            // Halve dag: de werkdienst blijft staan (hij telt dan voor de helft);
            // alleen andere afwezigheden van die dag maken plaats voor het verlof.
            $scope = fn () => PlannedShift::query()
                ->where('tenant_id', $tenant->id)
                ->where('worker_id', $request->worker_id)
                ->whereDate('work_date', '>=', $from->toDateString())
                ->whereDate('work_date', '<=', $to->toDateString())
                ->when($halfDay, fn ($query) => $query->where('kind', '!=', ShiftTypeKind::Work));

            $existing = $scope()
                ->with('shiftType')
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
                    'day_portion' => PlannedShift::isHalfPortion($shift->day_portion) ? 0.5 : null,
                    ...$shift->glideAttributes(),
                    'description' => $shift->description,
                    'status' => $shift->status->value,
                ];
            }

            $scope()->delete();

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
                    'day_portion' => $halfDay ? 0.5 : null,
                    'break_minutes' => 0,
                    'status' => PlannedShiftStatus::Published,
                ]);
            }

            return $snapshot;
        });
    }

    public static function isHalfDay(AbsenceRequest $request): bool
    {
        return $request->kind === ShiftTypeKind::Leave
            && PlannedShift::isHalfPortion($request->day_portion)
            && $request->date_from->toDateString() === $request->date_to->toDateString();
    }
}
