<?php

namespace App\Enums;

/** Waarom er voor een tekort niemand voorgesteld wordt. */
enum StaffingFillReason: string
{
    case Locked = 'locked';
    case Unavailable = 'unavailable';
    case NobodyAllowed = 'nobody_allowed';
    case NobodyFree = 'nobody_free';
    case NoGroup = 'no_group';

    public function translationKey(): string
    {
        return 'time.schedule.fill.reasons.'.$this->value;
    }
}
