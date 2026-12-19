<?php

namespace App\Actions\Time;

use App\Data\Time\WorkerOverview;
use App\Enums\PlannedShiftStatus;
use App\Enums\ShiftTypeKind;
use App\Models\PlannedShift;
use App\Models\Tenant;
use App\Models\Worker;
use Carbon\CarbonImmutable;

/**
 * Mijn overzicht op het gsm-portaal. Uren en recup zijn één pot: `today` is de kolom
 * Vandaag bij Overuren, `total` de kolom Totaal (wat nog op te nemen is). Verlof komt
 * uit WorkerLeaveBalanceAction. Ziekte en andere afwezigheden tellen de gepubliceerde
 * dagen van het kalenderjaar: hele dag 1, halve dag of blok met uren 0,5, hoogstens 1
 * per datum (zelfde regel als verlof).
 */
class ShowWorkerOverviewAction
{
    public function __construct(
        private WorkerRecupBalanceAction $overtime,
        private WorkerLeaveBalanceAction $leave,
    ) {}

    public function handle(Tenant $tenant, Worker $worker, ?CarbonImmutable $today = null): WorkerOverview
    {
        $timezone = (string) config('app.timezone');
        $today = ($today ?? CarbonImmutable::now($timezone))->timezone($timezone);
        $year = (int) $today->year;
        $workerId = (int) $worker->id;

        // Gooit worker_tenant_mismatch of time_module_disabled vóór er iets gelezen wordt.
        $overtime = $this->overtime->untilToday($tenant, $worker, $today);

        $sick = [];
        $others = [];
        $labels = [];
        $shifts = PlannedShift::query()
            ->with('shiftType')
            ->where('tenant_id', $tenant->id)
            ->where('worker_id', $workerId)
            ->whereIn('kind', [ShiftTypeKind::Sick, ShiftTypeKind::Other])
            ->where('status', PlannedShiftStatus::Published)
            ->whereDate('work_date', '>=', sprintf('%d-01-01', $year))
            ->whereDate('work_date', '<=', sprintf('%d-12-31', $year))
            ->orderBy('work_date')
            ->get();

        foreach ($shifts as $shift) {
            $date = $shift->work_date->toDateString();
            $halves = PlannedShift::isHalfPortion($shift->day_portion)
                || ($shift->start_time !== null && $shift->end_time !== null) ? 1 : 2;

            if ($shift->kind === ShiftTypeKind::Sick) {
                $sick[$date] = min(2, ($sick[$date] ?? 0) + $halves);

                continue;
            }

            $typeId = (int) $shift->shift_type_id;
            $labels[$typeId] = $shift->shiftType?->label;
            $others[$typeId][$date] = min(2, ($others[$typeId][$date] ?? 0) + $halves);
        }

        $otherRows = [];
        foreach ($others as $typeId => $dates) {
            $otherRows[] = ['label' => $labels[$typeId], 'halves' => array_sum($dates)];
        }

        return new WorkerOverview(
            year: $year,
            overtime: $overtime,
            leave: $this->leave->handle($tenant, [$workerId], $year)[$workerId],
            sickHalves: array_sum($sick),
            others: $otherRows,
        );
    }
}
