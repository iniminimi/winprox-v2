<?php

namespace App\Data\Time;

use App\Enums\ShiftTypeKind;

final class SavePayrollCodeData
{
    public function __construct(
        public string $code,
        public string $label,
        public ShiftTypeKind $kind,
        public ?string $description = null,
        public int $sortOrder = 0,
    ) {}
}
