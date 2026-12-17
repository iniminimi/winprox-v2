<?php

namespace App\Data\Time;

use App\Enums\RosterCellKind;
use App\Enums\ShiftTypeKind;

final class RosterCellData
{
    public function __construct(
        public RosterCellKind $kind,
        public string $raw,
        public ?string $code = null,
        public ?int $shiftTypeId = null,
        public ?string $startTime = null,
        public ?string $endTime = null,
        public int $breakMinutes = 0,
        public ?ShiftTypeKind $shiftTypeKind = null,
        public ?int $unitId = null,
        public ?string $unitCode = null,
        public ?string $unitName = null,
        public ?int $locationId = null,
        public ?string $errorKey = null,
        public ?int $ambiguousCount = null,
        public ?string $glideInStart = null,
        public ?string $glideInEnd = null,
        public ?string $glideBreakStart = null,
        public ?string $glideBreakEnd = null,
        public ?string $glideOutStart = null,
        public ?string $glideOutEnd = null,
        public ?int $plannedMinutes = null,
    ) {}

    public function hasGlide(): bool
    {
        return $this->glideInStart !== null
            && $this->glideInEnd !== null
            && $this->glideBreakStart !== null
            && $this->glideBreakEnd !== null
            && $this->glideOutStart !== null
            && $this->glideOutEnd !== null;
    }

    /**
     * @return array<string, string|int|null>
     */
    public function glideAttributes(): array
    {
        return [
            'planned_minutes' => $this->hasGlide() ? $this->plannedMinutes : null,
            'glide_in_start' => $this->glideInStart,
            'glide_in_end' => $this->glideInEnd,
            'glide_break_start' => $this->glideBreakStart,
            'glide_break_end' => $this->glideBreakEnd,
            'glide_out_start' => $this->glideOutStart,
            'glide_out_end' => $this->glideOutEnd,
        ];
    }

    public function isEmpty(): bool
    {
        return $this->kind === RosterCellKind::Empty;
    }

    public function isSavable(): bool
    {
        return $this->kind->isSavable();
    }
}
