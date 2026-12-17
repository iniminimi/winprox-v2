<?php

namespace App\Data\Time;

use App\Enums\RosterAttendanceStatus;
use App\Enums\ShiftTypeColor;

final class RosterWeekSnapshot
{
    /**
     * @param  list<string>  $dates
     * @param  list<string>  $dayLabels
     * @param  list<array<string, mixed>>  $workers
     * @param  array<string, array<string, mixed>>  $cells
     * @param  list<array<string, mixed>>  $types
     * @param  list<array<string, mixed>>  $teams
     * @param  list<array<string, mixed>>  $locations
     * @param  list<array<string, mixed>>  $units
     * @param  list<int>  $dayNumbers
     * @param  array<string, array{status: string, blocks: array<int, string>, gap_minutes: int, unplanned_sessions: int}>  $attendance
     * @param  array<string, string>  $attendanceMessages
     * @param  list<array<string, mixed>>  $rows
     * @param  list<array{key: string, title: string, hint: string, width: int}>  $hoursColumns
     * @param  array<string, array{kind: string, label: string}>  $dayFlags
     * @param  array<string, array{kind: string, request_id: int}>  $pendingAbsences
     * @param  array<string, string>  $pendingAbsenceMessages
     * @param  array<string, list<string>>  $replacedAbsenceOrigins  workerId:date → display lines of prior duties
     */
    public function __construct(
        public string $weekStart,
        public string $weekEnd,
        public array $dates,
        public array $dayLabels,
        public array $workers,
        public array $cells,
        public array $types,
        public array $teams,
        public bool $weekPublished,
        public bool $nightShifts,
        public string $period = 'week',
        public string $monthLabel = '',
        public array $dayNumbers = [],
        public array $attendance = [],
        public array $attendanceMessages = [],
        public array $locations = [],
        public array $units = [],
        public array $rows = [],
        public bool $groupMode = false,
        public array $hoursColumns = [],
        public array $dayFlags = [],
        public array $pendingAbsences = [],
        public array $pendingAbsenceMessages = [],
        public array $replacedAbsenceOrigins = [],
    ) {}

    /**
     * Aantal worker×dag-cellen met een foutief inprikmoment in deze weergave.
     */
    public function attendanceFaultCount(): int
    {
        return count(array_filter(
            $this->attendance,
            fn (mixed $entry) => self::isAttendanceFault($entry),
        ));
    }

    /**
     * Zelfde snapshot zonder inklokindicatoren (fouten en ok). De concept-ring
     * blijft: die meldt dat de planning nog niet gepubliceerd is.
     */
    public function withoutAttendance(): self
    {
        $copy = clone $this;
        $copy->attendance = array_filter(
            $this->attendance,
            fn (mixed $entry) => self::attendanceStatus($entry) === RosterAttendanceStatus::Draft,
        );

        return $copy;
    }

    private static function isAttendanceFault(mixed $entry): bool
    {
        return self::attendanceStatus($entry)?->isFault() ?? false;
    }

    private static function attendanceStatus(mixed $entry): ?RosterAttendanceStatus
    {
        $status = is_array($entry) ? ($entry['status'] ?? '') : $entry;

        return RosterAttendanceStatus::tryFrom((string) $status);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'week_start' => $this->weekStart,
            'week_end' => $this->weekEnd,
            'dates' => $this->dates,
            'day_labels' => $this->dayLabels,
            'workers' => $this->workers,
            'cells' => $this->cells,
            'types' => $this->types,
            'teams' => $this->teams,
            'locations' => $this->locations,
            'units' => $this->units,
            'rows' => $this->rows,
            'group_mode' => $this->groupMode,
            'week_published' => $this->weekPublished,
            'night_shifts' => $this->nightShifts,
            'free_color' => ShiftTypeColor::freeTime()->value,
            'period' => $this->period,
            'month_label' => $this->monthLabel,
            'day_numbers' => $this->dayNumbers,
            'attendance' => $this->attendance,
            'attendance_messages' => $this->attendanceMessages,
            'hours_columns' => $this->hoursColumns,
            'day_flags' => $this->dayFlags,
            'off_day_label' => __('time.schedule.day_flag.off_day'),
            'pending_absences' => $this->pendingAbsences,
            'pending_absence_messages' => $this->pendingAbsenceMessages,
            'replaced_absence_origins' => $this->replacedAbsenceOrigins,
            'replaced_absence_origin_heading' => __('time.schedule.replaced_absence_origin_heading'),
            'error_messages' => [
                'time.schedule.errors.unknown_code' => __('time.schedule.errors.unknown_code'),
                'time.schedule.errors.ambiguous_code' => __('time.schedule.errors.ambiguous_code'),
                'time.schedule.errors.code_not_at_location' => __('time.schedule.errors.code_not_at_location'),
                'time.schedule.errors.unknown_unit' => __('time.schedule.errors.unknown_unit'),
                'time.schedule.errors.ambiguous_unit' => __('time.schedule.errors.ambiguous_unit'),
                'time.schedule.errors.ambiguous_blocks' => __('time.schedule.errors.ambiguous_blocks'),
                'time.schedule.errors.absence_has_unit' => __('time.schedule.errors.absence_has_unit'),
                'time.schedule.errors.invalid_time' => __('time.schedule.errors.invalid_time'),
                'time.schedule.errors.night_not_allowed' => __('time.schedule.errors.night_not_allowed'),
            ],
        ];
    }
}
