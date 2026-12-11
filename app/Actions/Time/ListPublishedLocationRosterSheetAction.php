<?php

namespace App\Actions\Time;

use App\Data\Time\TeamRosterSheet;
use App\Enums\ShiftTypeColor;
use App\Models\Location;
use App\Models\PlannedShift;
use App\Models\ShiftType;
use App\Models\Unit;
use App\Models\Worker;
use App\Support\Time\RosterPrintCell;
use App\Support\Time\TimeModuleAccess;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * Maandblad van het teamrooster (PDF voor het gsm-portaal), in de layout
 * van de desktop-afdruk. Zelfde scope als het teamrooster: aan de locatie
 * toegewezen uitvoerders (alle diensten) + invallers met een dienst op die
 * locatie. Alleen gepubliceerde diensten; afwezigheden zonder code.
 * Maanden: de lopende maand (ook voorbije dagen) en de volgende twee.
 */
class ListPublishedLocationRosterSheetAction
{
    public const MONTHS_AHEAD = 2;

    public function handle(int $tenantId, int $locationId, string $cursor, ?string $locale = null): TeamRosterSheet
    {
        TimeModuleAccess::assertEnabledForTenantId($tenantId);

        $locale = $locale ?: app()->getLocale();
        $location = Location::query()
            ->where('tenant_id', $tenantId)
            ->whereKey($locationId)
            ->first(['id', 'name']);
        if ($location === null) {
            throw new InvalidArgumentException('location_not_found');
        }

        $firstMonth = Carbon::today()->startOfMonth();
        $lastMonth = $firstMonth->copy()->addMonthsNoOverflow(self::MONTHS_AHEAD);
        $start = Carbon::parse($cursor)->startOfMonth();
        if ($start->lt($firstMonth)) {
            $start = $firstMonth->copy();
        }
        if ($start->gt($lastMonth)) {
            $start = $lastMonth->copy();
        }
        $end = $start->copy()->endOfMonth();

        $shifts = PlannedShift::query()
            ->publishedForLocationRoster($tenantId, $locationId)
            ->with(['shiftType', 'worker.defaultUnit'])
            ->whereBetween('work_date', [$start->toDateString(), $end->toDateString()])
            ->orderBy('work_date')
            ->orderBy('start_time')
            ->orderBy('id')
            ->get();

        $dates = [];
        $dayNumbers = [];
        $dayLabels = [];
        for ($day = $start->copy(); $day->lte($end); $day->addDay()) {
            $dates[] = $day->toDateString();
            $dayNumbers[] = (int) $day->day;
            $dayLabels[] = $day->copy()->locale($locale)->isoFormat('dd');
        }

        return new TeamRosterSheet(
            monthStart: $start->toDateString(),
            monthLabel: $start->copy()->locale($locale)->translatedFormat('F Y'),
            locationId: (int) $location->id,
            locationName: (string) $location->name,
            dates: $dates,
            dayNumbers: $dayNumbers,
            dayLabels: $dayLabels,
            rows: $this->rows($shifts),
            cells: $this->cells($shifts),
            legend: $this->legend($shifts),
        );
    }

    /**
     * Secties per vaste groep van de uitvoerder (zoals de afdruk), dan
     * "Zonder groep"; binnen een sectie op voornaam, achternaam.
     *
     * @param  Collection<int, PlannedShift>  $shifts
     * @return list<array<string, mixed>>
     */
    private function rows(Collection $shifts): array
    {
        $workers = $shifts->map(fn (PlannedShift $s) => $s->worker)->filter()->unique('id')->values();
        $byUnit = $workers->groupBy(fn (Worker $w) => $w->defaultUnit !== null ? (int) $w->default_unit_id : 0);
        $units = $workers->map(fn (Worker $w) => $w->defaultUnit)->filter()->unique('id')
            ->sortBy(fn (Unit $unit) => sprintf(
                '%s\0%s',
                mb_strtolower(trim((string) $unit->roster_code) !== '' ? (string) $unit->roster_code : 'ÿÿÿ'),
                mb_strtolower((string) $unit->name),
            ))
            ->values();

        $rows = [];
        foreach ($units as $unit) {
            $code = trim((string) $unit->roster_code);
            $rows[] = ['type' => 'section', 'label' => $code !== '' ? $code.' · '.$unit->name : (string) $unit->name];
            array_push($rows, ...$this->workerRows($byUnit->get((int) $unit->id, collect())));
        }
        if ($byUnit->has(0)) {
            $rows[] = ['type' => 'section', 'label' => __('time.schedule.group_ungrouped')];
            array_push($rows, ...$this->workerRows($byUnit->get(0)));
        }

        return $rows;
    }

    /**
     * @param  Collection<int, Worker>  $workers
     * @return list<array<string, mixed>>
     */
    private function workerRows(Collection $workers): array
    {
        return $workers
            ->sortBy(fn (Worker $w) => sprintf('%s\0%s', mb_strtolower((string) $w->first_name), mb_strtolower((string) $w->last_name)))
            ->map(function (Worker $w) {
                $name = Worker::printDisplayName((string) $w->first_name, (string) $w->last_name);

                return [
                    'type' => 'worker',
                    'worker_id' => (int) $w->id,
                    'name' => $name !== '' ? $name : $w->displayName(),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Werkdiensten zoals op de afdruk; een dag met alleen afwezigheid wordt
     * een neutrale "afwezig"-cel (geen code: ziekte of verlof blijft privé).
     *
     * @param  Collection<int, PlannedShift>  $shifts
     * @return array<string, array{display: string, color: string, multi: bool, absent: bool}>
     */
    private function cells(Collection $shifts): array
    {
        $cells = [];
        foreach ($shifts->groupBy(fn (PlannedShift $s) => $s->worker_id.':'.$s->work_date->toDateString()) as $key => $blocks) {
            $work = $blocks->reject(fn (PlannedShift $s) => $s->kind->isAbsence())->values();
            if ($work->isEmpty()) {
                $cells[$key] = ['display' => '', 'color' => ShiftTypeColor::None->value, 'multi' => false, 'absent' => true];

                continue;
            }

            $multi = $work->count() > 1;
            $raw = $multi
                ? $work->map(fn (PlannedShift $s) => str_replace(':', '', $s->displayValue()))->implode(' · ')
                : $work->first()->displayValue();
            $type = $work->first()->shiftType;
            $color = ($type !== null && $type->is_active) ? $type->color : ShiftTypeColor::freeTime();

            $cells[$key] = [
                'display' => RosterPrintCell::display($raw, $multi),
                'color' => $color->value,
                'multi' => $multi,
                'absent' => false,
            ];
        }

        return $cells;
    }

    /**
     * Legende: alleen de werkcodes die op dit blad staan.
     *
     * @param  Collection<int, PlannedShift>  $shifts
     * @return list<array{code: string, hours: string, color: string}>
     */
    private function legend(Collection $shifts): array
    {
        return $shifts
            ->reject(fn (PlannedShift $s) => $s->kind->isAbsence())
            ->map(fn (PlannedShift $s) => $s->shiftType)
            ->filter(fn (?ShiftType $type) => $type !== null && $type->is_active && $type->kind->isWork())
            ->unique('id')
            ->sortBy(fn (ShiftType $type) => mb_strtolower((string) $type->code))
            ->map(fn (ShiftType $type) => [
                'code' => (string) $type->code,
                'hours' => $type->start_time !== null && $type->end_time !== null
                    ? ShiftType::formatTime($type->start_time).'–'.ShiftType::formatTime($type->end_time)
                    : '',
                'color' => $type->color->value,
            ])
            ->values()
            ->all();
    }
}
