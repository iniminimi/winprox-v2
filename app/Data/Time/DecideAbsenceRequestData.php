<?php

namespace App\Data\Time;

final class DecideAbsenceRequestData
{
    public function __construct(
        public bool $approve,
        public string $reason,
        // Looncode van dezelfde soort als de aanvraag; alleen bij goedkeuren.
        public ?int $payrollCodeId = null,
    ) {}
}
