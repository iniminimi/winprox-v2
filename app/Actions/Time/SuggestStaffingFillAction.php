<?php

namespace App\Actions\Time;

use App\Enums\AbsenceRequestStatus;
use App\Enums\ShiftTypeKind;
use App\Enums\StaffingFillReason;
use App\Models\AbsenceRequest;
use App\Models\Location;
use App\Models\PlannedShift;
use App\Models\ShiftType;
use App\Models\Tenant;
use App\Models\Unit;
use App\Models\Worker;
use App\Models\WorkerWeekdayMinute;
use App\Support\Time\RosterHistoryLock;
use App\Support\Time\TimeModuleAccess;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Kandidaten om één tekort tegenover de minimumbezetting aan te vullen
 * (datum × locatie × diensttype). Alleen uitvoerders uit het getoonde
 * rooster (`scopeWorkerIds`) komen in aanmerking.
 *
 * Nooit voorgesteld: inactief, mag niet klokken op de locatie, die dag al
 * een blok (ook afwezigheid of poolblok), goedgekeurde of open
 * afwezigheidsaanvraag, een weekdag op 0 minuten, of een plaatsing die niet
 * bij deze locatie zou meetellen.
 *
 * Rang: 1) vaste groep op de locatie → 2) toegewezen aan de locatie → 3) rest;
 * daarbinnen de meeste resterende weekminuten, dan de naam.
 * Weekdoel = weekpatroon op de dagen zonder afwezigheid, zonder patroon het
 * weekcontract. Resterend = weekdoel − geplande werkminuten van die week.
 */
class SuggestStaffingFillAction
{
    /**
     * @param  list<int>  $scopeWorkerIds
     * @param  list<int>|null  $actorLocationIds  null = alle locaties
     * @return array{reason: ?StaffingFillReason, candidates: list<array{worker_id: int, name: string, tier: int, unit_id: ?int, unit_code: ?string, remaining_minutes: int}>}
     */
    public function handle(
        Tenant $tenant,
        string $date,
        int $locationId,
        int $shiftTypeId,
        array $scopeWorkerIds,
        ?array $actorLocationIds = null,
    ): array {
        TimeModuleAccess::assertEnabledForTenantId((int) $tenant->id);

        $date = Carbon::parse($date)->toDateString();
        if (RosterHistoryLock::isLockedDate($date)) {
            return ['reason' => StaffingFillReason::Locked, 'candidates' => []];
        }

        $location = Location::query()
            ->where('tenant_id', $tenant->id)
            ->when($actorLocationIds !== null, fn ($q) => $q->whereIn('id', $actorLocationIds ?: [0]))
            ->find($locationId);
        $type = ShiftType::query()
            ->where('tenant_id', $tenant->id)
            ->where('is_active', true)
            ->where('kind', ShiftTypeKind::Work->value)
            ->find($shiftTypeId);
        if (! $location instanceof Location || ! $type instanceof ShiftType) {
            return ['reason' => StaffingFillReason::Unavailable, 'candidates' => []];
        }

        $scopeWorkerIds = array_values(array_unique(array_map('intval', $scopeWorkerIds)));

        /** @var Collection<int, Worker> $workers */
        $workers = Worker::query()
            ->with(['team', 'locations', 'defaultUnit', 'tenant'])
            ->where('tenant_id', $tenant->id)
            ->where('is_active', true)
            ->whereIn('id', $scopeWorkerIds ?: [0])
            ->get()
            ->filter(fn (Worker $worker) => $worker->canClockAt((int) $location->id))
            ->values();

        if ($workers->isEmpty()) {
            return ['reason' => StaffingFillReason::NobodyAllowed, 'candidates' => []];
        }

        $ids = $workers->pluck('id')->map(fn ($id) => (int) $id)->all();
        $busy = array_flip(PlannedShift::query()
            ->where('tenant_id', $tenant->id)
            ->whereIn('worker_id', $ids)
            ->whereDate('work_date', $date)
            ->pluck('worker_id')
            ->map(fn ($id) => (int) $id)
            ->all());
        $absent = array_flip($this->absentWorkerIds((int) $tenant->id, $ids, $date));
        $weekday = (int) Carbon::parse($date)->dayOfWeekIso;
        $patterns = $this->patterns((int) $tenant->id, $ids);

        $units = Unit::query()
            ->where('tenant_id', $tenant->id)
            ->where('location_id', $location->id)
            ->where('is_active', true)
            ->whereNotNull('roster_code')
            ->where('roster_code', '!=', '')
            ->orderBy('roster_code')
            ->get();

        $free = $workers->filter(function (Worker $worker) use ($busy, $absent, $patterns, $weekday) {
            $id = (int) $worker->id;
            if (isset($busy[$id]) || isset($absent[$id])) {
                return false;
            }

            return ! (isset($patterns[$id][$weekday]) && $patterns[$id][$weekday] === 0);
        })->values();

        if ($free->isEmpty()) {
            return ['reason' => StaffingFillReason::NobodyFree, 'candidates' => []];
        }

        $remaining = $this->remainingWeekMinutes((int) $tenant->id, $free, $patterns, $date);

        $candidates = [];
        foreach ($free as $worker) {
            // Geen groep bijzetten als de dienst zonder groep al op deze
            // locatie telt (eigen vaste groep of enige locatie): zo ziet de
            // cel eruit alsof de planner zelf de code typte.
            $unit = $this->countsWithoutUnit($worker, (int) $location->id)
                ? null
                : $this->placementUnit($worker, $units, (int) $location->id);
            if ($unit === null && ! $this->countsWithoutUnit($worker, (int) $location->id)) {
                continue;
            }

            $tier = 3;
            if ($worker->defaultUnit !== null && (int) $worker->defaultUnit->location_id === (int) $location->id) {
                $tier = 1;
            } elseif (! $worker->clocksAllLocations()
                && in_array((int) $location->id, $worker->locations->pluck('id')->map(fn ($id) => (int) $id)->all(), true)) {
                $tier = 2;
            }

            $candidates[] = [
                'worker_id' => (int) $worker->id,
                'name' => $worker->displayName(),
                'tier' => $tier,
                'unit_id' => $unit?->id !== null ? (int) $unit->id : null,
                'unit_code' => $unit?->roster_code ?? $worker->defaultUnit?->roster_code,
                'remaining_minutes' => $remaining[(int) $worker->id] ?? 0,
            ];
        }

        if ($candidates === []) {
            return ['reason' => StaffingFillReason::NoGroup, 'candidates' => []];
        }

        usort($candidates, fn (array $a, array $b) => [$a['tier'], -$a['remaining_minutes'], $a['name']]
            <=> [$b['tier'], -$b['remaining_minutes'], $b['name']]);

        return ['reason' => null, 'candidates' => $candidates];
    }

    /**
     * De groep waarin de nieuwe dienst komt: de vaste groep als die op de
     * locatie ligt, anders de eerste roostergroep van de locatie.
     *
     * @param  Collection<int, Unit>  $units
     */
    public function placementUnit(Worker $worker, Collection $units, int $locationId): ?Unit
    {
        $default = $worker->defaultUnit;
        if ($default !== null
            && (int) $default->location_id === $locationId
            && $units->contains(fn (Unit $unit) => (int) $unit->id === (int) $default->id)) {
            return $default;
        }

        return $units->first();
    }

    /**
     * Zonder groep telt een dienst via de vaste groep, anders via exact één
     * toegewezen locatie (zelfde regel als het tekortenoverzicht).
     */
    private function countsWithoutUnit(Worker $worker, int $locationId): bool
    {
        if ($worker->defaultUnit !== null) {
            return (int) $worker->defaultUnit->location_id === $locationId;
        }

        $assigned = $worker->locations->pluck('id')->map(fn ($id) => (int) $id)->all();

        return $assigned === [$locationId];
    }

    /**
     * @param  list<int>  $workerIds
     * @return list<int>
     */
    private function absentWorkerIds(int $tenantId, array $workerIds, string $date): array
    {
        return AbsenceRequest::query()
            ->where('tenant_id', $tenantId)
            ->whereIn('worker_id', $workerIds ?: [0])
            ->whereIn('status', [AbsenceRequestStatus::Approved->value, AbsenceRequestStatus::Pending->value])
            ->whereDate('date_from', '<=', $date)
            ->whereDate('date_to', '>=', $date)
            ->pluck('worker_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * @param  list<int>  $workerIds
     * @return array<int, array<int, int>> worker_id => [iso-weekdag => minuten]
     */
    private function patterns(int $tenantId, array $workerIds): array
    {
        $patterns = [];
        foreach (WorkerWeekdayMinute::query()
            ->where('tenant_id', $tenantId)
            ->whereIn('worker_id', $workerIds ?: [0])
            ->get(['worker_id', 'weekday', 'minutes']) as $row) {
            $patterns[(int) $row->worker_id][(int) $row->weekday] = (int) $row->minutes;
        }

        return $patterns;
    }

    /**
     * @param  Collection<int, Worker>  $workers
     * @param  array<int, array<int, int>>  $patterns
     * @return array<int, int>
     */
    private function remainingWeekMinutes(int $tenantId, Collection $workers, array $patterns, string $date): array
    {
        $monday = Carbon::parse($date)->startOfWeek(Carbon::MONDAY);
        $from = $monday->toDateString();
        $to = $monday->copy()->addDays(6)->toDateString();
        $ids = $workers->pluck('id')->map(fn ($id) => (int) $id)->all();

        $planned = [];
        $absentDays = [];
        foreach (PlannedShift::query()
            ->where('tenant_id', $tenantId)
            ->whereIn('worker_id', $ids ?: [0])
            ->whereBetween('work_date', [$from, $to])
            ->get(['worker_id', 'work_date', 'kind', 'start_time', 'end_time', 'break_minutes']) as $shift) {
            $id = (int) $shift->worker_id;
            if ($shift->kind->isAbsence()) {
                $absentDays[$id][(int) $shift->work_date->dayOfWeekIso] = true;

                continue;
            }
            if ($shift->start_time === null || $shift->end_time === null) {
                continue;
            }
            $span = ShiftType::timeToMinutes((string) $shift->end_time) - ShiftType::timeToMinutes((string) $shift->start_time);
            $planned[$id] = ($planned[$id] ?? 0) + max(0, $span - (int) $shift->break_minutes);
        }

        $remaining = [];
        foreach ($workers as $worker) {
            $id = (int) $worker->id;
            if (isset($patterns[$id])) {
                $target = 0;
                foreach ($patterns[$id] as $weekday => $minutes) {
                    if (! isset($absentDays[$id][$weekday])) {
                        $target += $minutes;
                    }
                }
            } else {
                $target = $worker->weekly_contract_minutes ?? Worker::DEFAULT_WEEKLY_CONTRACT_MINUTES;
            }
            $remaining[$id] = (int) $target - ($planned[$id] ?? 0);
        }

        return $remaining;
    }
}
