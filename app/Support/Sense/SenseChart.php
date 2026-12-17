<?php

declare(strict_types=1);

namespace App\Support\Sense;

/**
 * Geometrie voor de SVG-grafieken op de pagina Metingen (geen businesslogica).
 */
final class SenseChart
{
    /**
     * Ronde schaal voor de y-as: CO₂ en VOC vanaf 0, temperatuur en vocht rond de waarden.
     *
     * @param  list<float|null>  $values
     * @param  list<float|null>  $extra  grenzen die ook zichtbaar moeten zijn
     * @return array{min: float, max: float, ticks: list<float>}
     */
    public static function scale(array $values, array $extra, bool $fromZero, int $steps = 3): array
    {
        $all = array_values(array_filter(array_merge($values, $extra), fn (?float $value): bool => $value !== null));
        if ($all === []) {
            return ['min' => 0.0, 'max' => 1.0, 'ticks' => [0.0, 1.0]];
        }

        $low = $fromZero ? 0.0 : min($all);
        $high = max($all);
        if ($high - $low < 1) {
            $low -= 1;
            $high += 1;
        }

        $step = self::niceStep(($high - $low) / max(1, $steps));
        $min = $fromZero ? 0.0 : floor($low / $step) * $step;
        $max = ceil($high / $step) * $step;
        if ($max <= $high) {
            $max += $step;
        }

        $ticks = [];
        for ($tick = $min; $tick <= $max + ($step / 2); $tick += $step) {
            $ticks[] = round($tick, 2);
        }

        return ['min' => $min, 'max' => $max, 'ticks' => $ticks];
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
     * Vloeiende lijn (monotone cubic: geen uitschieters boven of onder de metingen).
     * Een ontbrekende waarde onderbreekt de lijn; met $bridge worden gaten overbrugd.
     * Met $centered staat elke waarde in het midden van zijn tijdvak (bv. kwartier op een daglijn).
     *
     * @param  list<float|null>  $values
     * @return list<array{line: string, area: string, dot: array{0: float, 1: float}|null}>
     */
    public static function curves(array $values, float $left, float $top, float $width, float $height, float $min, float $max, bool $bridge = false, bool $centered = false): array
    {
        $count = count($values);
        $segments = [];
        $current = [];

        foreach ($values as $index => $value) {
            if ($value === null) {
                if (! $bridge && $current !== []) {
                    $segments[] = $current;
                    $current = [];
                }

                continue;
            }

            $x = $centered
                ? round($left + (($index + 0.5) / max(1, $count)) * $width, 1)
                : self::x($index, $count, $left, $width);
            $current[] = [$x, self::y($value, $min, $max, $top, $height)];
        }
        if ($current !== []) {
            $segments[] = $current;
        }

        $bottom = round($top + $height, 1);
        $curves = [];
        foreach ($segments as $points) {
            if (count($points) === 1) {
                $curves[] = ['line' => '', 'area' => '', 'dot' => $points[0]];

                continue;
            }

            $line = self::monotone($points);
            $first = $points[0];
            $last = $points[count($points) - 1];
            $curves[] = [
                'line' => $line,
                'area' => $line.' L'.$last[0].' '.$bottom.' L'.$first[0].' '.$bottom.' Z',
                'dot' => null,
            ];
        }

        return $curves;
    }

    /**
     * Lichte afvlakking (gemiddelde met de buren) tegen kleine kronkels; gaten blijven gaten.
     *
     * @param  list<float|null>  $values
     * @return list<float|null>
     */
    public static function smooth(array $values): array
    {
        $smoothed = [];
        foreach ($values as $index => $value) {
            if ($value === null) {
                $smoothed[] = null;

                continue;
            }

            $window = array_filter(
                [$values[$index - 1] ?? null, $value, $values[$index + 1] ?? null],
                fn (?float $each): bool => $each !== null,
            );
            $smoothed[] = array_sum($window) / count($window);
        }

        return $smoothed;
    }

    private static function niceStep(float $raw): float
    {
        $raw = max($raw, 0.0001);
        $power = 10 ** floor(log10($raw));
        foreach ([1, 2, 2.5, 5, 10] as $factor) {
            if ($raw <= $factor * $power) {
                return $factor * $power;
            }
        }

        return 10 * $power;
    }

    /**
     * Fritsch–Carlson: raaklijnen die de vorm van de metingen volgen.
     *
     * @param  list<array{0: float, 1: float}>  $points
     */
    private static function monotone(array $points): string
    {
        $count = count($points);
        $slopes = [];
        for ($i = 0; $i < $count - 1; $i++) {
            $dx = $points[$i + 1][0] - $points[$i][0];
            $slopes[] = $dx == 0 ? 0.0 : ($points[$i + 1][1] - $points[$i][1]) / $dx;
        }

        $tangents = [$slopes[0]];
        for ($i = 1; $i < $count - 1; $i++) {
            $tangents[] = $slopes[$i - 1] * $slopes[$i] <= 0 ? 0.0 : ($slopes[$i - 1] + $slopes[$i]) / 2;
        }
        $tangents[] = $slopes[$count - 2];

        for ($i = 0; $i < $count - 1; $i++) {
            if ($slopes[$i] == 0) {
                $tangents[$i] = 0.0;
                $tangents[$i + 1] = 0.0;

                continue;
            }
            $a = $tangents[$i] / $slopes[$i];
            $b = $tangents[$i + 1] / $slopes[$i];
            $sum = $a * $a + $b * $b;
            if ($sum > 9) {
                $t = 3 / sqrt($sum);
                $tangents[$i] = $t * $a * $slopes[$i];
                $tangents[$i + 1] = $t * $b * $slopes[$i];
            }
        }

        $path = 'M'.$points[0][0].' '.$points[0][1];
        for ($i = 0; $i < $count - 1; $i++) {
            [$x0, $y0] = $points[$i];
            [$x1, $y1] = $points[$i + 1];
            $third = ($x1 - $x0) / 3;
            $path .= ' C'.round($x0 + $third, 1).' '.round($y0 + $tangents[$i] * $third, 1)
                .' '.round($x1 - $third, 1).' '.round($y1 - $tangents[$i + 1] * $third, 1)
                .' '.$x1.' '.$y1;
        }

        return $path;
    }
}
