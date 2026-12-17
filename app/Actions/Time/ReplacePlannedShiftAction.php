<?php

namespace App\Actions\Time;

use App\Enums\ShiftTypeKind;
use App\Events\Time\ScheduleSaved;
use App\Exceptions\RosterValidationException;
use App\Models\PayrollCode;
use App\Models\PlannedShift;
use App\Models\ShiftType;
use App\Models\Tenant;
use App\Models\Worker;
use App\Support\Time\RosterBlockNormalizer;
use App\Support\Time\RosterHistoryLock;
use App\Support\Time\TimeModuleAccess;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Directe vervanging zonder afwezigheidsaanvraag ("ziek vanochtend").
 * De originele blokken worden op dezelfde rij omgezet naar een afwezigheidstype
 * (identiteit behouden → geen `missing` in de attendance, unit-snapshot leeg).
 * De vervanger krijgt per blok een nieuw werkblok met hetzelfde tijdslot,
 * dezelfde locatie en dezelfde unit. Geen link-kolom in v1.
 */
class ReplacePlannedShiftAction
{
    public function __construct(
        private SuggestReplacementAction $suggest,
        private AssertPlannedShiftNoOverlapAction $assertNoOverlap,
        private AssertSingleGlideWorkBlockAction $assertGlide,
        private NotifyWorkersRosterChangedAction $notifyChanged,
    ) {}

    /**
     * @param  list<int>  $plannedShiftIds  werkblokken van dezelfde worker×dag
     * @return array{converted: int, created: list<PlannedShift>}
     */
    public function handle(
        Tenant $tenant,
        array $plannedShiftIds,
        int $replacementWorkerId,
        int $absenceShiftTypeId,
        ?int $actorUserId = null,
    ): array {
        TimeModuleAccess::assertEnabledForTenantId((int) $tenant->id);

        $absenceType = ShiftType::query()
            ->where('tenant_id', $tenant->id)
            ->where('id', $absenceShiftTypeId)
            ->where('is_active', true)
            ->first();
        if (! $absenceType instanceof ShiftType || ! $absenceType->kind->isAbsence()) {
            throw new RosterValidationException('time.schedule.errors.replacement_no_absence_type');
        }

        $replacement = Worker::query()
            ->where('tenant_id', $tenant->id)
            ->where('id', $replacementWorkerId)
            ->where('is_active', true)
            ->first();
        if (! $replacement instanceof Worker) {
            throw new RosterValidationException('time.schedule.errors.unknown_worker');
        }

        // Eerst de vergrendelde dag: anders lijkt het alsof de vervanger niet past.
        $dates = PlannedShift::query()
            ->where('tenant_id', $tenant->id)
            ->whereIn('id', $plannedShiftIds)
            ->pluck('work_date');
        foreach ($dates as $workDate) {
            RosterHistoryLock::assertWritableDate(Carbon::parse($workDate)->toDateString());
        }

        // Server-side hercontrole: de vervanger moet in de kandidatenlijst staan.
        $eligible = collect($this->suggest->handle($tenant, $plannedShiftIds))
            ->pluck('worker_id')
            ->contains($replacementWorkerId);
        if (! $eligible) {
            throw new RosterValidationException('time.schedule.errors.replacement_not_eligible');
        }

        // Het omgezette blok krijgt de standaardcode van het afwezigheidstype.
        $absenceCodeId = RosterBlockNormalizer::defaultPayrollCodeId(
            $absenceType,
            PayrollCode::query()->where('tenant_id', $tenant->id)->get()->keyBy('id'),
        );

        return DB::transaction(function () use ($tenant, $plannedShiftIds, $replacement, $absenceType, $absenceCodeId, $actorUserId) {
            $blocks = PlannedShift::query()
                ->with('shiftType')
                ->where('tenant_id', $tenant->id)
                ->whereIn('id', $plannedShiftIds)
                ->lockForUpdate()
                ->get();

            /** @var PlannedShift $first */
            $first = $blocks->first();
            $workerId = (int) $first->worker_id;
            $date = $first->work_date->toDateString();
            RosterHistoryLock::assertWritableDate($date);
            $published = $blocks->contains(
                fn (PlannedShift $shift) => $shift->status->isPublished(),
            );

            // Overlap-guard: poolblokken zijn beschikbaarheid en tellen niet mee.
            $existing = PlannedShift::query()
                ->with('shiftType')
                ->where('worker_id', $replacement->id)
                ->whereDate('work_date', $date)
                ->lockForUpdate()
                ->get();
            $intervals = $existing
                ->reject(fn (PlannedShift $shift) => $shift->isReplacementPool())
                ->map(fn (PlannedShift $shift) => [
                    'worker_id' => (int) $replacement->id,
                    'date' => $date,
                    'start' => $shift->start_time,
                    'end' => $shift->end_time,
                    'kind' => $shift->kind->value,
                ])
                ->all();
            foreach ($blocks as $block) {
                $intervals[] = [
                    'worker_id' => (int) $replacement->id,
                    'date' => $date,
                    'start' => $block->start_time,
                    'end' => $block->end_time,
                    'kind' => $block->kind->value,
                ];
            }
            $this->assertNoOverlap->handle($intervals);
            $this->assertGlide->handle([
                ...$existing
                    ->reject(fn (PlannedShift $shift) => $shift->isReplacementPool() || ! $shift->kind->isWork())
                    ->map(fn (PlannedShift $shift) => [
                        'kind' => $shift->kind->value,
                        'glide' => $shift->hasGlide(),
                    ])
                    ->values()
                    ->all(),
                ...$blocks->map(fn (PlannedShift $block) => [
                    'kind' => ShiftTypeKind::Work->value,
                    'glide' => $block->hasGlide(),
                ])->values()->all(),
            ]);

            $windows = $blocks->map(fn (PlannedShift $source) => [
                ShiftType::timeToMinutes((string) $source->start_time),
                ShiftType::timeToMinutes((string) $source->end_time),
            ])->all();

            $created = [];
            foreach ($blocks as $block) {
                $created[] = PlannedShift::create([
                    'tenant_id' => $tenant->id,
                    'worker_id' => $replacement->id,
                    'work_date' => $date,
                    'shift_type_id' => $block->shift_type_id,
                    'payroll_code_id' => $block->payroll_code_id,
                    'kind' => $block->kind,
                    'unit_id' => $block->unit_id,
                    'unit_code' => $block->unit_code,
                    'unit_name' => $block->unit_name,
                    'location_id' => $block->location_id,
                    'start_time' => $block->start_time,
                    'end_time' => $block->end_time,
                    'break_minutes' => $block->break_minutes,
                    'description' => $block->description,
                    'status' => $block->status,
                    ...$block->glideAttributes(),
                ]);

                $block->kind = $absenceType->kind;
                $block->shift_type_id = $absenceType->id;
                $block->payroll_code_id = $absenceCodeId;
                $block->unit_id = null;
                $block->unit_code = null;
                $block->unit_name = null;
                foreach (array_keys(ShiftType::emptyGlide()) as $field) {
                    $block->{$field} = null;
                }
                $block->save();
            }

            foreach ($existing as $pool) {
                if (! $pool->isReplacementPool()) {
                    continue;
                }
                $overlaps = false;
                foreach ($windows as [$start, $end]) {
                    if ($pool->overlapsMinutes($start, $end)) {
                        $overlaps = true;
                        break;
                    }
                }
                if ($pool->kind->isAbsence() || $overlaps) {
                    if ($pool->status->isPublished()) {
                        $published = true;
                    }
                    $pool->delete();
                }
            }

            if ($published && $date >= now()->toDateString()) {
                $this->notifyChanged->handle($tenant, [
                    ['worker_id' => $workerId, 'date' => $date],
                    ['worker_id' => (int) $replacement->id, 'date' => $date],
                ]);
            }

            event(new ScheduleSaved(
                tenantId: (int) $tenant->id,
                actorUserId: $actorUserId,
                weekStart: $date,
                workerIds: [$workerId, (int) $replacement->id],
                dates: [$date],
                count: count($created),
            ));

            return ['converted' => $blocks->count(), 'created' => $created];
        });
    }
}
