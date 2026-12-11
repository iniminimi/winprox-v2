<?php

namespace App\Actions\Time;

use App\Enums\AbsenceRequestStatus;
use App\Enums\BalanceCounter;
use App\Enums\PlannedShiftStatus;
use App\Enums\ShiftTypeKind;
use App\Models\AbsenceRequest;
use App\Models\PlannedShift;
use App\Models\ShiftType;
use App\Models\Tenant;
use App\Models\Worker;
use App\Models\WorkerBalanceCheckpoint;
use App\Models\WorkerWeekdayMinute;
use App\Models\WorkShift;
use App\Support\Time\TimeModuleAccess;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Overurensaldo tot vandaag, in minuten (kan negatief).
 * Gewerkte minuten van gesloten diensten, min gepubliceerde werkminuten tot vandaag,
 * min gepubliceerde recup en open recupaanvragen (tot het einde van dit jaar) op dagen
 * die nog niet als recup gepland zijn. Een hele recupdag volgt het weekpatroon, of de
 * standaardverdeling van het contract. Zonder patroon en zonder contract telt die dag 0.
 *
 * Ijkpunten: het laatste ijkpunt tot vandaag (anders het eerste, bv. een start in de
 * toekomst) geeft het saldo op die dag; WinProx telt vanaf die dag zelf verder. Wat
 * ervoor ligt telt niet. Zonder ijkpunt telt alles. Het saldo loopt door over de
 * jaarwissel. Geen loon.
 */
class WorkerRecupBalanceAction
{
    public function handle(Tenant $tenant, Worker $worker, ?CarbonImmutable $today = null): int
    {
        if ((int) $worker->tenant_id !== (int) $tenant->id) {
            throw new InvalidArgumentException('worker_tenant_mismatch');
        }

        return $this->overview($tenant, [(int) $worker->id], $today)[(int) $worker->id]['total'];
    }

    /**
     * Maanden 1–12 van het peiljaar, vanaf het actieve ijkpunt.
     *
     * @param  list<int>  $workerIds
     * @return array<int, array<int, int>>
     */
    public function monthly(Tenant $tenant, array $workerIds, ?CarbonImmutable $today = null): array
    {
        return array_map(
            fn (array $row) => $row['months'],
            $this->overview($tenant, $workerIds, $today),
        );
    }

    /**
     * Per uitvoerder: `carry` (saldo bij de start van het peiljaar, of het ijkpunt
     * als dat in dit jaar valt), `months` (1–12) en `total` = carry + maanden.
     *
     * @param  list<int>  $workerIds
     * @return array<int, array{carry: int, months: array<int, int>, total: int, checkpoint: ?WorkerBalanceCheckpoint}>
     */
    public function overview(Tenant $tenant, array $workerIds, ?CarbonImmutable $today = null): array
    {
        return $this->compute($tenant, $workerIds, $today, null);
    }

    /**
     * Berekend saldo aan het einde van de dag vóór `$date`, met alleen de
     * ijkpunten vóór die dag. Dat onthoudt een nieuw ijkpunt als `calculated_minutes`.
     */
    public function balanceBefore(Tenant $tenant, Worker $worker, string $date): int
    {
        if ((int) $worker->tenant_id !== (int) $tenant->id) {
            throw new InvalidArgumentException('worker_tenant_mismatch');
        }

        $today = CarbonImmutable::parse($date, (string) config('app.timezone'))->startOfDay()->subDay();

        return $this->compute($tenant, [(int) $worker->id], $today, $date)[(int) $worker->id]['total'];
    }

    /**
     * Zelfde als balanceBefore() voor een lijst uitvoerders (ijkpunten per locatie).
     *
     * @param  list<int>  $workerIds
     * @return array<int, int>
     */
    public function balancesBefore(Tenant $tenant, array $workerIds, string $date): array
    {
        $today = CarbonImmutable::parse($date, (string) config('app.timezone'))->startOfDay()->subDay();

        return array_map(
            fn (array $row) => $row['total'],
            $this->compute($tenant, $workerIds, $today, $date),
        );
    }

    /**
     * @param  list<int>  $workerIds
     * @return array<int, array{carry: int, months: array<int, int>, total: int, checkpoint: ?WorkerBalanceCheckpoint}>
     */
    private function compute(Tenant $tenant, array $workerIds, ?CarbonImmutable $today, ?string $checkpointsBefore): array
    {
        TimeModuleAccess::assertEnabledForTenantId((int) $tenant->id);

        $workerIds = array_values(array_unique(array_map('intval', $workerIds)));
        if ($workerIds === []) {
            return [];
        }

        $timezone = (string) config('app.timezone');
        $today = ($today ?? CarbonImmutable::now($timezone))->timezone($timezone)->startOfDay();
        $yearStart = $today->startOfYear()->toDateString();
        $todayDate = $today->toDateString();

        $checkpoints = $this->activeCheckpoints($tenant, $workerIds, $todayDate, $checkpointsBefore);
        $floors = [];
        foreach ($checkpoints as $workerId => $checkpoint) {
            $floors[$workerId] = $checkpoint->effective_date->toDateString();
        }

        $byDate = $this->minutesByDate($tenant, $workerIds, $today, $floors);

        $result = [];
        foreach ($workerIds as $workerId) {
            $checkpoint = $checkpoints[$workerId] ?? null;
            $carry = $checkpoint?->balance_minutes ?? 0;
            $months = array_fill(1, 12, 0);
            foreach ($byDate[$workerId] ?? [] as $date => $minutes) {
                if ($date < $yearStart) {
                    $carry += $minutes;

                    continue;
                }
                $months[(int) substr($date, 5, 2)] += $minutes;
            }
            $result[$workerId] = [
                'carry' => $carry,
                'months' => $months,
                'total' => $carry + array_sum($months),
                'checkpoint' => $checkpoint,
            ];
        }

        return $result;
    }

    /**
     * Laatste ijkpunt tot vandaag; zonder zo'n ijkpunt het eerste (in de toekomst).
     *
     * @param  list<int>  $workerIds
     * @return array<int, WorkerBalanceCheckpoint>
     */
    private function activeCheckpoints(Tenant $tenant, array $workerIds, string $todayDate, ?string $before): array
    {
        $rows = WorkerBalanceCheckpoint::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->whereIn('worker_id', $workerIds)
            ->where('counter', BalanceCounter::Overtime)
            ->when($before !== null, fn ($query) => $query->whereDate('effective_date', '<', $before))
            ->orderBy('effective_date')
            ->get();

        $active = [];
        foreach ($rows as $row) {
            $workerId = (int) $row->worker_id;
            $date = $row->effective_date->toDateString();
            if ($date <= $todayDate || ! isset($active[$workerId])) {
                $active[$workerId] = $row;
            }
        }

        return $active;
    }

    /**
     * Netto minuten per uitvoerder per datum (Y-m-d), alleen op of na het ijkpunt.
     *
     * @param  list<int>  $workerIds
     * @param  array<int, string>  $floors
     * @return array<int, array<string, int>>
     */
    private function minutesByDate(Tenant $tenant, array $workerIds, CarbonImmutable $today, array $floors): array
    {
        $timezone = (string) config('app.timezone');
        $tomorrow = $today->addDay();
        $yearEnd = $today->endOfYear()->toDateString();
        $todayDate = $today->toDateString();
        // Eén ondergrens voor de queries; per uitvoerder filtert add() verder.
        $lowest = count($floors) === count($workerIds) && $floors !== [] ? min($floors) : null;

        $byDate = [];
        $add = function (int $workerId, string $date, int $minutes) use (&$byDate, $floors): void {
            if (isset($floors[$workerId]) && $date < $floors[$workerId]) {
                return;
            }
            $byDate[$workerId][$date] = ($byDate[$workerId][$date] ?? 0) + $minutes;
        };

        $contracts = Worker::query()
            ->where('tenant_id', $tenant->id)
            ->whereIn('id', $workerIds)
            ->pluck('weekly_contract_minutes', 'id');

        $patterns = [];
        $patternRows = WorkerWeekdayMinute::query()
            ->where('tenant_id', $tenant->id)
            ->whereIn('worker_id', $workerIds)
            ->get(['worker_id', 'weekday', 'minutes']);
        foreach ($patternRows as $row) {
            $patterns[(int) $row->worker_id][(int) $row->weekday] = (int) $row->minutes;
        }

        $fullRecup = [];
        $timedRecup = [];

        $planned = PlannedShift::query()
            ->where('tenant_id', $tenant->id)
            ->whereIn('worker_id', $workerIds)
            ->where('status', PlannedShiftStatus::Published)
            ->when($lowest !== null, fn ($query) => $query->whereDate('work_date', '>=', $lowest))
            ->whereDate('work_date', '<=', $yearEnd)
            ->get(['worker_id', 'work_date', 'kind', 'start_time', 'end_time', 'break_minutes']);

        foreach ($planned as $shift) {
            $workerId = (int) $shift->worker_id;
            $date = $shift->work_date->toDateString();
            if ($shift->kind->isWork()) {
                if ($date > $todayDate) {
                    continue;
                }
                $minutes = $this->exactMinutes($shift->start_time, $shift->end_time, (int) $shift->break_minutes);
                if ($minutes !== null) {
                    $add($workerId, $date, -$minutes);
                }

                continue;
            }

            if ($shift->kind !== ShiftTypeKind::Recup) {
                continue;
            }

            if (! $this->hasTime($shift->start_time) && ! $this->hasTime($shift->end_time)) {
                $fullRecup[$workerId][$date] = true;

                continue;
            }

            $minutes = $this->exactMinutes($shift->start_time, $shift->end_time, (int) $shift->break_minutes);
            if ($minutes === null) {
                continue;
            }
            $timedRecup[$workerId][$date] = ($timedRecup[$workerId][$date] ?? 0) + $minutes;
        }

        foreach ($fullRecup as $workerId => $dates) {
            $pattern = $patterns[$workerId] ?? [];
            $contract = $contracts->has($workerId) ? $contracts[$workerId] : null;
            $contract = $contract === null ? null : (int) $contract;
            foreach (array_keys($dates) as $date) {
                $add($workerId, $date, -$this->fullDayMinutes($pattern, $contract, $date));
            }
        }
        foreach ($timedRecup as $workerId => $dates) {
            foreach ($dates as $date => $minutes) {
                if (isset($fullRecup[$workerId][$date])) {
                    continue;
                }
                $add($workerId, $date, -$minutes);
            }
        }

        $requests = AbsenceRequest::query()
            ->where('tenant_id', $tenant->id)
            ->whereIn('worker_id', $workerIds)
            ->where('kind', ShiftTypeKind::Recup)
            ->where('status', AbsenceRequestStatus::Pending)
            ->whereDate('date_from', '<=', $yearEnd)
            ->when($lowest !== null, fn ($query) => $query->whereDate('date_to', '>=', $lowest))
            ->get(['worker_id', 'date_from', 'date_to']);

        foreach ($requests as $request) {
            $workerId = (int) $request->worker_id;
            $pattern = $patterns[$workerId] ?? [];
            $contract = $contracts->has($workerId) ? $contracts[$workerId] : null;
            $contract = $contract === null ? null : (int) $contract;
            $fromDate = $request->date_from->toDateString();
            if (isset($floors[$workerId]) && $fromDate < $floors[$workerId]) {
                $fromDate = $floors[$workerId];
            }
            $from = CarbonImmutable::parse($fromDate)->startOfDay();
            $to = CarbonImmutable::parse($request->date_to->toDateString())->startOfDay();
            for ($day = $from; $day->lte($to); $day = $day->addDay()) {
                $date = $day->toDateString();
                if ($date > $yearEnd) {
                    break;
                }
                if (isset($fullRecup[$workerId][$date]) || isset($timedRecup[$workerId][$date])) {
                    continue;
                }
                $add($workerId, $date, -$this->fullDayMinutes($pattern, $contract, $date));
            }
        }

        $shifts = WorkShift::query()
            ->where('tenant_id', $tenant->id)
            ->whereIn('worker_id', $workerIds)
            ->whereNotNull('clock_out_at')
            ->when($lowest !== null, fn ($query) => $query->where(
                'clock_in_at',
                '>=',
                CarbonImmutable::parse($lowest, $timezone)->startOfDay()->subDay(),
            ))
            ->where('clock_in_at', '<', $tomorrow)
            ->get(['worker_id', 'clock_in_at', 'clock_out_at', 'total_break_minutes']);

        foreach ($shifts as $shift) {
            $add(
                (int) $shift->worker_id,
                $shift->clock_in_at->timezone($timezone)->toDateString(),
                $shift->netWorkMinutes(),
            );
        }

        return $byDate;
    }

    /**
     * @param  array<int|string, int>  $pattern
     */
    private function fullDayMinutes(array $pattern, ?int $contractMinutes, string $date): int
    {
        $weekday = CarbonImmutable::parse($date)->isoWeekday();
        if ($pattern !== []) {
            return (int) ($pattern[$weekday] ?? 0);
        }
        if ($contractMinutes !== null && $contractMinutes > 0) {
            return Worker::defaultWeekPattern($contractMinutes)[$weekday];
        }

        return 0;
    }

    private function hasTime(mixed $time): bool
    {
        return is_string($time) && trim($time) !== '';
    }

    private function exactMinutes(mixed $start, mixed $end, int $breakMinutes): ?int
    {
        if (! $this->hasTime($start) || ! $this->hasTime($end)) {
            return null;
        }

        $startMinutes = ShiftType::timeToMinutes((string) $start);
        $endMinutes = ShiftType::timeToMinutes((string) $end);
        if ($endMinutes <= $startMinutes) {
            return null;
        }

        $span = $endMinutes - $startMinutes;
        if ($breakMinutes > $span) {
            return null;
        }

        return $span - $breakMinutes;
    }
}
