<?php

namespace App\Data\Time;

/**
 * Keuzes voor de PDF van het teamrooster in het portaal: de locaties van de
 * uitvoerder, de gekozen locatie en de maanden met gepubliceerde diensten.
 */
final class TeamRosterSheetPdfOptions
{
    /**
     * @param  list<array{id: int, name: string}>  $locations
     * @param  list<array{month: string, label: string}>  $months  month = Y-m
     */
    public function __construct(
        public array $locations,
        public int $locationId,
        public array $months,
    ) {}
}
