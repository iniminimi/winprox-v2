<?php

declare(strict_types=1);

namespace App\Support\Sense;

/**
 * Geometrie voor de SVG-grafieken op de pagina Metingen (geen businesslogica).
 */
final class SenseChart
{
    /**
     * Onder- en bovenkant van de y-as: alle waarden en grenzen passen, met wat lucht.
     *
     * @param  list<float|null>  $values
     * @param  list<float|null>  $extra  grenzen die ook zichtbaar moeten zijn
     * @return array{0: float, 1: float}
     */
    public static function range(array $values, array $extra = []): array
    {
        $all = array_values(array_filter(array_merge($values, $extra), fn (?float $value): bool => $value !== null));
        if ($all === []) {
            return [0.0, 1.0];
        }

        $min = min($all);
        $max = max($all);
        $pad = max(($max - $min) * 0.08, 0.5);

        return [$min - $pad, $max + $pad];
    }

    public static function x(int $index, int $count, float $left, float $width): float
    {
        if ($count <= 1) {
            return round($left + ($width / 2), 1);
        }

        return round($left + ($index / ($count - 1)) * $width, 1);
    }

    public static function y(float $value, float $min, float $max, float $top, float $height): float
    {
        $span = max($max - $min, 0.0001);

        return round($top + $height - ((($value - $min) / $span) * $height), 1);
    }

    /**
     * SVG-pad door de waarden; een ontbrekende waarde onderbreekt de lijn.
     *
     * @param  list<float|null>  $values
     */
    public static function path(array $values, float $left, float $top, float $width, float $height, float $min, float $max): string
    {
        $count = count($values);
        $parts = [];
        $penDown = false;

        foreach ($values as $index => $value) {
            if ($value === null) {
                $penDown = false;

                continue;
            }

            $parts[] = ($penDown ? 'L' : 'M').self::x($index, $count, $left, $width).' '.self::y($value, $min, $max, $top, $height);
            $penDown = true;
        }

        return implode(' ', $parts);
    }
}
