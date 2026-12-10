<?php

namespace App\Support\Time;

/**
 * Celtekst op het afdrukblad van het uurrooster (desktop-afdruk én het
 * maandblad in het uitvoerdersportaal): één opmaakregel voor beide.
 */
final class RosterPrintCell
{
    /**
     * Multi-blok-dag: " · " uit de grid-waarde wordt een regel per blok.
     * Eén "code/eenheid": eenheid op een tweede regel, in hoofdletters.
     */
    public static function display(string $raw, bool $multi): string
    {
        $raw = trim($raw);
        if ($multi) {
            return str_replace(' · ', "\n", $raw);
        }

        $slash = strpos($raw, '/');
        if ($slash !== false && ! str_contains($raw, "\n") && substr_count($raw, '/') === 1) {
            return substr($raw, 0, $slash)."\n".strtoupper(substr($raw, $slash + 1));
        }

        return $raw;
    }
}
