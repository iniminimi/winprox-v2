<?php

namespace App\Support\Measurements;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Kalender voor de bewaartermijn van metingen (Sense, unitmetingen, ESG).
 *
 * Een blok is 6 maanden vanaf de oudste meting die nog in WinProx staat.
 * Een jaar na de start van het blok staat het blok een maand als zip op Abonnement.
 * Een week voor het einde van die maand waarschuwt het beginscherm.
 * Daarna verdwijnen het blok en de zip. Zo blijft er altijd minstens 6 maanden online.
 */
final class MeasurementArchiveWindow
{
    public const TZ = 'Europe/Brussels';

    public const BLOCK_MONTHS = 6;

    public const ARCHIVE_AFTER_MONTHS = 12;

    public const DELETE_AFTER_MONTHS = 13;

    public const WARN_DAYS = 7;

    public static function brussels(?CarbonInterface $now = null): Carbon
    {
        $base = $now instanceof CarbonInterface ? Carbon::instance($now) : now();

        return $base->copy()->timezone(self::TZ);
    }

    /** Begin van de dag van de oudste meting, muurklok Brussel. */
    public static function blockStart(CarbonInterface $oldest): Carbon
    {
        return Carbon::instance($oldest)->copy()->timezone(self::TZ)->startOfDay();
    }

    /** Eerste moment na het blok (exclusief). */
    public static function blockEnd(CarbonInterface $start): Carbon
    {
        return Carbon::instance($start)->copy()->timezone(self::TZ)->addMonthsNoOverflow(self::BLOCK_MONTHS);
    }

    public static function isDue(CarbonInterface $start, ?CarbonInterface $now = null): bool
    {
        $due = Carbon::instance($start)->copy()->timezone(self::TZ)->addMonthsNoOverflow(self::ARCHIVE_AFTER_MONTHS);

        return self::brussels($now)->greaterThanOrEqualTo($due);
    }

    /**
     * Op tijd gemaakt: tot 13 maanden na de start van het blok.
     * Een late inhaal blijft minstens een maand vanaf nu beschikbaar.
     */
    public static function availableUntil(CarbonInterface $start, ?CarbonInterface $now = null): Carbon
    {
        $scheduled = Carbon::instance($start)->copy()->timezone(self::TZ)->addMonthsNoOverflow(self::DELETE_AFTER_MONTHS);
        $oneMonthFromNow = self::brussels($now)->addMonthNoOverflow()->startOfDay();

        return $scheduled->greaterThan($oneMonthFromNow) ? $scheduled : $oneMonthFromNow;
    }

    public static function warnFrom(CarbonInterface $availableUntil): Carbon
    {
        return Carbon::instance($availableUntil)->copy()->timezone(self::TZ)->subDays(self::WARN_DAYS);
    }

    public static function key(CarbonInterface $start): string
    {
        return Carbon::instance($start)->copy()->timezone(self::TZ)->format('Y-m-d');
    }

    public static function startFromKey(string $key): Carbon
    {
        return Carbon::createFromFormat('Y-m-d', $key, self::TZ)->startOfDay();
    }

    /** Laatste dag van het blok, om te tonen. */
    public static function lastDay(string $key): Carbon
    {
        return self::blockEnd(self::startFromKey($key))->subDay();
    }
}
