<?php

namespace App\Support\Time;

use App\Enums\ShiftTypeKind;
use App\Exceptions\RosterValidationException;
use App\Models\PayrollCode;
use App\Models\ShiftType;
use App\Models\Unit;
use App\Support\Validation\TextDescriptionLimits;
use Illuminate\Support\Collection;

/**
 * Gedeelde blok-normalisatie voor rooster-schrijfpaden: shift-type-resolutie,
 * tijdformaat, unit-regels en notitie-afkapping. Gebruikt door
 * SavePlannedDayAction en CorrectPlannedShiftAction zodat gewone saves en
 * geauditeerde correcties identieke regels volgen.
 */
final class RosterBlockNormalizer
{
    /**
     * @param  array{id?: int|null, shift_type_id?: int|null, start_time?: ?string, end_time?: ?string, break_minutes?: int|null, unit_id?: int|null, description?: ?string, half_day?: bool|null}  $block
     * @param  Collection<int, ShiftType>  $types
     * @param  Collection<int, Unit>  $units
     * @param  list<int>|null  $locationPriority  locaties van de uitvoerder (ShiftTypeLocations::priorityFor); null = niet controleren
     * @param  Collection<int, PayrollCode>|null  $payrollCodes  alle looncodes van de tenant op id; null = looncodes niet behandelen
     * @param  list<int>  $keepPayrollCodeIds  inactieve codes die al op deze dag stonden en mogen blijven
     * @return array{shift_type_id: ?int, kind: string, unit_id: ?int, unit_code: ?string, unit_name: ?string, location_id: ?int, start_time: ?string, end_time: ?string, break_minutes: int, description: ?string, glide_in_start: ?string, glide_in_end: ?string, glide_break_start: ?string, glide_break_end: ?string, glide_out_start: ?string, glide_out_end: ?string, planned_minutes: ?int, day_portion?: ?float}
     */
    public static function normalize(
        array $block,
        Collection $types,
        Collection $units,
        int $index,
        ?array $locationPriority = null,
        ?Collection $payrollCodes = null,
        array $keepPayrollCodeIds = [],
    ): array {
        $typeId = $block['shift_type_id'] ?? null;
        $typeId = $typeId !== null && $typeId !== '' ? (int) $typeId : null;

        $resolved = [
            'shift_type_id' => null,
            'kind' => ShiftTypeKind::Work->value,
            'start_time' => null,
            'end_time' => null,
            'break_minutes' => (int) ($block['break_minutes'] ?? 0),
            ...ShiftType::emptyGlide(),
            'description' => trim((string) ($block['description'] ?? '')) !== ''
                ? mb_substr(trim((string) $block['description']), 0, TextDescriptionLimits::MAX)
                : null,
        ];

        if ($typeId !== null) {
            /** @var ?ShiftType $type */
            $type = $types->first(fn (ShiftType $shiftType) => (int) $shiftType->id === $typeId);
            if (! $type instanceof ShiftType || ! $type->is_active) {
                throw new RosterValidationException(
                    'time.schedule.errors.unknown_code',
                    cells: [['index' => $index, 'error' => 'time.schedule.errors.unknown_code']],
                );
            }
            $resolved['shift_type_id'] = $typeId;
            $resolved['kind'] = $type->kind->value;
            if ($type->kind->isWork()) {
                $resolved['start_time'] = ShiftType::formatTime($type->start_time);
                $resolved['end_time'] = ShiftType::formatTime($type->end_time);
                $resolved['break_minutes'] = (int) $type->break_minutes;
                $resolved = array_merge($resolved, $type->glideSnapshot());
            }
        } else {
            $start = trim((string) ($block['start_time'] ?? ''));
            $end = trim((string) ($block['end_time'] ?? ''));
            if (
                ! preg_match('/^\d{2}:\d{2}$/', $start)
                || ! preg_match('/^\d{2}:\d{2}$/', $end)
            ) {
                throw new RosterValidationException(
                    'time.schedule.errors.invalid_time',
                    cells: [['index' => $index, 'error' => 'time.schedule.errors.invalid_time']],
                );
            }
            if (ShiftType::timeToMinutes($end) <= ShiftType::timeToMinutes($start)) {
                throw new RosterValidationException(
                    'time.schedule.errors.night_not_allowed',
                    cells: [['index' => $index, 'error' => 'time.schedule.errors.night_not_allowed']],
                );
            }
            $resolved['start_time'] = $start;
            $resolved['end_time'] = $end;
        }

        $unitId = $block['unit_id'] ?? null;
        $unitId = $unitId !== null && $unitId !== '' ? (int) $unitId : null;

        if ($resolved['kind'] !== ShiftTypeKind::Work->value && $unitId !== null) {
            throw new RosterValidationException(
                'time.schedule.errors.absence_has_unit',
                cells: [['index' => $index, 'error' => 'time.schedule.errors.absence_has_unit']],
            );
        }

        $resolved['unit_id'] = null;
        $resolved['unit_code'] = null;
        $resolved['unit_name'] = null;
        $resolved['location_id'] = null;

        if ($unitId !== null) {
            /** @var ?Unit $unit */
            $unit = $units->first(fn (Unit $candidate) => (int) $candidate->id === $unitId);
            if (! $unit instanceof Unit) {
                throw new RosterValidationException(
                    'time.schedule.errors.unknown_unit',
                    cells: [['index' => $index, 'error' => 'time.schedule.errors.unknown_unit']],
                );
            }
            $resolved['unit_id'] = $unitId;
            $resolved['unit_code'] = Unit::normalizeRosterCode((string) $unit->roster_code);
            $resolved['unit_name'] = (string) $unit->name;
            $resolved['location_id'] = (int) $unit->location_id;
        }

        // Een shifttype van een andere locatie past niet bij deze groep of
        // bij de locaties van de uitvoerder.
        if ($typeId !== null && isset($type) && $type instanceof ShiftType && ! $type->all_locations) {
            $allowed = $resolved['location_id'] !== null
                ? $type->appliesAt($resolved['location_id'])
                : ShiftTypeLocations::allows($type, $locationPriority);
            if (! $allowed) {
                throw new RosterValidationException(
                    'time.schedule.errors.code_not_at_location',
                    cells: [['index' => $index, 'error' => 'time.schedule.errors.code_not_at_location']],
                );
            }
        }

        if ($payrollCodes !== null) {
            $kind = ShiftTypeKind::from($resolved['kind']);
            if (array_key_exists('payroll_code_id', $block)) {
                $resolved['payroll_code_id'] = self::payrollCodeId($block['payroll_code_id'], $kind, $payrollCodes, $keepPayrollCodeIds, $index);
            }
            $resolved['default_payroll_code_id'] = isset($type) && $type instanceof ShiftType
                ? self::defaultPayrollCodeId($type, $payrollCodes)
                : null;
        }

        // Halve dag kan alleen bij verlof. Zonder sleutel blijft de bestaande
        // waarde van het blok staan (bv. een save die het vinkje niet kent).
        if (array_key_exists('half_day', $block)) {
            $resolved['day_portion'] = $resolved['kind'] === ShiftTypeKind::Leave->value && (bool) $block['half_day']
                ? 0.5
                : null;
        }

        return $resolved;
    }

    /**
     * Standaardcode van een shifttype, alleen als ze nog actief is en bij
     * de soort past. Anders blijft de dag zonder code.
     *
     * @param  Collection<int, PayrollCode>  $payrollCodes  op id
     */
    public static function defaultPayrollCodeId(ShiftType $type, Collection $payrollCodes): ?int
    {
        $id = $type->default_payroll_code_id;
        if ($id === null) {
            return null;
        }

        $code = $payrollCodes->get((int) $id);

        return $code instanceof PayrollCode && $code->is_active && $code->kind === $type->kind
            ? (int) $code->id
            : null;
    }

    /**
     * Een gekozen code hoort bij de tenant, past bij de soort van het blok
     * en is actief (of stond al op die dag).
     *
     * @param  Collection<int, PayrollCode>  $payrollCodes
     * @param  list<int>  $keepIds
     */
    public static function payrollCodeId(mixed $value, ShiftTypeKind $kind, Collection $payrollCodes, array $keepIds, int $index = 0): ?int
    {
        if ($value === null || $value === '' || (int) $value === 0) {
            return null;
        }

        $code = $payrollCodes->get((int) $value);
        if (! $code instanceof PayrollCode
            || $code->kind !== $kind
            || (! $code->is_active && ! in_array((int) $code->id, $keepIds, true))) {
            throw new RosterValidationException(
                'time.payroll_codes.errors.code_kind_mismatch',
                cells: [['index' => $index, 'error' => 'time.payroll_codes.errors.code_kind_mismatch']],
            );
        }

        return (int) $code->id;
    }
}
