<?php

namespace App\Actions\Time;

use App\Data\Time\CopyRosterWeeksData;
use App\Enums\AbsenceRequestStatus;
use App\Enums\PlannedShiftStatus;
use App\Enums\RosterRestorePointSource;
use App\Enums\ShiftTypeKind;
use App\Events\Time\ScheduleCopied;
use App\Exceptions\RosterValidationException;
use App\Models\AbsenceRequest;
use App\Models\PlannedShift;
use App\Models\Tenant;
use App\Models\Worker;
use App\Support\Time\RosterHistoryLock;
use App\Support\Time\TimeModuleAccess;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class CopyRosterWeeksAction
{
    public const STATUS_OK = 'ok';

    public const STATUS_OCCUPIED = 'occupied';

    public const STATUS_SAME_WEEK = 'same_week';

    public const STATUS_FAILED = 'failed';

    public const MAX_WEEKS = 26;

    public const MAX_CYCLE_WEEKS = 12;

    public function __construct(
        private ResolveRosterWeekAction $resolveWeek,
        private RecordRosterRestorePointAction $recordRestorePoint,
    ) {}

    /**
     * Kopieer de werkshifts van de bronweek naar N opeenvolgende doelweken.
     *
     * Met een cyclus van meer dan één week (bv. een rotatie van 6 weken)
     * is de bron het blok van `cycleWeeks` weken vanaf de bronweek. Elke
     * doelweek neemt de bronweek die er in de cyclus bij hoort, gerekend
     * vanaf de eerste bronweek: zo loopt de cyclus ook door als de
     * doelweek niet meteen na de bron begint. Iedereen kopieert zijn eigen
     * rij; locatie, groep en vaste vrije dagen blijven die van de bron.
     *
     * Per doelweek een eigen transactie (alles-of-niets binnen een week);
     * een niet-lege doelweek wordt overgeslagen en gerapporteerd zonder de
     * andere weken te blokkeren. Afwezigheidsblokken en notities worden
     * niet meegekopieerd. Een werkshift die op een dag valt waarop de
     * worker goedgekeurd verlof heeft wordt overgeslagen en
     * gerapporteerd.
     *
     * @return array{
     *     weeks: list<array{
     *         week: string,
     *         status: string,
     *         created: int,
     *         shifts: list<PlannedShift>,
     *         skipped: list<array{worker: string, date: string, label: string, reason: string}>,
     *         message: ?string,
     *     }>,
     *     created_total: int,
     * }
     */
    public function handle(Tenant $tenant, CopyRosterWeeksData $data, ?int $actorUserId): array
    {
        TimeModuleAccess::assertEnabledForTenantId((int) $tenant->id);

        [$sourceMonday] = $this->resolveWeek->handle($data->sourceWeekStart);
        [$firstTargetMonday] = $this->resolveWeek->handle($data->targetWeekStart);
        $weekCount = max(1, min(self::MAX_WEEKS, $data->weekCount));
        $cycleWeeks = max(1, min(self::MAX_CYCLE_WEEKS, $data->cycleWeeks));

        $workerIds = array_values(array_unique(array_map('intval', $data->workerIds)));
        $this->assertWorkersBelongToTenant((int) $tenant->id, $workerIds);

        $sourceEnd = $sourceMonday->copy()->addWeeks($cycleWeeks)->subDay();
        $sourceMondayDate = $sourceMonday->toDateString();

        // Werkshifts van de hele cyclus, per bronweek (0 … cycleWeeks-1).
        $sourceByWeek = PlannedShift::query()
            ->with('shiftType')
            ->whereIn('worker_id', $workerIds ?: [0])
            ->where('kind', ShiftTypeKind::Work->value)
            ->whereBetween('work_date', [$sourceMondayDate, $sourceEnd->toDateString()])
            ->orderBy('start_time')
            ->get()
            ->groupBy(fn (PlannedShift $shift) => intdiv(
                $this->daysBetween($sourceMonday, $shift->work_date),
                7,
            ));

        $workerNames = Worker::query()
            ->whereIn('id', $workerIds ?: [0])
            ->pluck('last_name', 'id')
            ->map(fn ($name) => (string) $name)
            ->all();

        $lastTargetSunday = $firstTargetMonday->copy()->addWeeks($weekCount)->subDay();
        $absent = $this->absentDates(
            (int) $tenant->id,
            $workerIds,
            $firstTargetMonday->toDateString(),
            $lastTargetSunday->toDateString(),
        );

        $weeks = [];
        $createdTotal = 0;
        for ($i = 0; $i < $weekCount; $i++) {
            $targetMonday = $firstTargetMonday->copy()->addWeeks($i);
            $weeksFromSource = intdiv($this->daysBetween($sourceMonday, $targetMonday), 7);

            if ($weeksFromSource >= 0 && $weeksFromSource < $cycleWeeks) {
                $weeks[] = [
                    'week' => $targetMonday->toDateString(),
                    'status' => self::STATUS_SAME_WEEK,
                    'created' => 0,
                    'shifts' => [],
                    'skipped' => [],
                    'message' => null,
                ];

                continue;
            }

            $phase = (($weeksFromSource % $cycleWeeks) + $cycleWeeks) % $cycleWeeks;
            $week = $this->copyOneWeek(
                $tenant,
                $sourceByWeek->get($phase, collect()),
                $sourceMonday->copy()->addWeeks($phase),
                $targetMonday,
                $workerIds,
                $workerNames,
                $absent,
                $actorUserId,
            );
            $createdTotal += $week['created'];
            $weeks[] = $week;
        }

        return ['weeks' => $weeks, 'created_total' => $createdTotal];
    }

    /**
     * @param  Collection<int, PlannedShift>  $source
     * @param  list<int>  $workerIds
     * @param  array<int, string>  $workerNames
     * @param  array<int, array<string, true>>  $absent
     * @return array{week: string, status: string, created: int, shifts: list<PlannedShift>, skipped: list<array{worker: string, date: string, label: string, reason: string}>, message: ?string}
     */
    private function copyOneWeek(
        Tenant $tenant,
        $source,
        Carbon $sourceMonday,
        Carbon $targetMonday,
        array $workerIds,
        array $workerNames,
        array $absent,
        ?int $actorUserId,
    ): array {
        $week = $targetMonday->toDateString();
        $empty = ['week' => $week, 'status' => self::STATUS_FAILED, 'created' => 0, 'shifts' => [], 'skipped' => [], 'message' => null];

        if ($week === $sourceMonday->toDateString()) {
            return array_merge($empty, ['status' => self::STATUS_SAME_WEEK]);
        }

        $targetDates = [];
        for ($i = 0; $i < 7; $i++) {
            $targetDates[] = $targetMonday->copy()->addDays($i)->toDateString();
        }

        // Historische doeldatums zijn vergrendeld — bron mag wél verleden zijn.
        foreach ($targetDates as $targetDate) {
            if (RosterHistoryLock::isLockedDate($targetDate)) {
                return array_merge($empty, ['message' => 'time.schedule.errors.locked_day']);
            }
        }

        try {
            return DB::transaction(function () use (
                $tenant, $source, $sourceMonday, $targetMonday, $targetDates,
                $workerIds, $workerNames, $absent, $actorUserId, $week, $empty,
            ) {
                $existing = PlannedShift::query()
                    ->with('shiftType')
                    ->whereIn('worker_id', $workerIds ?: [0])
                    ->whereBetween('work_date', [$targetDates[0], $targetDates[6]])
                    ->lockForUpdate()
                    ->get();

                if ($existing->isNotEmpty()) {
                    return array_merge($empty, ['status' => self::STATUS_OCCUPIED]);
                }

                $offsetDays = (int) round(($targetMonday->getTimestamp() - $sourceMonday->getTimestamp()) / 86400);
                $created = [];
                $skipped = [];
                foreach ($source as $shift) {
                    $targetDate = $shift->work_date->copy()->addDays($offsetDays)->toDateString();

                    if (isset($absent[(int) $shift->worker_id][$targetDate])) {
                        $skipped[] = [
                            'worker' => $workerNames[(int) $shift->worker_id] ?? (string) $shift->worker_id,
                            'date' => $targetDate,
                            'label' => $this->shiftLabel($shift),
                            'reason' => $absent[(int) $shift->worker_id][$targetDate],
                        ];

                        continue;
                    }

                    $created[] = PlannedShift::create([
                        'tenant_id' => $tenant->id,
                        'worker_id' => $shift->worker_id,
                        'work_date' => $targetDate,
                        'shift_type_id' => $shift->shift_type_id,
                        'kind' => $shift->kind,
                        'start_time' => $shift->start_time,
                        'end_time' => $shift->end_time,
                        'break_minutes' => $shift->break_minutes,
                        ...$shift->glideAttributes(),
                        'unit_id' => $shift->unit_id,
                        'unit_code' => $shift->unit_code,
                        'unit_name' => $shift->unit_name,
                        'location_id' => $shift->location_id,
                        'status' => PlannedShiftStatus::Draft,
                    ]);
                }

                if ($created !== []) {
                    $scope = [];
                    foreach ($created as $shift) {
                        $scope[] = [
                            'worker_id' => (int) $shift->worker_id,
                            'date' => $shift->work_date->toDateString(),
                        ];
                    }
                    $this->recordRestorePoint->handle(
                        $tenant,
                        $actorUserId,
                        RosterRestorePointSource::Copy,
                        $scope,
                        $this->recordRestorePoint->capture($existing),
                    );
                }

                event(new ScheduleCopied(
                    tenantId: (int) $tenant->id,
                    actorUserId: $actorUserId,
                    sourceWeekStart: $sourceMonday->toDateString(),
                    targetWeekStart: $week,
                    workerIds: $workerIds,
                    count: count($created),
                ));

                return array_merge($empty, [
                    'status' => self::STATUS_OK,
                    'created' => count($created),
                    'shifts' => $created,
                    'skipped' => $skipped,
                ]);
            });
        } catch (RosterValidationException $e) {
            return array_merge($empty, ['message' => $e->getMessage()]);
        }
    }

    /**
     * Datums waarop een worker niet inzetbaar is via een goedgekeurde
     * afwezigheidsaanvraag (reden 'absence').
     *
     * @param  list<int>  $workerIds
     * @return array<int, array<string, string>> worker_id => [Y-m-d => reason]
     */
    private function absentDates(int $tenantId, array $workerIds, string $from, string $to): array
    {
        if ($workerIds === []) {
            return [];
        }

        $requests = AbsenceRequest::query()
            ->where('tenant_id', $tenantId)
            ->whereIn('worker_id', $workerIds)
            ->where('status', AbsenceRequestStatus::Approved->value)
            ->where('date_from', '<=', $to)
            ->where('date_to', '>=', $from)
            ->get(['worker_id', 'date_from', 'date_to']);

        $map = [];
        foreach ($requests as $request) {
            $day = Carbon::parse($request->date_from->toDateString());
            $end = Carbon::parse($request->date_to->toDateString());
            while ($day->lte($end)) {
                $map[(int) $request->worker_id][$day->toDateString()] = 'absence';
                $day->addDay();
            }
        }

        return $map;
    }

    /**
     * Kalenderdagen tussen twee datums (DST-veilig, op datum en niet op seconden).
     */
    private function daysBetween(Carbon $from, Carbon $to): int
    {
        return (int) Carbon::parse($from->toDateString(), 'UTC')
            ->diffInDays(Carbon::parse($to->toDateString(), 'UTC'), false);
    }

    private function shiftLabel(PlannedShift $shift): string
    {
        if ($shift->shiftType?->code) {
            return (string) $shift->shiftType->code;
        }

        return sprintf('%s-%s', (string) $shift->start_time, (string) $shift->end_time);
    }

    /**
     * @param  list<int>  $workerIds
     */
    private function assertWorkersBelongToTenant(int $tenantId, array $workerIds): void
    {
        if ($workerIds === []) {
            return;
        }

        $count = Worker::query()
            ->where('tenant_id', $tenantId)
            ->whereIn('id', $workerIds)
            ->count();

        if ($count !== count($workerIds)) {
            throw new RosterValidationException('time.schedule.errors.unknown_worker');
        }
    }
}
