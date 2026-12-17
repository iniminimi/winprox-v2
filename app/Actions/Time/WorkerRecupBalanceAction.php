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
 *
 * `today` = het saldo tot en met vandaag: het totaal zonder de minuten op dagen na
 * vandaag (de recup die nog moet komen). Ligt het actieve ijkpunt na vandaag, dan
 * is er nog geen saldo van vandaag (`null`).
 */
class WorkerRecupBalanceAction
{
    public function __construct(private ResolveAbsenceDayMinutesAction $dayMinutes) {}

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
     * als dat in dit jaar valt), `months` (1–12), `total` = carry + maanden, en
     * `today` = total zonder de dagen na vandaag (null als het ijkpunt na vandaag ligt).
     *
     * @param  list<int>  $workerIds
     * @return array<int, array{carry: int, months: array<int, int>, total: int, today: ?int, checkpoint: ?WorkerBalanceCheckpoint, with_data: array<int, true>}>
     */
    public function overview(Tenant $tenant, array $workerIds, ?CarbonImmutable $today = null): array
    {
        return $this->compute($tenant, $workerIds, $today, null);
    }

    /**
     * Opbouw per dag van één maand van het peiljaar (voor het overzicht per dag bij Overuren).
     * `start` = saldo vóór de eerste dag van de maand (of het ijkpunt als dat in deze maand
     * valt); per dag gewerkt (+), gepland (−), recup (−), netto en het lopende saldo.
     * Recup na vandaag staat er al in (`future`), zoals in het saldo zelf.
     *
     * @return array{start: int, checkpoint: ?WorkerBalanceCheckpoint, days: list<array{date: string, worked: int, planned: int, recup: int, net: int, balance: int, future: bool}>, end: int}
     */
    public function days(Tenant $tenant, Worker $worker, int $month, ?CarbonImmutable $today = null): array
    {
        if ((int) $worker->tenant_id !== (int) $tenant->id) {
            throw new InvalidArgumentException('worker_tenant_mismatch');
        }
        if ($month < 1 || $month > 12) {
            throw new InvalidArgumentException('month_out_of_range');
        }

        $parts = null;
        $workerId = (int) $worker->id;
        $timezone = (string) config('app.timezone');
        $todayDate = ($today ?? CarbonImmutable::now($timezone))->timezone($timezone)->toDateString();
        $row = $this->compute($tenant, [$workerId], $today, null, $parts)[$workerId];

        $start = $row['carry'];
        for ($previous = 1; $previous < $month; $previous++) {
            $start += $row['months'][$previous];
        }

        $prefix = sprintf('%s-%02d-', substr($todayDate, 0, 4), $month);
        $byDay = array_filter(
            $parts[$workerId] ?? [],
            fn (string $date) => str_starts_with($date, $prefix),
            ARRAY_FILTER_USE_KEY,
        );
        ksort($byDay);

        $balance = $start;
        $days = [];
        foreach ($byDay as $date => $day) {
            $net = $day['worked'] + $day['planned'] + $day['recup'];
            $balance += $net;
            $days[] = [
                'date' => $date,
                'worked' => $day['worked'],
                'planned' => $day['planned'],
                'recup' => $day['recup'],
                'net' => $net,
                'balance' => $balance,
                'future' => $date > $todayDate,
            ];
        }

        $checkpoint = $row['checkpoint'];
        $inMonth = $checkpoint !== null && str_starts_with($checkpoint->effective_date->toDateString(), $prefix);

        return [
            'start' => $start,
            'checkpoint' => $inMonth ? $checkpoint : null,
            'days' => $days,
            'end' => $balance,
        ];
    }

    /**
     * Opbouw van het saldo van Vandaag (klik op de kolom Vandaag bij Overuren).
     * `start` = saldo bij de start van het peiljaar, of het ijkpunt als dat in dit jaar
     * valt (zie `checkpoint`); daarna één regel per voorbije maand van dit jaar, de dagen
     * van deze maand tot en met vandaag, en `today` (= de kolom Vandaag). `future` is de
     * recup na vandaag; `today` + `future` = `total`. Ligt het ijkpunt na vandaag, dan
     * is `today` null en zijn er geen regels.
     *
     * @return array{start: int, checkpoint: ?WorkerBalanceCheckpoint, months: list<array{month: int, worked: int, planned: int, recup: int, net: int, balance: int}>, days: list<array{date: string, worked: int, planned: int, recup: int, net: int, balance: int}>, today: ?int, future: int, total: int}
     */
    public function untilToday(Tenant $tenant, Worker $worker, ?CarbonImmutable $today = null): array
    {
        if ((int) $worker->tenant_id !== (int) $tenant->id) {
            throw new InvalidArgumentException('worker_tenant_mismatch');
        }

        $parts = null;
        $workerId = (int) $worker->id;
        $timezone = (string) config('app.timezone');
        $todayDate = ($today ?? CarbonImmutable::now($timezone))->timezone($timezone)->toDateString();
        $yearStart = substr($todayDate, 0, 4).'-01-01';
        $currentMonth = (int) substr($todayDate, 5, 2);
        $row = $this->compute($tenant, [$workerId], $today, null, $parts)[$workerId];

        $checkpoint = $row['checkpoint'];
        $result = [
            'start' => $row['carry'],
            'checkpoint' => $checkpoint !== null && $checkpoint->effective_date->toDateString() >= $yearStart ? $checkpoint : null,
            'months' => [],
            'days' => [],
            'today' => $row['today'],
            'future' => $row['today'] === null ? 0 : $row['total'] - $row['today'],
            'total' => $row['total'],
        ];
        if ($row['today'] === null) {
            return $result;
        }

        $byDay = array_filter(
            $parts[$workerId] ?? [],
            fn (string $date) => $date >= $yearStart && $date <= $todayDate,
            ARRAY_FILTER_USE_KEY,
        );
        ksort($byDay);

        $months = [];
        $balance = $row['carry'];
        foreach ($byDay as $date => $day) {
            $net = $day['worked'] + $day['planned'] + $day['recup'];
            $balance += $net;
            $month = (int) substr($date, 5, 2);
            if ($month === $currentMonth) {
                $result['days'][] = [
                    'date' => $date,
                    'worked' => $day['worked'],
                    'planned' => $day['planned'],
                    'recup' => $day['recup'],
                    'net' => $net,
                    'balance' => $balance,
                ];

                continue;
            }
            $months[$month] ??= ['month' => $month, 'worked' => 0, 'planned' => 0, 'recup' => 0, 'net' => 0, 'balance' => 0];
            $months[$month]['worked'] += $day['worked'];
            $months[$month]['planned'] += $day['planned'];
            $months[$month]['recup'] += $day['recup'];
            $months[$month]['net'] += $net;
            $months[$month]['balance'] = $balance;
        }
        $result['months'] = array_values($months);

        return $result;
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
     * @param  array<int, array<string, array{worked: int, planned: int, recup: int}>>|null  $parts  per dag: gewerkt (+), gepland (−), recup (−)
     * @return array<int, array{carry: int, months: array<int, int>, total: int, today: ?int, checkpoint: ?WorkerBalanceCheckpoint, with_data: array<int, true>}>
     */
    private function compute(Tenant $tenant, array $workerIds, ?CarbonImmutable $today, ?string $checkpointsBefore, ?array &$parts = null): array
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

        $byDate = $this->minutesByDate($tenant, $workerIds, $today, $floors, $parts);

        $result = [];
        foreach ($workerIds as $workerId) {
            $checkpoint = $checkpoints[$workerId] ?? null;
            $carry = $checkpoint?->balance_minutes ?? 0;
            $months = array_fill(1, 12, 0);
            $withData = [];
            $future = 0;
            foreach ($byDate[$workerId] ?? [] as $date => $minutes) {
                if ($date > $todayDate) {
                    $future += $minutes;
                }
                if ($date < $yearStart) {
                    $carry += $minutes;

                    continue;
                }
                $month = (int) substr($date, 5, 2);
                $months[$month] += $minutes;
                // Ook een maand die op 0 uitkomt (gewerkt = gepland) heeft gegevens.
                $withData[$month] = true;
            }
            $total = $carry + array_sum($months);
            $result[$workerId] = [
                'carry' => $carry,
                'months' => $months,
                'total' => $total,
                // Ijkpunt na vandaag: er is nog geen saldo van vandaag.
                'today' => isset($floors[$workerId]) && $floors[$workerId] > $todayDate ? null : $total - $future,
                'checkpoint' => $checkpoint,
                'with_data' => $withData,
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
     * @param  array<int, array<string, array{worked: int, planned: int, recup: int}>>|null  $parts
     * @return array<int, array<string, int>>
     */
    private function minutesByDate(Tenant $tenant, array $workerIds, CarbonImmutable $today, array $floors, ?array &$parts = null): array
    {
        $timezone = (string) config('app.timezone');
        $tomorrow = $today->addDay();
        $yearEnd = $today->endOfYear()->toDateString();
        $todayDate = $today->toDateString();
        // Eén ondergrens voor de queries; per uitvoerder filtert add() verder.
        $lowest = count($floors) === count($workerIds) && $floors !== [] ? min($floors) : null;

        $byDate = [];
        $parts = [];
        $add = function (int $workerId, string $date, int $minutes, string $part) use (&$byDate, &$parts, $floors): void {
            if (isset($floors[$workerId]) && $date < $floors[$workerId]) {
                return;
            }
            $byDate[$workerId][$date] = ($byDate[$workerId][$date] ?? 0) + $minutes;
            $parts[$workerId][$date] ??= ['worked' => 0, 'planned' => 0, 'recup' => 0];
            $parts[$workerId][$date][$part] += $minutes;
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
                    $add($workerId, $date, -$minutes, 'planned');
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
                $add($workerId, $date, -$this->dayMinutes->handle($pattern, $contract, $date), 'recup');
            }
        }
        foreach ($timedRecup as $workerId => $dates) {
            foreach ($dates as $date => $minutes) {
                if (isset($fullRecup[$workerId][$date])) {
                    continue;
                }
                $add($workerId, $date, -$minutes, 'recup');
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
                $add($workerId, $date, -$this->dayMinutes->handle($pattern, $contract, $date), 'recup');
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
                'worked',
            );
        }

        return $byDate;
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
