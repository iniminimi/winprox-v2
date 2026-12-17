<?php

namespace App\Actions\Time;

use App\Data\Time\SaveShiftTypeData;
use App\Enums\RosterCellKind;
use App\Events\Time\ShiftTypeSaved;
use App\Exceptions\RosterValidationException;
use App\Models\Location;
use App\Models\PayrollCode;
use App\Models\ShiftType;
use App\Models\Tenant;
use App\Support\Time\TimeModuleAccess;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class SaveShiftTypeAction
{
    public function __construct(private ParseRosterCellAction $parseCell) {}

    /**
     * @param  list<int>|null  $actorLocationIds  locaties van een beperkte medewerker; null = alle locaties
     */
    public function handle(
        Tenant $tenant,
        SaveShiftTypeData $data,
        ?int $actorUserId,
        ?int $shiftTypeId = null,
        ?array $actorLocationIds = null,
    ): ShiftType {
        [$payload, $locationIds, $shareWith] = $this->payload($tenant, $data, $shiftTypeId, $actorLocationIds);

        $shiftType = DB::transaction(function () use ($payload, $locationIds, $shareWith, $shiftTypeId) {
            if ($shareWith instanceof ShiftType) {
                // Zelfde code en uren op een andere locatie: één shifttype
                // delen in plaats van een kopie met dezelfde code.
                $shareWith->locations()->syncWithoutDetaching($locationIds);

                return $shareWith;
            }

            if ($shiftTypeId !== null) {
                $shiftType = ShiftType::query()->whereKey($shiftTypeId)->firstOrFail();
                $shiftType->update($payload);
            } else {
                $shiftType = ShiftType::create($payload);
            }
            $shiftType->locations()->sync($payload['all_locations'] ? [] : $locationIds);

            return $shiftType;
        });

        $fresh = $shiftType->fresh(['locations']);
        event(new ShiftTypeSaved($fresh, $actorUserId));

        return $fresh;
    }

    /**
     * @param  list<int>|null  $actorLocationIds
     * @return ?ShiftType het bestaande type waarmee deze nieuwe shift gedeeld wordt
     */
    public function assertSavable(Tenant $tenant, SaveShiftTypeData $data, ?int $shiftTypeId = null, ?array $actorLocationIds = null): ?ShiftType
    {
        return $this->payload($tenant, $data, $shiftTypeId, $actorLocationIds)[2];
    }

    /**
     * @param  list<int>|null  $actorLocationIds
     * @return array{0: array<string, mixed>, 1: list<int>, 2: ?ShiftType}
     */
    private function payload(Tenant $tenant, SaveShiftTypeData $data, ?int $shiftTypeId, ?array $actorLocationIds): array
    {
        TimeModuleAccess::assertEnabledForTenantId((int) $tenant->id);

        $code = ShiftType::normalizeCode($data->code);
        if ($code === '' || strlen($code) > 8 || ! preg_match('/^[A-Z0-9]+$/', $code)) {
            throw new RosterValidationException('time.schedule.errors.invalid_code');
        }

        [$startTime, $endTime, $breakMinutes] = $this->normalizedWindow($data);
        $glide = $this->normalizedGlide($data, $startTime, $endTime, $breakMinutes);

        $existing = $shiftTypeId !== null
            ? ShiftType::query()->with('locations:locations.id')->where('tenant_id', $tenant->id)->whereKey($shiftTypeId)->firstOrFail()
            : null;
        [$allLocations, $locationIds] = $this->resolveLocations($tenant, $data, $existing, $actorLocationIds);

        $shareWith = $this->conflictOrShare(
            (int) $tenant->id,
            $code,
            $shiftTypeId,
            $allLocations,
            $locationIds,
            [
                'kind' => $data->kind->value,
                'start_time' => $startTime,
                'end_time' => $endTime,
                'break_minutes' => $breakMinutes,
                ...$glide,
            ],
        );

        return [[
            'tenant_id' => $tenant->id,
            'code' => $code,
            'label' => trim($data->label),
            'kind' => $data->kind,
            'start_time' => $startTime,
            'end_time' => $endTime,
            'break_minutes' => $breakMinutes,
            'color' => $data->color,
            ...$glide,
            'is_active' => $data->isActive,
            'is_replacement_pool' => $data->kind->allowsReplacementPool() ? $data->isReplacementPool : false,
            'all_locations' => $allLocations,
            'default_payroll_code_id' => $this->defaultPayrollCodeId($tenant, $data, $existing),
        ], $locationIds, $shareWith];
    }

    /**
     * Standaardcode: een looncode van de tenant met dezelfde soort als het
     * type. Een inactieve code mag alleen blijven staan als ze al de
     * standaard was.
     */
    private function defaultPayrollCodeId(Tenant $tenant, SaveShiftTypeData $data, ?ShiftType $existing): ?int
    {
        if ($data->defaultPayrollCodeId === null) {
            return null;
        }

        $code = PayrollCode::query()
            ->where('tenant_id', $tenant->id)
            ->whereKey($data->defaultPayrollCodeId)
            ->first();
        $unchanged = $existing instanceof ShiftType
            && (int) $existing->default_payroll_code_id === (int) $data->defaultPayrollCodeId;

        if (! $code instanceof PayrollCode
            || $code->kind !== $data->kind
            || (! $code->is_active && ! $unchanged)) {
            throw new RosterValidationException('time.payroll_codes.errors.default_kind_mismatch');
        }

        return (int) $code->id;
    }

    /**
     * Afwezigheid geldt altijd overal. Een beperkte medewerker kiest alleen
     * de eigen locaties en maakt geen type voor alle locaties.
     *
     * @param  list<int>|null  $actorLocationIds
     * @return array{0: bool, 1: list<int>}
     */
    private function resolveLocations(Tenant $tenant, SaveShiftTypeData $data, ?ShiftType $existing, ?array $actorLocationIds): array
    {
        if ($data->kind->isAbsence()) {
            return [true, []];
        }

        $all = $data->allLocations;
        $ids = $data->locationIds;

        if ($all === null && $ids === null) {
            if ($existing instanceof ShiftType) {
                $all = (bool) $existing->all_locations;
                $ids = $existing->locationIds();
            } else {
                $all = $actorLocationIds === null;
                $ids = $actorLocationIds ?? [];
            }
        }

        $existingGlobal = $existing instanceof ShiftType && $existing->all_locations;

        if ($all === true) {
            if ($actorLocationIds !== null && ! $existingGlobal) {
                throw new RosterValidationException('time.schedule.errors.type_location_outside_scope');
            }

            return [true, []];
        }

        if ($actorLocationIds !== null && $existingGlobal) {
            // Een beperkte medewerker mag een algemeen type niet inperken.
            throw new RosterValidationException('time.schedule.errors.type_location_outside_scope');
        }

        $ids = array_values(array_unique(array_map('intval', $ids ?? [])));
        if ($ids === []) {
            throw new RosterValidationException('time.schedule.errors.type_locations_required');
        }

        $known = Location::query()
            ->where('tenant_id', $tenant->id)
            ->whereIn('id', $ids)
            ->count();
        if ($known !== count($ids)) {
            throw new RosterValidationException('time.schedule.errors.type_locations_required');
        }

        if ($actorLocationIds !== null && array_diff($ids, $actorLocationIds) !== []) {
            throw new RosterValidationException('time.schedule.errors.type_location_outside_scope');
        }

        sort($ids);

        return [false, $ids];
    }

    /**
     * Dezelfde code mag op een andere locatie andere uren hebben, maar nooit
     * twee keer op dezelfde locatie. Een nieuwe shift met dezelfde code en
     * dezelfde uren als een bestaande deelt die (één type, meer locaties).
     *
     * @param  list<int>  $locationIds
     * @param  array<string, mixed>  $definition
     */
    private function conflictOrShare(int $tenantId, string $code, ?int $shiftTypeId, bool $allLocations, array $locationIds, array $definition): ?ShiftType
    {
        $others = ShiftType::query()
            ->with('locations:locations.id')
            ->where('tenant_id', $tenantId)
            ->where('code', $code)
            ->when($shiftTypeId !== null, fn ($q) => $q->whereKeyNot($shiftTypeId))
            ->get();

        if ($others->isEmpty()) {
            return null;
        }

        $same = $allLocations
            ? null
            : $others->first(fn (ShiftType $other) => ! $other->all_locations && $this->sameDefinition($other, $definition));

        if ($same instanceof ShiftType) {
            if ($shiftTypeId !== null) {
                // Wijzigen tot een kopie van een bestaande shift: die delen.
                throw new RosterValidationException('time.schedule.errors.code_share_existing');
            }

            $this->assertNoOverlap(
                $others->reject(fn (ShiftType $other) => $other->is($same)),
                false,
                array_values(array_unique([...$same->locationIds(), ...$locationIds])),
            );

            return $same;
        }

        $this->assertNoOverlap($others, $allLocations, $locationIds);

        return null;
    }

    /**
     * @param  Collection<int, ShiftType>  $others
     * @param  list<int>  $locationIds
     */
    private function assertNoOverlap(Collection $others, bool $allLocations, array $locationIds): void
    {
        foreach ($others as $other) {
            if ($allLocations || $other->all_locations) {
                throw new RosterValidationException('time.schedule.errors.code_taken');
            }
            if (array_intersect($other->locationIds(), $locationIds) !== []) {
                throw new RosterValidationException('time.schedule.errors.code_taken_location');
            }
        }
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    private function sameDefinition(ShiftType $type, array $definition): bool
    {
        if ($type->kind->value !== $definition['kind']) {
            return false;
        }

        foreach (['start_time', 'end_time', ...ShiftType::GLIDE_FIELDS] as $field) {
            if (ShiftType::formatTime($type->{$field}) !== ShiftType::formatTime($definition[$field])) {
                return false;
            }
        }
        if ($type->planned_minutes !== ($definition['planned_minutes'] ?? null)) {
            return false;
        }

        return (int) $type->break_minutes === (int) $definition['break_minutes'];
    }

    /**
     * @return array{0: ?string, 1: ?string, 2: int}
     */
    private function normalizedWindow(SaveShiftTypeData $data): array
    {
        if ($data->kind->isAbsence()) {
            return [null, null, 0];
        }

        $parsed = $this->parseCell->handle((string) $data->startTime.'-'.(string) $data->endTime, collect());
        if ($parsed->kind !== RosterCellKind::FreeTime || $parsed->startTime === null || $parsed->endTime === null) {
            throw new RosterValidationException($parsed->errorKey ?? 'time.schedule.errors.invalid_time');
        }

        return [$parsed->startTime, $parsed->endTime, $data->breakMinutes];
    }

    /**
     * Lege vensters = vaste uren. Drie volledige vensters = glijdag.
     * Bij een glijdag volgen start en einde het venster; de geplande duur is
     * dan het verplichte aantal te presteren netto minuten (planned_minutes),
     * groter dan 0 en niet langer dan het venster min de pauze.
     *
     * @return array<string, string|int|null>
     */
    private function normalizedGlide(SaveShiftTypeData $data, ?string $startTime, ?string $endTime, int $breakMinutes): array
    {
        if ($data->kind->isAbsence() || $startTime === null || $endTime === null) {
            return ShiftType::emptyGlide();
        }

        $raw = [
            'glide_in_start' => $this->blank($data->glideInStart),
            'glide_in_end' => $this->blank($data->glideInEnd),
            'glide_break_start' => $this->blank($data->glideBreakStart),
            'glide_break_end' => $this->blank($data->glideBreakEnd),
            'glide_out_start' => $this->blank($data->glideOutStart),
            'glide_out_end' => $this->blank($data->glideOutEnd),
        ];
        $filled = array_filter($raw, fn (?string $value) => $value !== null);
        if ($filled === []) {
            return ShiftType::emptyGlide();
        }
        if (count($filled) !== count(ShiftType::GLIDE_FIELDS)) {
            throw new RosterValidationException('time.schedule.errors.glide_incomplete');
        }

        $windows = [];
        foreach ([
            ['glide_in_start', 'glide_in_end'],
            ['glide_break_start', 'glide_break_end'],
            ['glide_out_start', 'glide_out_end'],
        ] as [$from, $until]) {
            $parsed = $this->parseCell->handle($raw[$from].'-'.$raw[$until], collect());
            if ($parsed->kind !== RosterCellKind::FreeTime || $parsed->startTime === null || $parsed->endTime === null) {
                throw new RosterValidationException($parsed->errorKey ?? 'time.schedule.errors.invalid_time');
            }
            $windows[$from] = $parsed->startTime;
            $windows[$until] = $parsed->endTime;
        }

        $inStart = ShiftType::timeToMinutes($windows['glide_in_start']);
        $inEnd = ShiftType::timeToMinutes($windows['glide_in_end']);
        $breakStart = ShiftType::timeToMinutes($windows['glide_break_start']);
        $breakEnd = ShiftType::timeToMinutes($windows['glide_break_end']);
        $outStart = ShiftType::timeToMinutes($windows['glide_out_start']);
        $outEnd = ShiftType::timeToMinutes($windows['glide_out_end']);

        if ($inEnd >= $outStart) {
            throw new RosterValidationException('time.schedule.errors.glide_in_before_out');
        }
        if ($breakStart < $inEnd || $breakEnd > $outStart) {
            throw new RosterValidationException('time.schedule.errors.glide_break_between');
        }
        if (($breakEnd - $breakStart) < $breakMinutes) {
            throw new RosterValidationException('time.schedule.errors.glide_break_short');
        }

        $nominalStart = ShiftType::timeToMinutes($startTime);
        $nominalEnd = ShiftType::timeToMinutes($endTime);
        if ($nominalStart < $inStart || $nominalStart > $inEnd) {
            throw new RosterValidationException('time.schedule.errors.glide_start_outside');
        }
        if ($nominalEnd < $outStart || $nominalEnd > $outEnd) {
            throw new RosterValidationException('time.schedule.errors.glide_end_outside');
        }

        $plannedMinutes = $data->plannedMinutes;
        if ($plannedMinutes === null || $plannedMinutes < 1) {
            throw new RosterValidationException('time.schedule.errors.glide_planned_required');
        }
        if ($plannedMinutes > max(0, $outEnd - $inStart - $breakMinutes)) {
            throw new RosterValidationException('time.schedule.errors.glide_planned_too_long');
        }
        $windows['planned_minutes'] = $plannedMinutes;

        return $windows;
    }

    private function blank(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
