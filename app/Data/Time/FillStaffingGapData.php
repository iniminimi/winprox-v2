<?php

namespace App\Data\Time;

final class FillStaffingGapData
{
    /**
     * @param  list<int>  $scopeWorkerIds  uitvoerders van het getoonde rooster
     */
    public function __construct(
        public string $date,
        public int $locationId,
        public int $shiftTypeId,
        public int $workerId,
        public array $scopeWorkerIds,
    ) {}
}
