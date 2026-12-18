<?php

namespace App\Actions\Time;

use App\Enums\RosterAttendanceStatus;
use App\Models\PlannedShift;
use App\Models\ShiftType;
use App\Models\WorkBreak;
use App\Models\WorkShift;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class CompareRosterAttendanceAction
{
    /**
     * Attendance per worker×dag, per gepland blok.
     *
     * Matchingregel (vastgelegd, getest via randgevallenmatrix):
     * - Een klok-sessie "raakt" een blok als hun overlap > 0 min is.
     * - Per blok tellen ALLE rakende sessies mee: eerste inklok bepaalt de
     *   effectieve start, laatste uitklok het effectieve einde. Gaten binnen
     *   het blok (pauze / uit- en weer inklokken) zijn géén afwijking.
     * - Een sessie die geen enkel werkblok raakt is `unplanned`.
     * - Sessie-minuten in het gat TUSSEN twee werkblokken (doorgeklokt, niet als
     *   pauze geregistreerd) tellen als `gap_minutes` op dag-niveau. Vroeger
     *   inklokken vóór het eerste blok of later uitklokken na het laatste blok
     *   telt hier niet mee: dat beoordeelt de 15-minutenmarge per blok al.
     * - Afwezigheidsblokken (omgezette rijen of verlof) doen niet mee: geen
     *   missing, geen overlap.
     * - Halve dag verlof op die dag: een werkblok met een kloksessie is ok
     *   (geen te vroeg/te laat); alleen een open sessie na het einde niet.
     * - Staat er vandaag een rij in concept, dan vergelijken we niets en is de
     *   dag `draft`: een niet-gepubliceerde planning mag geen afwijking tonen.
     *   Voor een dag vóór vandaag kan Publiceren niets meer (historiekslot):
     *   die dag vergelijken we met de geplande dienst, concept of niet.
     *
     * @param  Collection<int, PlannedShift>  $shifts
     * @param  list<int>  $workerIds
     * @param  list<string>  $dates
     * @return array<string, array{status: string, blocks: array<int, string>, gap_minutes: int, unplanned_sessions: int}>
     */
    public function handle(int $tenantId, Collection $shifts, array $workerIds, array $dates, ?Carbon $now = null): array
    {
        if ($workerIds === [] || $dates === []) {
            return [];
        }

        $now = ($now ?? now())->copy();
        $today = $now->toDateString();
        $from = Carbon::parse($dates[0])->startOfDay();
        $to = Carbon::parse($dates[array_key_last($dates)])->endOfDay();
        $tolerance = $this->toleranceMinutes();

        $punches = WorkShift::query()
            ->where('tenant_id', $tenantId)
            ->whereIn('worker_id', $workerIds)
            ->where('clock_in_at', '>=', $from)
            ->where('clock_in_at', '<=', $to)
            ->orderBy('clock_in_at')
            ->orderBy('id')
            ->with('breaks')
            ->get()
            ->groupBy(fn (WorkShift $shift) => $shift->worker_id.':'.$shift->clock_in_at->toDateString());

        $plannedByKey = [];
        foreach ($shifts as $shift) {
            $key = $shift->worker_id.':'.$shift->work_date->toDateString();
            $plannedByKey[$key][] = $shift;
        }

        $result = [];
        foreach ($workerIds as $workerId) {
            foreach ($dates as $date) {
                if ($date > $today) {
                    continue;
                }

                $key = $workerId.':'.$date;
                $planned = collect($plannedByKey[$key] ?? []);

                // Concept vandaag: nog te publiceren, dus niet vergelijken.
                // Vóór vandaag kan Publiceren niets meer (RosterHistoryLock):
                // dan vergelijken we gewoon met de geplande dienst.
                if ($date >= $today && $planned->contains(fn (PlannedShift $shift) => ! $shift->status->isPublished())) {
                    $result[$key] = [
                        'status' => RosterAttendanceStatus::Draft->value,
                        'blocks' => [],
                        'gap_minutes' => 0,
                        'unplanned_sessions' => 0,
                    ];

                    continue;
                }

                $dayShifts = $planned;
                $dayPunches = $punches->get($key, collect());

                $entry = $this->dayAttendance($dayShifts, $dayPunches, $date, $now, $tolerance);

                if ($entry['status'] !== RosterAttendanceStatus::None->value) {
                    $result[$key] = $entry;
                }
            }
        }

        return $result;
    }

    /**
     * @param  Collection<int, PlannedShift>  $dayShifts  published rows only
     * @param  Collection<int, WorkShift>  $dayPunches
     * @return array{status: string, blocks: array<int, string>, gap_minutes: int, unplanned_sessions: int}
     */
    private function dayAttendance(
        Collection $dayShifts,
        Collection $dayPunches,
        string $date,
        Carbon $now,
        int $tolerance,
    ): array {
        $workBlocks = $dayShifts
            ->filter(fn (PlannedShift $shift) => $shift->kind->isWork())
            ->sortBy(fn (PlannedShift $shift) => ShiftType::timeToMinutes((string) $shift->start_time))
            ->values();
        $hasAbsence = $dayShifts->contains(fn (PlannedShift $shift) => $shift->kind->isAbsence());
        $halfDayLeave = $dayShifts->contains(fn (PlannedShift $shift) => $shift->isHalfDayLeave());

        $sessions = $dayPunches
            ->map(fn (WorkShift $punch) => $this->sessionInterval($punch))
            ->values();

        if ($workBlocks->isEmpty()) {
            return [
                'status' => $sessions->isNotEmpty()
                    ? RosterAttendanceStatus::Unplanned->value
                    : ($hasAbsence ? RosterAttendanceStatus::Ok->value : RosterAttendanceStatus::None->value),
                'blocks' => [],
                'gap_minutes' => 0,
                'unplanned_sessions' => $sessions->count(),
            ];
        }

        $blockWindows = $workBlocks
            ->map(fn (PlannedShift $shift) => $this->attendanceSpan($shift))
            ->all();

        $blocks = [];
        foreach ($workBlocks as $block) {
            $blocks[(int) $block->id] = $this->blockStatus($block, $sessions, $dayPunches, $blockWindows, $date, $now, $tolerance, $halfDayLeave);
        }

        $unplanned = 0;
        $gapMinutes = 0;
        $day = Carbon::parse($date)->startOfDay();
        $punchList = $dayPunches->values();
        foreach ($sessions as $index => $session) {
            $touchesBlock = false;
            foreach ($blockWindows as [$start, $end]) {
                if ($session[0] < $end && $start < $session[1]) {
                    $touchesBlock = true;
                    break;
                }
            }
            if (! $touchesBlock) {
                $unplanned++;
            } elseif (! $session[2]) {
                // Alleen gesloten sessies leveren meetbare "extra tijd" op;
                // een open sessie loopt nog en heeft geen definitief einde.
                $gapMinutes += $this->minutesBetweenBlocks($session, $blockWindows, $punchList->get($index), $day);
            }
        }

        return [
            'status' => $this->aggregate($blocks, $unplanned, $gapMinutes, $tolerance),
            'blocks' => $blocks,
            'gap_minutes' => $gapMinutes,
            'unplanned_sessions' => $unplanned,
        ];
    }

    /**
     * @param  Collection<int, array{0: int, 1: int, 2: bool}>  $sessions
     * @param  Collection<int, WorkShift>  $dayPunches
     */
    private function blockStatus(
        PlannedShift $block,
        Collection $sessions,
        Collection $dayPunches,
        array $blockWindows,
        string $date,
        Carbon $now,
        int $tolerance,
        bool $halfDayLeave = false,
    ): string {
        if ($block->start_time === null || $block->end_time === null) {
            return RosterAttendanceStatus::Deviation->value;
        }

        $start = ShiftType::timeToMinutes($block->start_time);
        $end = ShiftType::timeToMinutes($block->end_time);
        [$spanStart, $spanEnd] = $this->attendanceSpan($block);

        $covering = $sessions->filter(
            fn (array $session) => $session[0] < $spanEnd && $spanStart < $session[1],
        )->values();

        if ($covering->isEmpty()) {
            return $this->plannedEndPassed($block, $date, $now)
                ? RosterAttendanceStatus::Missing->value
                : RosterAttendanceStatus::None->value;
        }

        $firstIn = $covering->min(fn (array $session) => $session[0]);
        $hasOpen = $covering->contains(fn (array $session) => $session[2]);
        $lastOut = $covering->max(fn (array $session) => $session[1]);

        // Halve dag verlof: maar een deel van de dienst wordt gewerkt. Geen
        // te vroeg of te laat; alleen een vergeten uitklok blijft een afwijking.
        if ($halfDayLeave) {
            return $hasOpen && $this->plannedClockOutWindowPassed($block, $date, $now, $tolerance)
                ? RosterAttendanceStatus::Deviation->value
                : RosterAttendanceStatus::Ok->value;
        }

        // Een sessie die al liep toen het blok begon en ook een ander blok
        // raakt (brug vanuit een vroeger blok) voldoet aan de start.
        $bridgesIn = $covering->contains(
            fn (array $session) => $session[0] <= $start
                && $this->touchesOtherBlock($session, $blockWindows, [$start, $end]),
        );
        if ($block->hasGlide()) {
            return $this->glideBlockStatus($block, $dayPunches, (int) $firstIn, (int) $lastOut, $hasOpen, $date, $now);
        }

        if (! $bridgesIn && ! $this->withinAttendanceWindow($firstIn, $start, $tolerance)) {
            return RosterAttendanceStatus::Deviation->value;
        }

        if ($hasOpen) {
            return $this->plannedClockOutWindowPassed($block, $date, $now, $tolerance)
                ? RosterAttendanceStatus::Deviation->value
                : RosterAttendanceStatus::Ok->value;
        }

        if ($this->withinAttendanceWindow($lastOut, $end, $tolerance)) {
            return RosterAttendanceStatus::Ok->value;
        }

        if ($lastOut < $end - $tolerance) {
            return RosterAttendanceStatus::Deviation->value;
        }

        // Uitklok ver na blok-einde: ok als dezelfde sessie doorloopt naar een
        // volgend blok (brug) — de doorgeklokte tussen-tijd telt als gap op
        // dag-niveau. Anders blijft het een afwijking (te laat uitgeklokt).
        $bridges = $covering->contains(fn (array $session) => $session[1] > $end && $this->touchesOtherBlock($session, $blockWindows, [$start, $end]));

        return $bridges ? RosterAttendanceStatus::Ok->value : RosterAttendanceStatus::Deviation->value;
    }

    /**
     * Raakt deze sessie een ander werkblok dan het eigen venster?
     *
     * @param  array{0: int, 1: int}  $session
     * @param  list<array{0: int, 1: int}>  $blockWindows
     * @param  array{0: int, 1: int}  $ownWindow
     */
    private function touchesOtherBlock(array $session, array $blockWindows, array $ownWindow): bool
    {
        foreach ($blockWindows as [$start, $end]) {
            if ($start === $ownWindow[0] && $end === $ownWindow[1]) {
                continue;
            }
            if ($session[0] < $end && $start < $session[1]) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<int, string>  $blocks
     */
    private function aggregate(array $blocks, int $unplannedSessions, int $gapMinutes, int $tolerance): string
    {
        $statuses = array_filter(
            $blocks,
            fn (string $status) => $status !== RosterAttendanceStatus::None->value,
        );

        if (in_array(RosterAttendanceStatus::Missing->value, $statuses, true)) {
            return RosterAttendanceStatus::Missing->value;
        }
        if (in_array(RosterAttendanceStatus::Deviation->value, $statuses, true)) {
            return RosterAttendanceStatus::Deviation->value;
        }
        if ($unplannedSessions > 0) {
            return RosterAttendanceStatus::Unplanned->value;
        }
        if ($gapMinutes > $tolerance) {
            return RosterAttendanceStatus::Gap->value;
        }

        return $statuses !== [] ? RosterAttendanceStatus::Ok->value : RosterAttendanceStatus::None->value;
    }

    /**
     * Session as [start-minute, end-minute, is-open] within the clock-in day.
     * End is clipped to the day boundary; an open session runs to +∞ so it
     * still overlaps and keeps covering its block.
     *
     * @return array{0: int, 1: int, 2: bool}
     */
    private function sessionInterval(WorkShift $punch): array
    {
        $in = $this->punchMinutes($punch->clock_in_at);

        if ($punch->clock_out_at === null) {
            return [$in, 24 * 60 + 1, true];
        }

        $out = $this->punchMinutes($punch->clock_out_at);
        if ($punch->clock_out_at->isAfter($punch->clock_in_at->copy()->endOfDay())) {
            $out = 24 * 60;
        }

        return [$in, max($out, $in + 1), false];
    }

    /**
     * Doorgeklokte minuten in de gaten tussen opeenvolgende werkblokken,
     * min de geregistreerde pauzes in die gaten.
     *
     * @param  array{0: int, 1: int}  $session
     * @param  list<array{0: int, 1: int}>  $blockWindows
     */
    private function minutesBetweenBlocks(array $session, array $blockWindows, ?WorkShift $punch, Carbon $day): int
    {
        // Blokvensters overlappen elkaar nooit (save-time validatie).
        usort($blockWindows, fn (array $a, array $b) => $a[0] <=> $b[0]);
        $sessionEnd = min($session[1], 24 * 60);

        $breaks = [];
        foreach ($punch?->breaks ?? [] as $break) {
            if (! $break instanceof WorkBreak || $break->started_at === null || $break->ended_at === null) {
                continue;
            }
            $breaks[] = [$this->minuteOnDay($break->started_at, $day), $this->minuteOnDay($break->ended_at, $day)];
        }

        $minutes = 0;
        for ($i = 1, $count = count($blockWindows); $i < $count; $i++) {
            $gapStart = max($session[0], $blockWindows[$i - 1][1]);
            $gapEnd = min($sessionEnd, $blockWindows[$i][0]);
            if ($gapEnd <= $gapStart) {
                continue;
            }

            $inGap = $gapEnd - $gapStart;
            foreach ($breaks as [$breakStart, $breakEnd]) {
                $inGap -= max(0, min($gapEnd, $breakEnd) - max($gapStart, $breakStart));
            }
            $minutes += max(0, $inGap);
        }

        return $minutes;
    }

    /**
     * @param  Collection<int, WorkShift>  $dayPunches
     */
    private function glideBlockStatus(
        PlannedShift $block,
        Collection $dayPunches,
        int $firstIn,
        int $lastOut,
        bool $hasOpen,
        string $date,
        Carbon $now,
    ): string {
        $inStart = ShiftType::timeToMinutes((string) $block->glide_in_start);
        $inEnd = ShiftType::timeToMinutes((string) $block->glide_in_end);
        $outStart = ShiftType::timeToMinutes((string) $block->glide_out_start);
        $outEnd = ShiftType::timeToMinutes((string) $block->glide_out_end);

        if ($firstIn < $inStart || $firstIn > $inEnd) {
            return RosterAttendanceStatus::Deviation->value;
        }

        if ($hasOpen) {
            if ($this->clockInstantPassed($date, $now, $outEnd)) {
                return RosterAttendanceStatus::Deviation->value;
            }
        } elseif ($lastOut < $outStart || $lastOut > $outEnd) {
            return RosterAttendanceStatus::Deviation->value;
        }

        if ($this->glideBreakSticksOut($block, $dayPunches, $date, $now)) {
            return RosterAttendanceStatus::Deviation->value;
        }

        return RosterAttendanceStatus::Ok->value;
    }

    /**
     * @param  Collection<int, WorkShift>  $dayPunches
     */
    private function glideBreakSticksOut(PlannedShift $block, Collection $dayPunches, string $date, Carbon $now): bool
    {
        $windowStart = ShiftType::timeToMinutes((string) $block->glide_break_start);
        $windowEnd = ShiftType::timeToMinutes((string) $block->glide_break_end);
        $day = Carbon::parse($date)->startOfDay();
        [$spanStart, $spanEnd] = $this->attendanceSpan($block);

        foreach ($dayPunches as $punch) {
            $session = $this->sessionInterval($punch);
            if (! ($session[0] < $spanEnd && $spanStart < $session[1])) {
                continue;
            }

            foreach ($punch->breaks as $break) {
                if (! $break instanceof WorkBreak || $break->started_at === null) {
                    continue;
                }
                $start = $this->minuteOnDay($break->started_at, $day);
                $end = $this->minuteOnDay($break->ended_at ?? $now, $day);
                if ($start < $windowStart || $end > $windowEnd) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function attendanceSpan(PlannedShift $shift): array
    {
        if ($shift->hasGlide()) {
            return [
                ShiftType::timeToMinutes((string) $shift->glide_in_start),
                ShiftType::timeToMinutes((string) $shift->glide_out_end),
            ];
        }

        return [
            ShiftType::timeToMinutes((string) $shift->start_time),
            ShiftType::timeToMinutes((string) $shift->end_time),
        ];
    }

    private function minuteOnDay(Carbon $at, Carbon $day): int
    {
        if ($at->lt($day)) {
            return 0;
        }
        if ($at->toDateString() !== $day->toDateString()) {
            return 24 * 60;
        }

        return ($at->hour * 60) + $at->minute;
    }

    private function clockInstantPassed(string $date, Carbon $now, int $minutes): bool
    {
        if ($date < $now->toDateString()) {
            return true;
        }
        if ($date > $now->toDateString()) {
            return false;
        }

        return $now->greaterThanOrEqualTo(Carbon::parse($date)->startOfDay()->addMinutes($minutes));
    }

    private function toleranceMinutes(): int
    {
        return max(0, (int) config('time.roster_attendance_tolerance_minutes', 15));
    }

    private function punchMinutes(Carbon $at): int
    {
        return ($at->hour * 60) + $at->minute;
    }

    /**
     * Tot N minuten te vroeg telt mee; N minuten te laat is een afwijking.
     * Tolerance 0 = exact op de geplande minuut.
     */
    private function withinAttendanceWindow(int $actual, int $planned, int $tolerance): bool
    {
        if ($tolerance <= 0) {
            return $actual === $planned;
        }

        return $actual >= ($planned - $tolerance) && $actual < ($planned + $tolerance);
    }

    private function plannedClockOutWindowPassed(
        PlannedShift $planned,
        string $date,
        Carbon $now,
        int $tolerance,
    ): bool {
        if ($date < $now->toDateString()) {
            return true;
        }

        if ($date > $now->toDateString()) {
            return false;
        }

        if ($planned->end_time === null) {
            return $now->greaterThanOrEqualTo(Carbon::parse($date)->endOfDay()->addMinutes($tolerance));
        }

        $endMinutes = $planned->hasGlide()
            ? ShiftType::timeToMinutes((string) $planned->glide_out_end)
            : ShiftType::timeToMinutes($planned->end_time);
        $grace = $planned->hasGlide() ? 0 : $tolerance;
        $windowEnd = Carbon::parse($date)->startOfDay()->addMinutes($endMinutes + $grace);

        return $now->greaterThanOrEqualTo($windowEnd);
    }

    private function plannedEndPassed(PlannedShift $planned, string $date, Carbon $now): bool
    {
        if ($date < $now->toDateString()) {
            return true;
        }

        if ($date > $now->toDateString()) {
            return false;
        }

        $endTime = $planned->hasGlide() ? $planned->glide_out_end : $planned->end_time;
        if ($endTime === null) {
            return $now->greaterThanOrEqualTo(Carbon::parse($date)->endOfDay());
        }

        $endMinutes = ShiftType::timeToMinutes((string) $endTime);
        $plannedEnd = Carbon::parse($date)->startOfDay()->addMinutes($endMinutes);

        return $now->greaterThanOrEqualTo($plannedEnd);
    }
}
