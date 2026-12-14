<?php

namespace App\Data\Time;

use App\Enums\PortalRosterClockAlert;

final class WorkerHoursDay
{
    public function __construct(
        public string $dateKey,
        public string $dateLabel,
        public bool $isOpen,
        public string $timesLine,
        public string $breakLine,
        /** @var list<PortalRosterClockAlert> */
        public array $clockAlerts = [],
        /** Minstens één in- of uitklok die dag met de pincode op het klokscherm. */
        public bool $viaDisplayPin = false,
    ) {}
}
