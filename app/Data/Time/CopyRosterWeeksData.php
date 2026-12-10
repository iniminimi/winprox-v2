<?php

namespace App\Data\Time;

final class CopyRosterWeeksData
{
    /**
     * @param  list<int>  $workerIds
     * @param  int  $cycleWeeks  aantal bronweken dat als cyclus herhaald wordt (1 = één week)
     */
    public function __construct(
        public string $sourceWeekStart,
        public string $targetWeekStart,
        public int $weekCount,
        public array $workerIds,
        public int $cycleWeeks = 1,
    ) {}
}
