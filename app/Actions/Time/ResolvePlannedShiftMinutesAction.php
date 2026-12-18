<?php

namespace App\Actions\Time;

use App\Models\PlannedShift;
use App\Models\ShiftType;
use App\Models\Worker;
use App\Models\WorkerWeekdayMinute;
use Carbon\CarbonInterface;

/**
 * Netto geplande minuten van roosterblokken: één regel voor het overurensaldo,
 * de week- en maanduren in het uurrooster en het roostervoorstel.
 *
 * - Vaste dienst of getimede afwezigheid: start tot einde min de pauze.
 * - Glijdienst: start en einde zijn het glijvenster, nooit de duur. Telt de te
 *   presteren minuten van het blok (overgenomen van het shifttype); zonder die
 *   waarde de dagnorm van de uitvoerder (weekpatroon, anders contract). Zonder
 *   patroon en zonder contract: null. Een getimede afwezigheid op dezelfde dag
 *   (bv. twee uur recup) gaat eraf, minimum 0, zodat de dag niet dubbel telt.
 * - Afwezigheid zonder uren (hele dag) of onvolledige uren: null.
 * - Halve dag verlof (verlofblok met day_portion 0,5) op dezelfde dag: elk
 *   werkblok van die dag telt voor de helft, ook een glijdienst. Zo geeft een
 *   gewerkte voormiddag en een halve dag verlof een dagsaldo van 0.
 */
class ResolvePlannedShiftMinutesAction
{
    /** Kolommen die handle() van elk blok nodig heeft. */
    public const COLUMNS = [
        'worker_id',
        'work_date',
        'kind',
        'start_time',
        'end_time',
        'break_minutes',
        'day_portion',
        ...ShiftType::GLIDE_FIELDS,
        'planned_minutes',
    ];

    public function __construct(private ResolveAbsenceDayMinutesAction $dayMinutes) {}

    /**
     * @template TKey of array-key
     *
     * @param  iterable<TKey, PlannedShift>  $shifts  blokken van één tenant, met minstens COLUMNS
     * @return array<TKey, ?int> per blok, met dezelfde sleutels
     */
    public function handle(int $tenantId, iterable $shifts): array
    {
        $minutes = [];
        $glide = [];
        $timedAbsence = [];
        $needsNorm = [];
        $halfDay = [];

        foreach ($shifts as $shift) {
            if ($shift->isHalfDayLeave()) {
                $halfDay[(int) $shift->worker_id][self::date($shift->work_date)] = true;
            }
        }

        foreach ($shifts as $key => $shift) {
            if ($shift->hasGlide()) {
                $minutes[$key] = null;
                $glide[$key] = $shift;
                if ($shift->planned_minutes === null) {
                    $needsNorm[(int) $shift->worker_id] = true;
                }

                continue;
            }

            $value = self::spanMinutes($shift->start_time, $shift->end_time, (int) $shift->break_minutes);
            $minutes[$key] = $value !== null && $shift->kind->isWork() && isset($halfDay[(int) $shift->worker_id][self::date($shift->work_date)])
                ? self::half($value)
                : $value;
            if ($value !== null && $shift->kind->isAbsence()) {
                $date = self::date($shift->work_date);
                $timedAbsence[(int) $shift->worker_id][$date] = ($timedAbsence[(int) $shift->worker_id][$date] ?? 0) + $value;
            }
        }

        if ($glide === []) {
            return $minutes;
        }

        [$patterns, $contracts] = $this->norms($tenantId, array_keys($needsNorm));

        foreach ($glide as $key => $shift) {
            $workerId = (int) $shift->worker_id;
            $date = self::date($shift->work_date);

            if ($shift->planned_minutes !== null) {
                $base = (int) $shift->planned_minutes;
            } else {
                $pattern = $patterns[$workerId] ?? [];
                $contract = $contracts[$workerId] ?? null;
                if ($pattern === [] && ($contract === null || $contract <= 0)) {
                    continue;
                }
                $base = $this->dayMinutes->handle($pattern, $contract, $date);
            }

            if (isset($halfDay[$workerId][$date])) {
                $base = self::half($base);
            }

            $minutes[$key] = max(0, $base - ($timedAbsence[$workerId][$date] ?? 0));
        }

        return $minutes;
    }

    /**
     * @param  list<int>  $workerIds
     * @return array{0: array<int, array<int, int>>, 1: array<int, ?int>}
     */
    private function norms(int $tenantId, array $workerIds): array
    {
        if ($workerIds === []) {
            return [[], []];
        }

        $patterns = [];
        foreach (WorkerWeekdayMinute::query()
            ->where('tenant_id', $tenantId)
            ->whereIn('worker_id', $workerIds)
            ->get(['worker_id', 'weekday', 'minutes']) as $row) {
            $patterns[(int) $row->worker_id][(int) $row->weekday] = (int) $row->minutes;
        }

        $contracts = Worker::query()
            ->where('tenant_id', $tenantId)
            ->whereIn('id', $workerIds)
            ->pluck('weekly_contract_minutes', 'id')
            ->map(fn ($value) => $value === null ? null : (int) $value)
            ->all();

        return [$patterns, $contracts];
    }

    private static function spanMinutes(mixed $start, mixed $end, int $breakMinutes): ?int
    {
        if (! is_string($start) || trim($start) === '' || ! is_string($end) || trim($end) === '') {
            return null;
        }

        $startMinutes = ShiftType::timeToMinutes($start);
        $endMinutes = ShiftType::timeToMinutes($end);
        if ($endMinutes <= $startMinutes) {
            return null;
        }

        $span = $endMinutes - $startMinutes;
        if ($breakMinutes > $span) {
            return null;
        }

        return $span - $breakMinutes;
    }

    private static function half(int $minutes): int
    {
        return intdiv($minutes, 2);
    }

    private static function date(mixed $workDate): string
    {
        return $workDate instanceof CarbonInterface ? $workDate->toDateString() : substr((string) $workDate, 0, 10);
    }
}
