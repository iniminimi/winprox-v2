<?php

namespace App\Data\Time;

use App\Enums\ShiftTypeColor;
use App\Enums\ShiftTypeKind;

final class SaveShiftTypeData
{
    public function __construct(
        public string $code,
        public string $label,
        public ?string $startTime,
        public ?string $endTime,
        public int $breakMinutes,
        public ShiftTypeColor $color,
        public bool $isActive = true,
        public ShiftTypeKind $kind = ShiftTypeKind::Work,
        public bool $isReplacementPool = false,
        public ?string $glideInStart = null,
        public ?string $glideInEnd = null,
        public ?string $glideBreakStart = null,
        public ?string $glideBreakEnd = null,
        public ?string $glideOutStart = null,
        public ?string $glideOutEnd = null,
        // null = bestaande keuze houden (wijzigen) of standaard (nieuw):
        // de locaties van een beperkte medewerker, anders alle locaties.
        public ?bool $allLocations = null,
        /** @var list<int>|null */
        public ?array $locationIds = null,
        // Standaard-looncode van dezelfde soort; null = geen standaardcode.
        public ?int $defaultPayrollCodeId = null,
        // Te presteren netto minuten van een glijdienst (zonder pauze).
        public ?int $plannedMinutes = null,
    ) {}
}
