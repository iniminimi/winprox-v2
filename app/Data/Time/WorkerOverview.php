<?php

namespace App\Data\Time;

/**
 * Stand van uren, verlof, recup, ziekte en andere afwezigheden van één uitvoerder.
 * Dagen staan in halve dagen, zoals in LeaveBalance.
 */
final readonly class WorkerOverview
{
    /**
     * @param  array<string, mixed>  $overtime  opbouw uit WorkerRecupBalanceAction::untilToday()
     * @param  list<array{label: ?string, halves: int}>  $others  label null = geen type gekend
     */
    public function __construct(
        public int $year,
        public array $overtime,
        public LeaveBalance $leave,
        public int $sickHalves,
        public array $others,
    ) {}
}
