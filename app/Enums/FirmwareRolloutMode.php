<?php

declare(strict_types=1);

namespace App\Enums;

/** Wanneer een goedgekeurde versie start: vannacht (standaard), op een tijdstip of onmiddellijk. */
enum FirmwareRolloutMode: string
{
    case Tonight = 'tonight';
    case Scheduled = 'scheduled';
    case Immediate = 'immediate';
}
