<?php

namespace App\Support\Time;

use App\Models\ClockPoint;

/**
 * Dynamische QR-token voor klokschermen (ESP32-4848S040).
 *
 * Layout: {display_id:24}{dyn:16} — 40 tekens, even lang als de statische
 * QR en compacter op het scherm. `dyn` = eerste 16 hex (64 bit) van
 * HMAC-SHA256(display_secret, "wpx:<unix_venster>") — het scherm en de
 * server rekenen dit onafhankelijk uit; er is dus geen DB-rij per rotatie
 * nodig. Firmware: ESP32-S3 spiegelt dit met mbedtls HMAC op dezelfde
 * venstermath.
 *
 * Firmware voor okt 2026 toonde {display_id}{dyn:40} = 64 tekens; die
 * legacy-variant blijft de resolver accepteren (LEGACY_*-constanten).
 */
final class ClockDisplayQr
{
    public const DISPLAY_ID_LENGTH = 24;

    public const DYN_LENGTH = 16;

    public const TOKEN_LENGTH = self::DISPLAY_ID_LENGTH + self::DYN_LENGTH;

    public const LEGACY_DYN_LENGTH = 40;

    public const LEGACY_TOKEN_LENGTH = self::DISPLAY_ID_LENGTH + self::LEGACY_DYN_LENGTH;

    /**
     * Venster van vóór 18 dec 2026. Een scherm dat net herstart, toont dat nog
     * tot zijn eerste ping (≤ 1 min) het ingestelde venster binnenhaalt.
     */
    public const PREVIOUS_WINDOW_SECONDS = 30;

    public static function windowSeconds(): int
    {
        return max(1, (int) config('time.display_window_seconds', 600));
    }

    /** Speling rond een venster: klokdrift of een scan net na de wissel. */
    public static function graceSeconds(): int
    {
        return max(0, (int) config('time.display_window_grace_seconds', 60));
    }

    /** Volledige portal-token voor venster $window (zoals het scherm hem toont). */
    public static function tokenFor(ClockPoint $clockPoint, int $window): ?string
    {
        if (! $clockPoint->hasLinkedDisplay()) {
            return null;
        }

        return $clockPoint->display_id.self::dynFor($clockPoint->display_secret, $window);
    }

    public static function dynFor(string $secret, int $window): string
    {
        return substr(hash_hmac('sha256', 'wpx:'.$window, $secret), 0, self::DYN_LENGTH);
    }

    public static function currentWindow(?int $unixTs = null): int
    {
        return intdiv($unixTs ?? time(), self::windowSeconds());
    }

    /**
     * Is {display_id}{dyn} een geldige token voor dit punt? Geldig zijn de
     * vensters die nu lopen, of minder dan de speling geleden/later. Constante-
     * tijd-vergelijking. Zowel de huidige 16-hex dyn als de legacy 40-hex
     * variant (oude firmware) worden aanvaard.
     */
    public static function matches(ClockPoint $clockPoint, string $dyn, ?int $unixTs = null): bool
    {
        $len = strlen($dyn);
        if (! $clockPoint->hasLinkedDisplay()
            || ($len !== self::DYN_LENGTH && $len !== self::LEGACY_DYN_LENGTH)) {
            return false;
        }

        $now = $unixTs ?? time();
        $grace = self::graceSeconds();
        $secret = (string) $clockPoint->display_secret;
        $sizes = array_unique([self::windowSeconds(), self::PREVIOUS_WINDOW_SECONDS]);

        foreach ($sizes as $size) {
            $first = intdiv(max(0, $now - $grace), $size);
            $last = intdiv($now + $grace, $size);
            for ($window = $first; $window <= $last; $window++) {
                $expected = substr(hash_hmac('sha256', 'wpx:'.$window, $secret), 0, $len);
                if (hash_equals($expected, $dyn)) {
                    return true;
                }
            }
        }

        return false;
    }
}
