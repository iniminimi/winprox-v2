<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Na hoeveel minuten een geblokkeerde uitvoerder (foute icoon- of
 * pincode-aanmelding) vanzelf weer vrijkomt. Never = alleen manueel.
 */
enum WorkerLockoutRelease: int
{
    case Never = 0;
    case FiveMinutes = 5;
    case FifteenMinutes = 15;
    case OneHour = 60;

    public const DEFAULT = self::FiveMinutes;

    public function labelKey(): string
    {
        return 'settings.time_clock.lockout_release_options.'.$this->value;
    }
}
