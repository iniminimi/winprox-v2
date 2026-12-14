<?php

declare(strict_types=1);

namespace App\Support\Screens;

use Carbon\CarbonInterface;

/**
 * Schermuren (aan-uren) van een klokscherm of scherm, in Europe/Brussels zoals de prikklok rekent.
 * Leeg of van == tot betekent altijd aan; van > tot loopt over middernacht.
 */
final class DisplayHours
{
    public const TZ = 'Europe/Brussels';

    public static function contains(?string $from, ?string $until, CarbonInterface $moment): bool
    {
        $f = self::minutes($from);
        $u = self::minutes($until);
        if ($f === null || $u === null || $f === $u) {
            return true;
        }

        $local = $moment->copy()->setTimezone(self::TZ);
        $m = $local->hour * 60 + $local->minute;

        return $f < $u ? ($m >= $f && $m < $u) : ($m >= $f || $m < $u);
    }

    private static function minutes(?string $time): ?int
    {
        if ($time === null || ! preg_match('/^(\d{1,2}):(\d{2})/', $time, $hit)) {
            return null;
        }

        return (int) $hit[1] * 60 + (int) $hit[2];
    }
}
