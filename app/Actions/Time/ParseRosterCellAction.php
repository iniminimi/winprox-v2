<?php

namespace App\Actions\Time;

use App\Data\Time\RosterCellData;
use App\Enums\RosterCellKind;
use App\Enums\ShiftTypeKind;
use App\Models\ShiftType;
use App\Models\Unit;
use App\Support\Time\ShiftTypeLocations;
use Illuminate\Support\Collection;

class ParseRosterCellAction
{
    /**
     * Parse één of meer blokken uit een grid-cel.
     * Scheiding: " · " (canonical, kopieerbaar) of legacy newlines tussen
     * volledige blokken — niet duty\\nunit (dat blijft één stacked cel).
     *
     * @param  Collection<int, ShiftType>|list<ShiftType>  $shiftTypes
     * @param  Collection<int, Unit>|list<Unit>  $units
     * @param  list<int>|null  $locationPriority  zie ShiftTypeLocations::priorityFor
     * @return list<RosterCellData>
     */
    public function handleAll(string $raw, Collection|array $shiftTypes, Collection|array $units = [], ?array $locationPriority = null): array
    {
        $parts = $this->splitBlocks($raw);
        if ($parts === ['']) {
            return [new RosterCellData(RosterCellKind::Empty, '')];
        }

        return array_map(
            fn (string $part) => $this->handle($part, $shiftTypes, $units, $locationPriority),
            $parts,
        );
    }

    /**
     * @param  Collection<int, ShiftType>|list<ShiftType>  $shiftTypes
     * @param  Collection<int, Unit>|list<Unit>  $units
     * @param  list<int>|null  $locationPriority  zie ShiftTypeLocations::priorityFor
     */
    public function handle(string $raw, Collection|array $shiftTypes, Collection|array $units = [], ?array $locationPriority = null): RosterCellData
    {
        $trimmed = trim($raw);
        if ($trimmed === '') {
            return new RosterCellData(RosterCellKind::Empty, '');
        }

        $split = $this->splitDutyAndUnit($trimmed);
        if ($split === null) {
            return new RosterCellData(
                kind: RosterCellKind::Invalid,
                raw: $raw,
                errorKey: 'time.schedule.errors.unknown_code',
            );
        }

        [$duty, $unitToken] = $split;
        $types = Collection::make($shiftTypes);
        // Een groep in de cel bepaalt de locatie van de code.
        $unitLocation = $unitToken !== null ? $this->unitLocation($unitToken, Collection::make($units)) : null;
        $parsed = str_contains($duty, '-')
            ? $this->parseFreeTime($duty, $raw)
            : $this->parseCode($duty, $types, $raw, $unitLocation !== null ? [$unitLocation] : $locationPriority);

        if ($parsed->kind === RosterCellKind::Invalid || $unitToken === null) {
            return $parsed;
        }

        if ($parsed->kind === RosterCellKind::Absence) {
            return new RosterCellData(
                kind: RosterCellKind::Invalid,
                raw: $raw,
                errorKey: 'time.schedule.errors.absence_has_unit',
            );
        }

        return $this->withUnit($parsed, $unitToken, Collection::make($units), $raw);
    }

    /**
     * @return list<string>
     */
    private function splitBlocks(string $raw): array
    {
        $trimmed = trim(str_replace(["\r\n", "\r"], "\n", $raw));
        if ($trimmed === '') {
            return [''];
        }

        if (str_contains($trimmed, '·')) {
            $parts = preg_split('/\s*·\s*/u', $trimmed) ?: [];
            $parts = array_values(array_filter(
                array_map('trim', $parts),
                fn (string $part) => $part !== '',
            ));

            return $parts !== [] ? $parts : [''];
        }

        if (str_contains($trimmed, "\n")) {
            $lines = array_values(array_filter(
                array_map('trim', explode("\n", $trimmed)),
                fn (string $part) => $part !== '',
            ));
            if (count($lines) > 1 && $this->linesAreSeparateBlocks($lines)) {
                return $lines;
            }
        }

        return [$trimmed];
    }

    /**
     * @param  list<string>  $lines
     */
    private function linesAreSeparateBlocks(array $lines): bool
    {
        // duty\\nunit (één stacked cel): tweede regel is alleen een groepscode.
        if (count($lines) === 2
            && ! str_contains($lines[0], '/')
            && ! str_contains($lines[1], '-')
            && (bool) preg_match('/^[A-Za-z0-9]{1,8}$/', $lines[1])
        ) {
            return false;
        }

        return true;
    }

    /**
     * @return array{0: string, 1: ?string}|null
     */
    private function splitDutyAndUnit(string $raw): ?array
    {
        $normalized = str_replace(["\r\n", "\r", "\n"], '/', $raw);

        if (str_contains($normalized, '/')) {
            $parts = array_map('trim', explode('/', $normalized, 2));
            if (count($parts) !== 2 || $parts[0] === '' || $parts[1] === '' || str_contains($parts[1], '/')) {
                return null;
            }

            return [$parts[0], $parts[1]];
        }

        if (preg_match('/^(\d{1,2}:?\d{2}\s*-\s*\d{1,2}:?\d{2})(?:\s+(\S+))?$/', $raw, $matches)) {
            $unit = isset($matches[2]) && $matches[2] !== '' ? $matches[2] : null;

            return [$matches[1], $unit];
        }

        if (preg_match('/^(\S+)\s+(\S+)$/', $raw, $matches)) {
            return [$matches[1], $matches[2]];
        }

        return [$raw, null];
    }

    /**
     * @param  Collection<int, ShiftType>  $types
     */
    private function parseCode(string $raw, Collection $types, string $original, ?array $locationPriority): RosterCellData
    {
        $code = ShiftType::normalizeCode($raw);
        $candidates = $types
            ->filter(fn (ShiftType $shiftType) => $shiftType->code === $code && $shiftType->is_active)
            ->values();
        [$type, $errorKey] = ShiftTypeLocations::pick($candidates, $locationPriority);

        if (! $type instanceof ShiftType) {
            return new RosterCellData(
                kind: RosterCellKind::Invalid,
                raw: $original,
                errorKey: $errorKey ?? 'time.schedule.errors.unknown_code',
            );
        }

        if ($type->kind->isAbsence()) {
            return new RosterCellData(
                kind: RosterCellKind::Absence,
                raw: $original,
                code: $type->code,
                shiftTypeId: (int) $type->id,
                startTime: null,
                endTime: null,
                breakMinutes: 0,
                shiftTypeKind: $type->kind,
            );
        }

        $glide = $type->glideSnapshot();

        return new RosterCellData(
            kind: RosterCellKind::ShiftType,
            raw: $original,
            code: $type->code,
            shiftTypeId: (int) $type->id,
            startTime: ShiftType::formatTime($type->start_time),
            endTime: ShiftType::formatTime($type->end_time),
            breakMinutes: (int) $type->break_minutes,
            shiftTypeKind: ShiftTypeKind::Work,
            glideInStart: $glide['glide_in_start'],
            glideInEnd: $glide['glide_in_end'],
            glideBreakStart: $glide['glide_break_start'],
            glideBreakEnd: $glide['glide_break_end'],
            glideOutStart: $glide['glide_out_start'],
            glideOutEnd: $glide['glide_out_end'],
            plannedMinutes: $glide['planned_minutes'],
        );
    }

    private function parseFreeTime(string $raw, string $original): RosterCellData
    {
        if (! preg_match('/^(\d{1,2}):?(\d{2})\s*-\s*(\d{1,2}):?(\d{2})$/', $raw, $matches)) {
            return new RosterCellData(
                kind: RosterCellKind::Invalid,
                raw: $original,
                errorKey: 'time.schedule.errors.invalid_time',
            );
        }

        $startHour = (int) $matches[1];
        $startMinute = (int) $matches[2];
        $endHour = (int) $matches[3];
        $endMinute = (int) $matches[4];

        if (
            $startHour > 23 || $endHour > 23
            || $startMinute > 59 || $endMinute > 59
        ) {
            return new RosterCellData(
                kind: RosterCellKind::Invalid,
                raw: $original,
                errorKey: 'time.schedule.errors.invalid_time',
            );
        }

        $start = sprintf('%02d:%02d', $startHour, $startMinute);
        $end = sprintf('%02d:%02d', $endHour, $endMinute);
        $startMinutes = ShiftType::timeToMinutes($start);
        $endMinutes = ShiftType::timeToMinutes($end);

        if ($endMinutes <= $startMinutes) {
            return new RosterCellData(
                kind: RosterCellKind::Invalid,
                raw: $original,
                errorKey: 'time.schedule.errors.night_not_allowed',
            );
        }

        return new RosterCellData(
            kind: RosterCellKind::FreeTime,
            raw: $original,
            startTime: $start,
            endTime: $end,
            breakMinutes: 0,
            shiftTypeKind: ShiftTypeKind::Work,
        );
    }

    /**
     * @param  Collection<int, Unit>  $units
     */
    private function unitLocation(string $token, Collection $units): ?int
    {
        $code = Unit::normalizeRosterCode($token);
        $matches = $units->filter(
            fn (Unit $unit) => $unit->is_active && Unit::normalizeRosterCode((string) $unit->roster_code) === $code,
        );

        return $matches->count() === 1 ? (int) $matches->first()->location_id : null;
    }

    /**
     * @param  Collection<int, Unit>  $units
     */
    private function withUnit(RosterCellData $parsed, string $token, Collection $units, string $original): RosterCellData
    {
        $code = Unit::normalizeRosterCode($token);
        if ($code === '' || strlen($code) > 8 || ! preg_match('/^[A-Z0-9]+$/', $code)) {
            return new RosterCellData(
                kind: RosterCellKind::Invalid,
                raw: $original,
                errorKey: 'time.schedule.errors.unknown_unit',
            );
        }

        $matches = $units->filter(
            fn (Unit $unit) => $unit->is_active && Unit::normalizeRosterCode((string) $unit->roster_code) === $code,
        )->values();

        if ($matches->count() === 0) {
            return new RosterCellData(
                kind: RosterCellKind::Invalid,
                raw: $original,
                errorKey: 'time.schedule.errors.unknown_unit',
            );
        }

        if ($matches->count() > 1) {
            return new RosterCellData(
                kind: RosterCellKind::Invalid,
                raw: $original,
                errorKey: 'time.schedule.errors.ambiguous_unit',
                ambiguousCount: $matches->count(),
            );
        }

        /** @var Unit $unit */
        $unit = $matches->first();

        return new RosterCellData(
            kind: $parsed->kind,
            raw: $original,
            code: $parsed->code,
            shiftTypeId: $parsed->shiftTypeId,
            startTime: $parsed->startTime,
            endTime: $parsed->endTime,
            breakMinutes: $parsed->breakMinutes,
            shiftTypeKind: $parsed->shiftTypeKind,
            glideInStart: $parsed->glideInStart,
            glideInEnd: $parsed->glideInEnd,
            glideBreakStart: $parsed->glideBreakStart,
            glideBreakEnd: $parsed->glideBreakEnd,
            glideOutStart: $parsed->glideOutStart,
            glideOutEnd: $parsed->glideOutEnd,
            unitId: (int) $unit->id,
            unitCode: $code,
            unitName: (string) $unit->name,
            locationId: (int) $unit->location_id,
        );
    }
}
