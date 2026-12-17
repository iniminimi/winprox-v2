<?php

declare(strict_types=1);

namespace App\Actions\Sense;

use App\Data\Sense\SenseDeviation;
use App\Enums\SenseAttentionDirection;
use App\Enums\SenseMetric;
use App\Models\SensePoint;
use App\Models\SenseReading;
use App\Support\Sense\SenseBands;
use Carbon\CarbonImmutable;

/**
 * Groepeert opeenvolgende metingen buiten de grens tot afwijkingen, per meetwaarde.
 * Een meting binnen de grens of een stilte langer dan de stale-termijn sluit een afwijking.
 * VOC telt pas als afwijking na een half uur boven de grens (zoals het beginscherm).
 */
class ListSenseDeviationsAction
{
    /** @return list<SenseDeviation> nieuwste eerst */
    public function handle(int $tenantId, SensePoint $point, CarbonImmutable $from, CarbonImmutable $until): array
    {
        $previous = SenseReading::query()->getQuery()->newQuery()
            ->from('sense_readings as previous')
            ->selectRaw('MAX(previous.recorded_at)')
            ->whereColumn('previous.sense_point_id', 'sense_readings.sense_point_id')
            ->whereColumn('previous.recorded_at', '<', 'sense_readings.recorded_at');

        $rows = SenseReading::query()
            ->where('sense_readings.tenant_id', $tenantId)
            ->where('sense_readings.sense_point_id', $point->id)
            ->where('sense_readings.recorded_at', '>=', $from)
            ->where('sense_readings.recorded_at', '<=', $until)
            ->outsideBands($point)
            ->select(['sense_readings.id', 'temperature', 'humidity', 'co2', 'voc', 'recorded_at'])
            ->selectSub($previous, 'previous_at')
            ->orderBy('recorded_at')
            ->cursor();

        $gapMinutes = max(1, (int) config('sense.stale_after_minutes', 15));
        /** @var array<string, array{direction: SenseAttentionDirection, start: CarbonImmutable, end: CarbonImmutable, last: string, extreme: float, readings: int}> $open */
        $open = [];
        $closed = [];

        foreach ($rows as $reading) {
            $raw = (string) $reading->getRawOriginal('recorded_at');
            $at = $reading->recorded_at->toImmutable();
            $previousAt = $reading->getAttribute('previous_at');

            foreach ($this->metrics() as $metric) {
                $key = $metric->value;
                if (! SenseBands::metricOutside($reading, $point, $metric)) {
                    if (isset($open[$key])) {
                        $closed[] = $this->close($metric, $open[$key], $point);
                        unset($open[$key]);
                    }

                    continue;
                }

                $value = $this->value($reading, $metric);
                $direction = $value < $this->low($point, $metric) ? SenseAttentionDirection::Below : SenseAttentionDirection::Above;
                $episode = $open[$key] ?? null;

                $continues = $episode !== null
                    && $episode['direction'] === $direction
                    && $previousAt !== null
                    && (string) $previousAt === $episode['last']
                    && $episode['end']->diffInMinutes($at) <= $gapMinutes;

                if ($episode !== null && $continues) {
                    $open[$key]['end'] = $at;
                    $open[$key]['last'] = $raw;
                    $open[$key]['readings']++;
                    $open[$key]['extreme'] = $direction === SenseAttentionDirection::Below
                        ? min($episode['extreme'], $value)
                        : max($episode['extreme'], $value);

                    continue;
                }

                if ($episode !== null) {
                    $closed[] = $this->close($metric, $episode, $point);
                }

                $open[$key] = [
                    'direction' => $direction,
                    'start' => $at,
                    'end' => $at,
                    'last' => $raw,
                    'extreme' => $value,
                    'readings' => 1,
                ];
            }
        }

        foreach ($open as $key => $episode) {
            $closed[] = $this->close(SenseMetric::from($key), $episode, $point);
        }

        $vocMinutes = (int) config('sense.voc.attention_minutes', 30);
        $deviations = array_values(array_filter(
            $closed,
            fn (SenseDeviation $deviation): bool => $deviation->metric !== SenseMetric::Voc
                || $deviation->durationMinutes >= $vocMinutes,
        ));

        usort($deviations, fn (SenseDeviation $a, SenseDeviation $b): int => [$b->endedAt, $b->metric->value] <=> [$a->endedAt, $a->metric->value]);

        return $deviations;
    }

    /** @return list<SenseMetric> */
    private function metrics(): array
    {
        return [SenseMetric::Temperature, SenseMetric::Humidity, SenseMetric::Co2, SenseMetric::Voc];
    }

    /**
     * @param  array{direction: SenseAttentionDirection, start: CarbonImmutable, end: CarbonImmutable, last: string, extreme: float, readings: int}  $episode
     */
    private function close(SenseMetric $metric, array $episode, SensePoint $point): SenseDeviation
    {
        $limit = $episode['direction'] === SenseAttentionDirection::Below
            ? (float) $this->low($point, $metric)
            : $this->high($point, $metric);

        return new SenseDeviation(
            metric: $metric,
            direction: $episode['direction'],
            startedAt: $episode['start'],
            endedAt: $episode['end'],
            durationMinutes: (int) $episode['start']->diffInMinutes($episode['end']),
            extreme: $episode['extreme'],
            limit: $limit,
            readings: $episode['readings'],
        );
    }

    private function value(SenseReading $reading, SenseMetric $metric): float
    {
        return match ($metric) {
            SenseMetric::Temperature => round((float) $reading->temperature, 1),
            SenseMetric::Humidity => round((float) $reading->humidity, 1),
            SenseMetric::Co2 => (float) $reading->co2,
            default => (float) $reading->voc,
        };
    }

    private function low(SensePoint $point, SenseMetric $metric): float
    {
        return match ($metric) {
            SenseMetric::Temperature => (float) $point->temperature_low,
            SenseMetric::Humidity => (float) $point->humidity_low,
            default => -INF,
        };
    }

    private function high(SensePoint $point, SenseMetric $metric): float
    {
        return match ($metric) {
            SenseMetric::Temperature => (float) $point->temperature_high,
            SenseMetric::Humidity => (float) $point->humidity_high,
            SenseMetric::Co2 => (float) $point->co2_high,
            default => (float) $point->voc_high,
        };
    }
}
