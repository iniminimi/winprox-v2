<?php

namespace App\Data\Time;

/**
 * Klaarstaande PDF van het teamrooster-maandblad op de schijf.
 */
final class TeamRosterSheetPdf
{
    public function __construct(
        public string $disk,
        public string $path,
        public string $filename,
        public bool $rendered,
    ) {}
}
