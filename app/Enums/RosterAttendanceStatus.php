<?php

namespace App\Enums;

enum RosterAttendanceStatus: string
{
    case None = 'none';
    case Ok = 'ok';
    case Missing = 'missing';
    case Deviation = 'deviation';
    case Unplanned = 'unplanned';
    case Gap = 'gap';
    /** Planning van die dag staat (deels) nog in concept: niets vergelijken. */
    case Draft = 'draft';

    public function hasMarker(): bool
    {
        return $this === self::Missing
            || $this === self::Deviation
            || $this === self::Unplanned
            || $this === self::Gap
            || $this === self::Draft;
    }

    /**
     * Foutief inprikmoment (gekleurd bolletje in het uurrooster). Ok en
     * concept (niet vergeleken) tellen niet als fout.
     */
    public function isFault(): bool
    {
        return $this === self::Missing
            || $this === self::Deviation
            || $this === self::Unplanned
            || $this === self::Gap;
    }
}
