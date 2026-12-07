<?php

namespace App\Actions\Time;

use App\Data\Time\SaveShiftTypeData;
use App\Enums\RosterCellKind;
use App\Events\Time\ShiftTypeSaved;
use App\Exceptions\RosterValidationException;
use App\Models\ShiftType;
use App\Models\Tenant;
use App\Support\Time\TimeModuleAccess;

class SaveShiftTypeAction
{
    public function __construct(private ParseRosterCellAction $parseCell) {}

    public function handle(Tenant $tenant, SaveShiftTypeData $data, ?int $actorUserId, ?int $shiftTypeId = null): ShiftType
    {
        $payload = $this->payload($tenant, $data, $shiftTypeId);

        if ($shiftTypeId !== null) {
            $shiftType = ShiftType::query()->whereKey($shiftTypeId)->firstOrFail();
            $shiftType->update($payload);
        } else {
            $shiftType = ShiftType::create($payload);
        }

        $fresh = $shiftType->fresh();
        event(new ShiftTypeSaved($fresh, $actorUserId));

        return $fresh;
    }

    public function assertSavable(Tenant $tenant, SaveShiftTypeData $data, ?int $shiftTypeId = null): void
    {
        $this->payload($tenant, $data, $shiftTypeId);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Tenant $tenant, SaveShiftTypeData $data, ?int $shiftTypeId): array
    {
        TimeModuleAccess::assertEnabledForTenantId((int) $tenant->id);

        $code = ShiftType::normalizeCode($data->code);
        if ($code === '' || strlen($code) > 8 || ! preg_match('/^[A-Z0-9]+$/', $code)) {
            throw new RosterValidationException('time.schedule.errors.invalid_code');
        }

        [$startTime, $endTime, $breakMinutes] = $this->normalizedWindow($data);
        $glide = $this->normalizedGlide($data, $startTime, $endTime, $breakMinutes);

        $duplicate = ShiftType::query()
            ->where('tenant_id', $tenant->id)
            ->where('code', $code)
            ->when($shiftTypeId !== null, fn ($q) => $q->whereKeyNot($shiftTypeId))
            ->exists();

        if ($duplicate) {
            throw new RosterValidationException('time.schedule.errors.code_taken');
        }

        return [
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
        ];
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
     * De ingegeven begin-, eind- en pauzeminuten blijven de geplande duur.
     *
     * @return array<string, ?string>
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

        return $windows;
    }

    private function blank(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
