<?php

namespace App\Actions\Time;

use App\Data\Time\FillStaffingGapData;
use App\Data\Time\SavePlannedDayData;
use App\Exceptions\RosterValidationException;
use App\Models\PlannedShift;
use App\Models\Tenant;
use Illuminate\Support\Facades\DB;

/**
 * Vult één tekort aan met een gekozen uitvoerder: één concept-dienst van het
 * diensttype, in de groep van de locatie. De uitvoerder moet op dat moment
 * nog een geldige kandidaat zijn (SuggestStaffingFillAction); de dag wordt
 * onder slot opnieuw als leeg gecontroleerd, zodat werk van een collega
 * nooit stil verdwijnt. Opslaan, herstelpunt, overlap, glijvensters en het
 * historie-slot lopen via SavePlannedDayAction.
 */
class FillStaffingGapAction
{
    public function __construct(
        private SuggestStaffingFillAction $suggest,
        private SavePlannedDayAction $saveDay,
    ) {}

    /**
     * @param  list<int>|null  $actorLocationIds
     */
    public function handle(Tenant $tenant, FillStaffingGapData $data, ?int $actorUserId, ?array $actorLocationIds = null): PlannedShift
    {
        $result = $this->suggest->handle(
            $tenant,
            $data->date,
            $data->locationId,
            $data->shiftTypeId,
            $data->scopeWorkerIds,
            $actorLocationIds,
        );

        $candidate = collect($result['candidates'])->firstWhere('worker_id', $data->workerId);
        if ($candidate === null) {
            throw new RosterValidationException('time.schedule.fill.errors.not_available');
        }

        return DB::transaction(function () use ($tenant, $data, $candidate, $actorUserId, $actorLocationIds) {
            $taken = PlannedShift::query()
                ->where('tenant_id', $tenant->id)
                ->where('worker_id', $data->workerId)
                ->whereDate('work_date', $data->date)
                ->lockForUpdate()
                ->exists();
            if ($taken) {
                throw new RosterValidationException('time.schedule.fill.errors.not_available');
            }

            $this->saveDay->handle(
                $tenant,
                new SavePlannedDayData($data->workerId, $data->date, [[
                    'shift_type_id' => $data->shiftTypeId,
                    'unit_id' => $candidate['unit_id'],
                ]]),
                $actorUserId,
                $actorLocationIds,
            );

            return PlannedShift::query()
                ->where('tenant_id', $tenant->id)
                ->where('worker_id', $data->workerId)
                ->whereDate('work_date', $data->date)
                ->sole();
        });
    }
}
