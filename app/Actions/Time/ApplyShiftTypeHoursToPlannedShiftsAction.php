<?php

namespace App\Actions\Time;

use App\Enums\PlannedShiftStatus;
use App\Enums\RosterRestorePointSource;
use App\Enums\ShiftTypeKind;
use App\Events\Time\ShiftTypeHoursApplied;
use App\Exceptions\RosterValidationException;
use App\Models\PlannedShift;
use App\Models\ShiftType;
use App\Models\Tenant;
use App\Support\Time\RosterHistoryLock;
use App\Support\Time\TimeModuleAccess;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Geeft geplande diensten van één werktype vanaf een datum opnieuw de
 * uren, pauze en glijvensters van dat type. Verleden dagen blijven
 * vergrendeld. Looncode, notitie en groep van een dienst blijven staan.
 * Een dienst die met de nieuwe uren een ander blok van dezelfde uitvoerder
 * op die dag zou raken, wordt overgeslagen. Gewijzigde diensten worden
 * concept; vooraf komt er een herstelpunt.
 */
class ApplyShiftTypeHoursToPlannedShiftsAction
{
    public function __construct(
        private AssertPlannedShiftNoOverlapAction $overlap,
        private RecordRosterRestorePointAction $recordRestorePoint,
    ) {}

    /**
     * @param  list<int>|null  $actorLocationIds  null = alle locaties
     * @return array{
     *     updated: int,
     *     days: int,
     *     workers: int,
     *     from: string,
     *     skipped: list<array{worker_id: int, worker: string, date: string}>,
     *     restore_point_id: ?int
     * }
     */
    public function handle(Tenant $tenant, ShiftType $type, string $fromDate, ?int $actorUserId, ?array $actorLocationIds = null): array
    {
        TimeModuleAccess::assertEnabledForTenantId((int) $tenant->id);

        $from = Carbon::parse($fromDate)->toDateString();
        RosterHistoryLock::assertWritableDate($from);

        if ((int) $type->tenant_id !== (int) $tenant->id) {
            throw new RosterValidationException('time.schedule.errors.unknown_code');
        }

        $empty = ['updated' => 0, 'days' => 0, 'workers' => 0, 'from' => $from, 'skipped' => [], 'restore_point_id' => null];
        if ($type->kind !== ShiftTypeKind::Work || $type->start_time === null || $type->end_time === null) {
            return $empty;
        }

        $target = [
            'start_time' => ShiftType::formatTime($type->start_time),
            'end_time' => ShiftType::formatTime($type->end_time),
            'break_minutes' => (int) $type->break_minutes,
            ...$type->glideSnapshot(),
        ];
        $hasGlide = $type->hasGlide();

        return DB::transaction(function () use ($tenant, $type, $from, $actorUserId, $actorLocationIds, $target, $hasGlide, $empty): array {
            $candidates = PlannedShift::query()
                ->with('worker')
                ->where('tenant_id', $tenant->id)
                ->where('shift_type_id', $type->id)
                ->where('work_date', '>=', $from)
                ->when($actorLocationIds !== null, fn ($query) => $query->whereHas(
                    'worker',
                    fn ($workers) => $workers->visibleForLocations($actorLocationIds ?: [0]),
                ))
                ->lockForUpdate()
                ->get()
                ->filter(fn (PlannedShift $shift): bool => $this->differs($shift, $target))
                ->values();
            if ($candidates->isEmpty()) {
                return $empty;
            }

            $candidateIds = $candidates->pluck('id')->map(fn ($id) => (int) $id)->flip();
            $days = $this->daysOf($tenant, $candidates);

            $changed = [];
            $skipped = [];
            foreach ($candidates as $shift) {
                $key = $this->key($shift);
                $others = $days->get($key, collect())->reject(fn (PlannedShift $other) => (int) $other->id === (int) $shift->id);
                $clash = $others->contains(function (PlannedShift $other) use ($shift, $target, $candidateIds, $hasGlide): bool {
                    if ($hasGlide && $other->kind === ShiftTypeKind::Work) {
                        return true;
                    }
                    $otherHours = $candidateIds->has((int) $other->id)
                        ? ['start' => $target['start_time'], 'end' => $target['end_time']]
                        : ['start' => ShiftType::formatTime($other->start_time), 'end' => ShiftType::formatTime($other->end_time)];
                    if ($other->kind === ShiftTypeKind::Work && ($otherHours['start'] === '' || $otherHours['end'] === '')) {
                        return false;
                    }

                    return $this->overlap->overlaps(
                        ['start' => $target['start_time'], 'end' => $target['end_time'], 'kind' => ShiftTypeKind::Work->value],
                        ['start' => $otherHours['start'], 'end' => $otherHours['end'], 'kind' => $other->kind->value],
                    );
                });

                if ($clash) {
                    $skipped[] = [
                        'worker_id' => (int) $shift->worker_id,
                        'worker' => $shift->worker?->displayName() ?? '',
                        'date' => $shift->work_date->toDateString(),
                    ];

                    continue;
                }
                $changed[] = $shift;
            }

            if ($changed === []) {
                return [...$empty, 'skipped' => $skipped];
            }

            $scope = [];
            $before = [];
            foreach ($changed as $shift) {
                $key = $this->key($shift);
                if (isset($scope[$key])) {
                    continue;
                }
                $scope[$key] = ['worker_id' => (int) $shift->worker_id, 'date' => $shift->work_date->toDateString()];
                foreach ($days->get($key, collect()) as $row) {
                    $before[] = $row;
                }
            }
            $point = $this->recordRestorePoint->handle(
                $tenant,
                $actorUserId,
                RosterRestorePointSource::ShiftType,
                array_values($scope),
                $this->recordRestorePoint->capture($before),
            );

            foreach ($changed as $shift) {
                $shift->fill($target);
                $shift->status = PlannedShiftStatus::Draft;
                $shift->save();
            }

            $dates = array_values(array_unique(array_map(fn (array $item) => $item['date'], $scope)));
            sort($dates);
            $workerIds = array_values(array_unique(array_map(fn (array $item) => $item['worker_id'], $scope)));
            sort($workerIds);

            event(new ShiftTypeHoursApplied(
                shiftType: $type,
                actorUserId: $actorUserId,
                from: $from,
                plannedShiftIds: array_map(fn (PlannedShift $shift) => (int) $shift->id, $changed),
                workerIds: $workerIds,
                dates: $dates,
                skipped: count($skipped),
            ));

            return [
                'updated' => count($changed),
                'days' => count($dates),
                'workers' => count($workerIds),
                'from' => $from,
                'skipped' => $skipped,
                'restore_point_id' => $point?->id !== null ? (int) $point->id : null,
            ];
        });
    }

    /**
     * Alle blokken op de dagen van de kandidaten, per uitvoerder en dag.
     *
     * @param  Collection<int, PlannedShift>  $candidates
     * @return Collection<string, Collection<int, PlannedShift>>
     */
    private function daysOf(Tenant $tenant, Collection $candidates): Collection
    {
        $wanted = $candidates->mapWithKeys(fn (PlannedShift $shift) => [$this->key($shift) => true]);

        return PlannedShift::query()
            ->with(['shiftType', 'worker'])
            ->where('tenant_id', $tenant->id)
            ->whereIn('worker_id', $candidates->pluck('worker_id')->unique()->values()->all())
            ->whereDate('work_date', '>=', $candidates->min(fn (PlannedShift $shift) => $shift->work_date->toDateString()))
            ->whereDate('work_date', '<=', $candidates->max(fn (PlannedShift $shift) => $shift->work_date->toDateString()))
            ->lockForUpdate()
            ->get()
            ->filter(fn (PlannedShift $shift) => $wanted->has($this->key($shift)))
            ->groupBy(fn (PlannedShift $shift) => $this->key($shift));
    }

    private function key(PlannedShift $shift): string
    {
        return ((int) $shift->worker_id).':'.$shift->work_date->toDateString();
    }

    /**
     * @param  array<string, mixed>  $target
     */
    private function differs(PlannedShift $shift, array $target): bool
    {
        foreach ($target as $field => $value) {
            $current = in_array($field, ['break_minutes', 'planned_minutes'], true)
                ? ($shift->{$field} !== null ? (int) $shift->{$field} : ($field === 'break_minutes' ? 0 : null))
                : ($shift->{$field} !== null && $shift->{$field} !== '' ? ShiftType::formatTime($shift->{$field}) : null);
            if ($current !== $value) {
                return true;
            }
        }

        return false;
    }
}
