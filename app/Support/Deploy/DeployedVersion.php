<?php

namespace App\Support\Deploy;

/**
 * Welke commit draait op deze server. pull-deploy.sh schrijft het bestand
 * storage/app/deployed-version.txt met één regel: "<commit-sha> <commitdatum>".
 * Zo zie je onderaan de pagina of test en productie dezelfde versie hebben.
 * Lokaal of vóór de eerste deploy bestaat het bestand niet: dan tonen we niets.
 */
final class DeployedVersion
{
    private static ?string $path = null;

    private static bool $loaded = false;

    private static ?string $label = null;

    public static function path(): string
    {
        return self::$path ?? storage_path('app/deployed-version.txt');
    }

    /** Alleen voor tests: ander bestand gebruiken en de cache wissen. */
    public static function usePath(?string $path): void
    {
        self::$path = $path;
        self::$loaded = false;
        self::$label = null;
    }

    /** Korte tekst zoals "f0a0548 · 2026-12-04 07:52", of null. */
    public static function label(): ?string
    {
        if (self::$loaded) {
            return self::$label;
        }
        self::$loaded = true;

        $path = self::path();
        if (! is_file($path)) {
            return null;
        }

        $line = trim((string) @file_get_contents($path));
        if (! preg_match('/^([0-9a-f]{7,40})(?:\s+(.+))?$/', $line, $match)) {
            return null;
        }

        $short = substr($match[1], 0, 7);
        $date = trim($match[2] ?? '');

        return self::$label = $date !== '' ? $short.' · '.$date : $short;
    }
}
