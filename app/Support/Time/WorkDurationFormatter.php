<?php

declare(strict_types=1);

namespace App\Support\Time;

final class WorkDurationFormatter
{
    public static function signed(int $minutes): string
    {
        if ($minutes < 0) {
            return '−'.self::format(abs($minutes));
        }

        return self::format($minutes);
    }

    public static function format(int $minutes): string
    {
        $minutes = max(0, $minutes);

        if ($minutes < 60) {
            return $minutes.__('time.duration.minute_short');
        }

        $hours = intdiv($minutes, 60);
        $remaining = $minutes % 60;

        if ($remaining === 0) {
            return $hours.__('time.duration.hour_short');
        }

        return $hours.__('time.duration.hour_short').$remaining.__('time.duration.minute_short');
    }

    /** Smalle cijferkolommen (rooster): 15u32, 8u05, 0u45, 15u. */
    public static function compact(int $minutes): string
    {
        $minutes = max(0, $minutes);
        $hours = intdiv($minutes, 60);
        $remaining = $minutes % 60;
        $hour = __('time.duration.hour_short');

        if ($remaining === 0) {
            return $hours.$hour;
        }

        return $hours.$hour.str_pad((string) $remaining, 2, '0', STR_PAD_LEFT);
    }

    /**
     * Saldo uit een invulveld: 12:30, -3u15, 7,5 (uren), 12 of 12u. Min- of
     * plusteken mag. Null bij een onleesbare waarde.
     */
    public static function parseSigned(string $raw): ?int
    {
        $text = str_replace(['−', '–', ' '], ['-', '-', ''], mb_strtolower(trim($raw)));
        if ($text === '') {
            return null;
        }

        if (preg_match('/^([+-]?)(\d{1,4})[:uh](\d{1,2})$/', $text, $match) === 1) {
            if ((int) $match[3] > 59) {
                return null;
            }
            $minutes = ((int) $match[2] * 60) + (int) $match[3];

            return $match[1] === '-' ? -$minutes : $minutes;
        }

        if (preg_match('/^([+-]?)(\d{1,4})(?:[.,](\d{1,2}))?[uh]?$/', $text, $match) === 1) {
            $hours = (float) ($match[2].'.'.($match[3] ?? '0'));
            $minutes = (int) round($hours * 60);

            return $match[1] === '-' ? -$minutes : $minutes;
        }

        return null;
    }

    /** Invulwaarde voor een saldo: 12:30, -3:05, 0:00. */
    public static function input(int $minutes): string
    {
        $sign = $minutes < 0 ? '-' : '';
        $minutes = abs($minutes);

        return $sign.intdiv($minutes, 60).':'.str_pad((string) ($minutes % 60), 2, '0', STR_PAD_LEFT);
    }
}
