<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Time\ApplyShiftTypeHoursToPlannedShiftsAction;
use App\Actions\Time\CopyRosterWeeksAction;
use App\Actions\Time\CopyWeekAction;
use App\Actions\Time\FillStaffingGapAction;
use App\Actions\Time\ListRosterWeekAction;
use App\Actions\Time\ListShiftTypesAction;
use App\Actions\Time\PublishWeekAction;
use App\Actions\Time\SavePlannedShiftsAction;
use App\Actions\Time\SaveShiftTypeAction;
use App\Actions\Time\SetShiftTypeActiveAction;
use App\Actions\Time\SuggestStaffingFillAction;
use App\Data\Time\CopyRosterWeeksData;
use App\Data\Time\CopyWeekData;
use App\Data\Time\FillStaffingGapData;
use App\Data\Time\PublishWeekData;
use App\Data\Time\SavePlannedShiftsData;
use App\Data\Time\SaveShiftTypeData;
use App\Enums\ShiftTypeColor;
use App\Enums\ShiftTypeKind;
use App\Exceptions\RosterValidationException;
use App\Http\Requests\Time\CopyWeekRequest;
use App\Http\Requests\Time\FillStaffingGapRequest;
use App\Http\Requests\Time\PublishWeekRequest;
use App\Http\Requests\Time\SavePlannedShiftsRequest;
use App\Http\Requests\Time\SaveShiftTypeRequest;
use App\Models\PlannedShift;
use App\Models\ShiftType;
use App\Models\Tenant;
use App\Support\Tenancy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;

class TimeScheduleController extends Controller
{
    public function show(Request $request, ListRosterWeekAction $list): JsonResponse
    {
        $this->authorize('viewAny', PlannedShift::class);

        $weekStart = (string) $request->query('week_start', now()->toDateString());
        $teamId = $request->query('team_id');
        $locationId = $request->query('location_id');
        $period = $request->query('period') === 'month' ? 'month' : 'week';
        $snapshot = $list->handle(
            (int) Tenancy::id(),
            $weekStart,
            $teamId !== null && $teamId !== '' ? (int) $teamId : null,
            $request->user(),
            $period,
            $request->boolean('include_weekends', true),
            $locationId !== null && $locationId !== '' ? (int) $locationId : null,
        );

        return $this->success($snapshot->toArray());
    }

    public function save(SavePlannedShiftsRequest $request, SavePlannedShiftsAction $save): JsonResponse
    {
        $this->authorize('update', PlannedShift::class);
        $validated = $request->validated();

        try {
            $result = $save->handle(
                Tenant::query()->findOrFail(Tenancy::id()),
                new SavePlannedShiftsData(
                    $validated['week_start'],
                    array_map('intval', $validated['worker_ids']),
                    array_map(fn ($cell) => [
                        'worker_id' => (int) $cell['worker_id'],
                        'date' => (string) $cell['date'],
                        'raw' => (string) ($cell['raw'] ?? ''),
                    ], $validated['cells']),
                    $validated['period'] ?? 'week',
                    array_key_exists('include_weekends', $validated) ? (bool) $validated['include_weekends'] : true,
                    array_key_exists('location_id', $validated) && $validated['location_id'] !== null
                        ? (int) $validated['location_id']
                        : null,
                ),
                $request->user()?->id,
                $request->user()?->accessibleLocationIds(),
            );
        } catch (RosterValidationException|InvalidArgumentException $e) {
            return response()->json([
                'message' => __($e->getMessage()),
                'cells' => $e instanceof RosterValidationException ? $e->cells : [],
            ], 422);
        }

        return $this->success([
            'count' => count($result['shifts']),
        ]);
    }

    public function copy(CopyWeekRequest $request, CopyWeekAction $copy, CopyRosterWeeksAction $weeks): JsonResponse
    {
        $this->authorize('update', PlannedShift::class);
        $validated = $request->validated();
        $weekCount = (int) ($validated['weeks'] ?? 1);
        $cycleWeeks = (int) ($validated['cycle_weeks'] ?? 1);

        try {
            if ($weekCount > 1 || $cycleWeeks > 1) {
                $report = $weeks->handle(
                    Tenant::query()->findOrFail(Tenancy::id()),
                    new CopyRosterWeeksData(
                        $validated['source_week_start'],
                        $validated['target_week_start'],
                        $weekCount,
                        array_map('intval', $validated['worker_ids']),
                        $cycleWeeks,
                    ),
                    $request->user()?->id,
                );

                return $this->success([
                    'count' => $report['created_total'],
                    'weeks' => array_map(fn (array $week) => [
                        'week' => $week['week'],
                        'status' => $week['status'],
                        'created' => $week['created'],
                        'skipped' => $week['skipped'],
                    ], $report['weeks']),
                ]);
            }

            $shifts = $copy->handle(
                Tenant::query()->findOrFail(Tenancy::id()),
                new CopyWeekData(
                    $validated['source_week_start'],
                    $validated['target_week_start'],
                    array_map('intval', $validated['worker_ids']),
                ),
                $request->user()?->id,
            );
        } catch (RosterValidationException|InvalidArgumentException $e) {
            return response()->json(['message' => __($e->getMessage())], 422);
        }

        return $this->success(['count' => count($shifts)]);
    }

    /**
     * Kandidaten om één tekort (datum × locatie × diensttype) aan te vullen.
     */
    public function fillCandidates(Request $request, SuggestStaffingFillAction $suggest): JsonResponse
    {
        $this->authorize('viewAny', PlannedShift::class);
        $validated = Validator::make($request->query(), FillStaffingGapRequest::rulesFor())->validate();

        $result = $suggest->handle(
            Tenant::query()->findOrFail(Tenancy::id()),
            $validated['date'],
            (int) $validated['location_id'],
            (int) $validated['shift_type_id'],
            array_map('intval', $validated['worker_ids']),
            $request->user()?->accessibleLocationIds(),
        );

        return $this->success([
            'reason' => $result['reason']?->value,
            'candidates' => $result['candidates'],
        ]);
    }

    /**
     * Vult één tekort aan met een gekozen uitvoerder (concept-dienst).
     */
    public function fill(FillStaffingGapRequest $request, FillStaffingGapAction $fill): JsonResponse
    {
        $this->authorize('update', PlannedShift::class);
        $validated = $request->validated();
        if (! isset($validated['worker_id'])) {
            return response()->json(['message' => __('validation.required', ['attribute' => 'worker_id'])], 422);
        }

        try {
            $shift = $fill->handle(
                Tenant::query()->findOrFail(Tenancy::id()),
                new FillStaffingGapData(
                    $validated['date'],
                    (int) $validated['location_id'],
                    (int) $validated['shift_type_id'],
                    (int) $validated['worker_id'],
                    array_map('intval', $validated['worker_ids']),
                ),
                $request->user()?->id,
                $request->user()?->accessibleLocationIds(),
            );
        } catch (RosterValidationException|InvalidArgumentException $e) {
            return response()->json(['message' => __($e->getMessage())], 422);
        }

        return $this->success(['id' => (int) $shift->id]);
    }

    public function publish(PublishWeekRequest $request, PublishWeekAction $publish): JsonResponse
    {
        $this->authorize('publish', PlannedShift::class);
        $validated = $request->validated();

        try {
            $count = $publish->handle(
                Tenant::query()->findOrFail(Tenancy::id()),
                new PublishWeekData(
                    $validated['week_start'],
                    array_map('intval', $validated['worker_ids']),
                    $validated['period'] ?? 'week',
                ),
                $request->user()?->id,
            );
        } catch (RosterValidationException|InvalidArgumentException $e) {
            return response()->json(['message' => __($e->getMessage())], 422);
        }

        return $this->success(['count' => $count]);
    }

    public function types(Request $request, ListShiftTypesAction $list): JsonResponse
    {
        $this->authorize('viewAny', ShiftType::class);
        $locationId = $request->integer('location_id') ?: null;
        $types = $list->handle((int) Tenancy::id(), false, $locationId !== null ? [$locationId] : null);

        return $this->success(array_map(fn (ShiftType $type) => [
            'id' => $type->id,
            'code' => $type->code,
            'label' => $type->label,
            'kind' => $type->kind->value,
            'start_time' => $type->start_time,
            'end_time' => $type->end_time,
            'break_minutes' => $type->break_minutes,
            'glide_in_start' => $type->glide_in_start,
            'glide_in_end' => $type->glide_in_end,
            'glide_break_start' => $type->glide_break_start,
            'glide_break_end' => $type->glide_break_end,
            'glide_out_start' => $type->glide_out_start,
            'glide_out_end' => $type->glide_out_end,
            'planned_minutes' => $type->planned_minutes,
            'color' => $type->color->value,
            'is_active' => $type->is_active,
            'is_replacement_pool' => $type->is_replacement_pool,
            'all_locations' => (bool) $type->all_locations,
            'location_ids' => $type->locationIds(),
            'default_payroll_code_id' => $type->default_payroll_code_id !== null ? (int) $type->default_payroll_code_id : null,
        ], $types));
    }

    public function storeType(SaveShiftTypeRequest $request, SaveShiftTypeAction $save): JsonResponse
    {
        $this->authorize('create', ShiftType::class);
        $type = $this->persistType($request, $save, null);

        return $this->success(['id' => $type->id], 201);
    }

    public function updateType(SaveShiftTypeRequest $request, ShiftType $shiftType, SaveShiftTypeAction $save, ApplyShiftTypeHoursToPlannedShiftsAction $apply): JsonResponse
    {
        $this->authorize('update', $shiftType);
        if ($request->filled('apply_to_planned_from')) {
            $this->authorize('update', PlannedShift::class);
        }
        $type = $this->persistType($request, $save, (int) $shiftType->id);

        $from = $request->validated()['apply_to_planned_from'] ?? null;
        if ($from === null) {
            return $this->success(['id' => $type->id]);
        }

        try {
            $result = $apply->handle(
                Tenant::query()->findOrFail(Tenancy::id()),
                $type,
                (string) $from,
                $request->user()?->id,
                $request->user()?->accessibleLocationIds(),
            );
        } catch (RosterValidationException|InvalidArgumentException $e) {
            return response()->json(['message' => __($e->getMessage())], 422);
        }

        return $this->success([
            'id' => $type->id,
            'planned' => [
                'updated' => $result['updated'],
                'days' => $result['days'],
                'workers' => $result['workers'],
                'from' => $result['from'],
                'skipped' => $result['skipped'],
                'restore_point_id' => $result['restore_point_id'],
            ],
        ]);
    }

    public function setTypeActive(Request $request, ShiftType $shiftType, SetShiftTypeActiveAction $setActive): JsonResponse
    {
        $this->authorize('update', $shiftType);
        $active = $request->boolean('is_active');
        $type = $setActive->handle($shiftType, $active, $request->user()?->id);

        return $this->success(['id' => $type->id, 'is_active' => $type->is_active]);
    }

    private function persistType(SaveShiftTypeRequest $request, SaveShiftTypeAction $save, ?int $shiftTypeId): ShiftType
    {
        $validated = $request->validated();
        $existing = $shiftTypeId !== null
            ? ShiftType::query()->whereKey($shiftTypeId)->first()
            : null;
        $glide = [];
        foreach (ShiftType::GLIDE_FIELDS as $field) {
            if (array_key_exists($field, $validated)) {
                $glide[$field] = $validated[$field];
            } else {
                $glide[$field] = $existing?->{$field};
            }
        }

        try {
            return $save->handle(
                Tenant::query()->findOrFail(Tenancy::id()),
                new SaveShiftTypeData(
                    $validated['code'],
                    $validated['label'],
                    $validated['start_time'] ?? null,
                    $validated['end_time'] ?? null,
                    (int) ($validated['break_minutes'] ?? 0),
                    ShiftTypeColor::from($validated['color']),
                    (bool) ($validated['is_active'] ?? true),
                    ShiftTypeKind::from($validated['kind']),
                    array_key_exists('is_replacement_pool', $validated)
                        ? $request->boolean('is_replacement_pool')
                        : (bool) ($existing?->is_replacement_pool),
                    $glide['glide_in_start'] ?? null,
                    $glide['glide_in_end'] ?? null,
                    $glide['glide_break_start'] ?? null,
                    $glide['glide_break_end'] ?? null,
                    $glide['glide_out_start'] ?? null,
                    $glide['glide_out_end'] ?? null,
                    array_key_exists('all_locations', $validated) ? $request->boolean('all_locations') : null,
                    array_key_exists('location_ids', $validated)
                        ? array_map('intval', (array) $validated['location_ids'])
                        : null,
                    array_key_exists('default_payroll_code_id', $validated)
                        ? ($validated['default_payroll_code_id'] !== null ? (int) $validated['default_payroll_code_id'] : null)
                        : ($existing?->default_payroll_code_id !== null ? (int) $existing->default_payroll_code_id : null),
                    plannedMinutes: array_key_exists('planned_minutes', $validated)
                        ? ($validated['planned_minutes'] !== null ? (int) $validated['planned_minutes'] : null)
                        : ($existing?->planned_minutes !== null ? (int) $existing->planned_minutes : null),
                ),
                $request->user()?->id,
                $shiftTypeId,
                $request->user()?->accessibleLocationIds(),
            );
        } catch (RosterValidationException|InvalidArgumentException $e) {
            abort(response()->json(['message' => __($e->getMessage())], 422));
        }
    }
}
