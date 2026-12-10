<?php

namespace App\Data\Time;

/**
 * Maandblad van het teamrooster in het uitvoerdersportaal: dezelfde
 * layout als de desktop-afdruk, maar alleen gepubliceerde diensten en
 * afwezigheden zonder code.
 */
final class TeamRosterSheet
{
    /**
     * @param  list<string>  $dates  Y-m-d
     * @param  list<int>  $dayNumbers
     * @param  list<string>  $dayLabels
     * @param  list<array{type: string, label?: string, worker_id?: int, name?: string, is_viewer?: bool}>  $rows
     * @param  array<string, array{display: string, color: string, multi: bool, absent: bool}>  $cells  sleutel "workerId:Y-m-d"
     * @param  list<array{code: string, hours: string, color: string}>  $legend
     * @param  list<array{id: int, name: string}>  $locations
     */
    public function __construct(
        public string $monthStart,
        public string $monthLabel,
        public int $locationId,
        public array $dates,
        public array $dayNumbers,
        public array $dayLabels,
        public string $today,
        public array $rows,
        public array $cells,
        public array $legend,
        public array $locations,
        public bool $canGoPrevious,
        public bool $canGoNext,
    ) {}
}
