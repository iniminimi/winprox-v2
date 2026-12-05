<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Wanneer een goedgekeurde versie start: vannacht (standaard), op een tijdstip of onmiddellijk.
 * Device = één prikklok met één klik meteen bijwerken ("Nu bijwerken"): geen groepsuitrol,
 * geen fasen, hele dag als venster tot die prikklok de versie draait.
 */
enum FirmwareRolloutMode: string
{
    case Tonight = 'tonight';
    case Scheduled = 'scheduled';
    case Immediate = 'immediate';
    case Device = 'device';

    /** Keuzes bij Goedkeuren (zonder "één prikklok"). @return list<self> */
    public static function approvalModes(): array
    {
        return [self::Tonight, self::Scheduled, self::Immediate];
    }
}
