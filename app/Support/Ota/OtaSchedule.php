<?php

declare(strict_types=1);

namespace App\Support\Ota;

use App\Enums\FirmwareRolloutMode;
use App\Models\FirmwareRollout;
use App\Models\HardwareDevice;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Tijden voor updates op afstand, altijd in Europe/Brussels (zomer- en wintertijd via Carbon).
 * Een prikklok rekent in lokale tijd: het venster in de ping is "HH:MM"-"HH:MM".
 */
final class OtaSchedule
{
    public const TZ = 'Europe/Brussels';

    /** Hele dag: Onmiddellijk wacht niet op de nacht (from == until betekent op de prikklok "nooit"). */
    public const ALL_DAY = ['from' => '00:00', 'until' => '23:59'];

    /** Lengte van het venster bij "Op een tijdstip" (uren). */
    public const SCHEDULED_HOURS = 3;

    /** @return array{from: string, until: string} */
    public static function nightWindow(): array
    {
        return ['from' => (string) config('ota.window.from'), 'until' => (string) config('ota.window.until')];
    }

    /**
     * Venster in de ping voor één prikklok:
     * Onmiddellijk of Nu bijwerken (één prikklok) → hele dag; eigen venster van de prikklok (geen stroom 's nachts);
     * Op een tijdstip → dat uur + 3 u; anders het nachtvenster.
     *
     * @return array{from: string, until: string}
     */
    public static function windowFor(?HardwareDevice $device, ?FirmwareRollout $rollout): array
    {
        if ($rollout?->mode === FirmwareRolloutMode::Immediate && $rollout->isActive()) {
            return self::ALL_DAY;
        }
        // "Nu bijwerken" voor één prikklok: niet wachten op de nacht, tot ze de versie draait.
        if ($rollout?->mode === FirmwareRolloutMode::Device && $rollout->isActive()
            && $device !== null && $device->firmware_version !== $rollout->release?->version) {
            return self::ALL_DAY;
        }
        if ($device !== null && self::validTime($device->ota_window_from) && self::validTime($device->ota_window_until)) {
            return ['from' => (string) $device->ota_window_from, 'until' => (string) $device->ota_window_until];
        }
        if ($rollout?->mode === FirmwareRolloutMode::Scheduled && self::validTime($rollout->window_from) && self::validTime($rollout->window_until)) {
            return ['from' => (string) $rollout->window_from, 'until' => (string) $rollout->window_until];
        }

        return self::nightWindow();
    }

    /** "Vannacht": nu als het nachtvenster al loopt, anders het volgende begin ervan. */
    public static function tonight(CarbonInterface $now): CarbonImmutable
    {
        $window = self::nightWindow();
        if (self::inWindow($now, $window['from'], $window['until'])) {
            return self::app(CarbonImmutable::instance($now));
        }

        return self::nextStart($now, $window['from']);
    }

    /** Eerstvolgende HH:MM (Brussel) strikt na $after. */
    public static function nextStart(CarbonInterface $after, string $hhmm): CarbonImmutable
    {
        [$h, $m] = array_map('intval', explode(':', $hhmm));
        $local = CarbonImmutable::instance($after)->setTimezone(self::TZ);
        $candidate = $local->setTime($h, $m);
        if ($candidate->lessThanOrEqualTo($local)) {
            $candidate = $local->addDay()->setTime($h, $m);
        }

        return self::app($candidate);
    }

    /** Datum (Y-m-d) en uur (H:i) in Brussel. */
    public static function at(string $date, string $time): CarbonImmutable
    {
        return self::app(CarbonImmutable::createFromFormat('Y-m-d H:i', $date.' '.$time, self::TZ));
    }

    public static function plusHours(string $hhmm, int $hours): string
    {
        [$h, $m] = array_map('intval', explode(':', $hhmm));

        return sprintf('%02d:%02d', ($h + $hours) % 24, $m);
    }

    public static function inWindow(CarbonInterface $now, string $from, string $until): bool
    {
        $local = CarbonImmutable::instance($now)->setTimezone(self::TZ);
        $minute = $local->hour * 60 + $local->minute;
        $f = self::minutes($from);
        $u = self::minutes($until);
        if ($f === $u) {
            return false;
        }

        return $f < $u ? ($minute >= $f && $minute < $u) : ($minute >= $f || $minute < $u);
    }

    /** Aantal nachten (vensterbeginnen) sinds een update klaarstaat voor deze prikklok. */
    public static function nightsWaiting(?CarbonInterface $since, CarbonInterface $now, string $from): int
    {
        if ($since === null) {
            return 0;
        }
        $nights = 0;
        $start = self::nextStart($since, $from);
        while ($start->lessThanOrEqualTo($now) && $nights < 366) {
            $nights++;
            $start = self::nextStart($start, $from);
        }

        return $nights;
    }

    /** In de tijdzone van de app: Eloquent bewaart tijden zonder zone (config app.timezone). */
    private static function app(CarbonImmutable $time): CarbonImmutable
    {
        return $time->setTimezone((string) config('app.timezone'));
    }

    public static function validTime(?string $hhmm): bool
    {
        return $hhmm !== null && preg_match('/^([01][0-9]|2[0-3]):[0-5][0-9]$/', $hhmm) === 1;
    }

    private static function minutes(string $hhmm): int
    {
        [$h, $m] = array_map('intval', explode(':', $hhmm));

        return $h * 60 + $m;
    }
}
