<?php

declare(strict_types=1);

namespace App\Actions\Sense;

use App\Data\Sense\SenseCourse;
use App\Data\Sense\SenseDeviation;
use App\Data\Sense\SenseHeatmap;
use App\Data\Sense\SenseMetricSummary;
use App\Data\Sense\SenseReadingsOverview;
use App\Enums\SenseLimitStatus;
use App\Enums\SenseMetric;
use App\Models\SensePoint;
use App\Models\SenseReading;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Visueel overzicht van één Sense-scherm: kaarten per meetwaarde (laatste 24 uur), verloop doorheen de dag met grens,
 * tijd binnen de grenzen, warmtekaart van de temperatuur (weekdag × uur) en recente afwijkingen.
 * Alles wordt in SQL samengevat; alleen de metingen buiten de grens worden overlopen.
 * De grenzen zijn die van nu (na een seizoenswissel rekent het overzicht met de nieuwe).
 */
class BuildSenseReadingsOverviewAction
{
    private const COURSE_MINUTES = 15;

    public function __construct(private ListSenseDeviationsAction $deviations) {}

    public function handle(
        int $tenantId,
        int $sensePointId,
        CarbonImmutable $from,
        CarbonImmutable $until,
        SenseMetric $metric = SenseMetric::Co2,
    ): SenseReadingsOverview {
        if ($metric === SenseMetric::Stale) {
            $metric = SenseMetric::Co2;
        }

        $point = SensePoint::query()->where('tenant_id', $tenantId)->findOrFail($sensePointId);
        $stats = $this->stats($tenantId, $point, $from, $until);
        $total = (int) ($stats['total'] ?? 0);
        $latest = $this->readings($tenantId, $point, $from, $until)
            ->orderByDesc('recorded_at')
            ->orderByDesc('id')
            ->first();
        // Kaarten: uurgemiddelden over de laatste 24 uur tot de laatste meting.
        // Verloop: de dag van de laatste meting, per kwartier.
        $lastAt = $latest instanceof SenseReading ? $latest->recorded_at->toImmutable() : $until;
        $spark = $this->series($tenantId, $point, $lastAt->startOfHour()->subHours(23), $lastAt, 60, 24);
        $day = $lastAt->startOfDay();
        $daySeries = $this->series($tenantId, $point, $day, $day->endOfDay(), self::COURSE_MINUTES, intdiv(1440, self::COURSE_MINUTES));
        $allDeviations = $this->deviations->handle($tenantId, $point, $from, $until);

        $summaries = [];
        foreach ($this->metrics() as $each) {
            $column = $each->value;
            $latestValue = $latest instanceof SenseReading ? $this->rounded($each, (float) $latest->{$column}) : null;

            $summaries[] = new SenseMetricSummary(
                metric: $each,
                latest: $latestValue,
                min: $total > 0 ? $this->rounded($each, (float) $stats[$column.'_min']) : null,
                max: $total > 0 ? $this->rounded($each, (float) $stats[$column.'_max']) : null,
                withinPercent: $total > 0 ? round(((int) $stats[$column.'_within'] / $total) * 100, 1) : null,
                status: $latestValue !== null && $latest instanceof SenseReading
                    ? $this->latestStatus($each, $latestValue, $point, $latest->recorded_at->toImmutable(), $allDeviations)
                    : null,
                low: $this->low($point, $each),
                high: $this->high($point, $each),
                series: array_map(fn (array $bucket): ?float => $bucket[$column], $spark),
            );
        }

        $peak = $total > 0
            ? $this->readings($tenantId, $point, $day, $day->endOfDay())
                ->orderByDesc($metric->value)
                ->orderBy('recorded_at')
                ->first(['recorded_at', $metric->value])
            : null;

        $course = new SenseCourse(
            metric: $metric,
            day: $day,
            bucketMinutes: self::COURSE_MINUTES,
            points: array_map(fn (array $bucket): array => [
                'at' => $bucket['at'],
                'value' => $bucket[$metric->value],
            ], $daySeries),
            low: $this->low($point, $metric),
            high: $this->high($point, $metric),
            peakValue: $peak instanceof SenseReading ? $this->rounded($metric, (float) $peak->{$metric->value}) : null,
            peakAt: $peak instanceof SenseReading ? $peak->recorded_at->toImmutable() : null,
        );

        return new SenseReadingsOverview(
            sensePointId: (int) $point->id,
            from: $from,
            until: $until,
            readings: $total,
            metrics: $summaries,
            course: $course,
            // De warmtekaart toont altijd de temperatuur; de meetwaardekeuze geldt voor het verloop.
            heatmap: $this->heatmap($tenantId, $point, $from, $until, SenseMetric::Temperature),
            deviations: array_slice($allDeviations, 0, max(1, (int) config('sense.overview.deviations', 5))),
        );
    }

    /** Status van een waarde tegenover de grenzen van het lokaal. */
    public function status(SenseMetric $metric, float $value, SensePoint $point): SenseLimitStatus
    {
        $high = $this->high($point, $metric);
        $low = $this->low($point, $metric);

        if ($low === null) {
            if ($value > $high) {
                return SenseLimitStatus::Outside;
            }

            return $value >= $high * (float) config('sense.overview.warning_ratio', 0.9)
                ? SenseLimitStatus::Warning
                : SenseLimitStatus::Within;
        }

        if ($value < $low) {
            return SenseLimitStatus::Below;
        }

        if ($value > $high) {
            return SenseLimitStatus::Outside;
        }

        $margin = ($high - $low) * (float) config('sense.overview.band_margin', 0.1);

        return match (true) {
            $value < $low + $margin => SenseLimitStatus::LowWarning,
            $value > $high - $margin => SenseLimitStatus::Warning,
            default => SenseLimitStatus::Within,
        };
    }

    /**
     * VOC boven de grens is pas een afwijking na een half uur; tot dan is het Let op.
     *
     * @param  list<SenseDeviation>  $deviations
     */
    private function latestStatus(SenseMetric $metric, float $value, SensePoint $point, CarbonImmutable $at, array $deviations): SenseLimitStatus
    {
        $status = $this->status($metric, $value, $point);
        if ($metric !== SenseMetric::Voc || $status !== SenseLimitStatus::Outside) {
            return $status;
        }

        foreach ($deviations as $deviation) {
            if ($deviation->metric === SenseMetric::Voc && $deviation->endedAt->equalTo($at)) {
                return SenseLimitStatus::Outside;
            }
        }

        return SenseLimitStatus::Warning;
    }

    /** @return Builder<SenseReading> */
    private function readings(int $tenantId, SensePoint $point, CarbonImmutable $from, CarbonImmutable $until): Builder
    {
        return SenseReading::query()
            ->where('tenant_id', $tenantId)
            ->where('sense_point_id', $point->id)
            ->where('recorded_at', '>=', $from)
            ->where('recorded_at', '<=', $until);
    }

    /** @return array<string, mixed> */
    private function stats(int $tenantId, SensePoint $point, CarbonImmutable $from, CarbonImmutable $until): array
    {
        $query = $this->readings($tenantId, $point, $from, $until)->selectRaw('COUNT(*) as total');

        foreach ($this->metrics() as $metric) {
            $column = $metric->value;
            $query->selectRaw("MIN({$column}) as {$column}_min, MAX({$column}) as {$column}_max");

            $low = $this->low($point, $metric);
            if ($low === null) {
                $query->selectRaw("SUM(CASE WHEN {$column} <= ? THEN 1 ELSE 0 END) as {$column}_within", [$this->high($point, $metric)]);
            } else {
                $query->selectRaw("SUM(CASE WHEN {$column} >= ? AND {$column} <= ? THEN 1 ELSE 0 END) as {$column}_within", [$low, $this->high($point, $metric)]);
            }
        }

        $row = $query->toBase()->first();

        return $row !== null ? (array) $row : [];
    }

    /**
     * Gemiddelde per tijdvak voor de vier meetwaarden; ontbrekende tijdvakken zijn null.
     *
     * @return list<array{at: CarbonImmutable, temperature: float|null, humidity: float|null, co2: float|null, voc: float|null}>
     */
    private function series(int $tenantId, SensePoint $point, CarbonImmutable $from, CarbonImmutable $until, int $bucketMinutes, int $bucketCount): array
    {
        $query = $this->readings($tenantId, $point, $from, $until);
        $driver = $query->getConnection()->getDriverName();
        $seconds = $bucketMinutes * 60;
        $start = $from->format('Y-m-d H:i:s');

        $bucket = $driver === 'sqlite'
            ? "((CAST(strftime('%s', recorded_at) AS INTEGER) - CAST(strftime('%s', ?) AS INTEGER)) / {$seconds})"
            : "(TIMESTAMPDIFF(SECOND, ?, recorded_at) DIV {$seconds})";

        $rows = $query
            ->selectRaw("{$bucket} as bucket", [$start])
            ->selectRaw('AVG(temperature) as temperature, AVG(humidity) as humidity, AVG(co2) as co2, AVG(voc) as voc')
            ->groupBy('bucket')
            ->toBase()
            ->get()
            ->keyBy(fn (object $row): int => (int) $row->bucket);

        // Tijdvakken op de klok (zonder zomeruur-sprong), zoals de opgeslagen tijden.
        $base = CarbonImmutable::createFromFormat('Y-m-d H:i:s', $start, 'UTC');
        $timezone = (string) config('app.timezone');
        $buckets = [];
        for ($index = 0; $index < $bucketCount; $index++) {
            $row = $rows->get($index);
            $buckets[] = [
                'at' => CarbonImmutable::createFromFormat(
                    'Y-m-d H:i:s',
                    $base->addMinutes($index * $bucketMinutes)->format('Y-m-d H:i:s'),
                    $timezone,
                ),
                'temperature' => $row !== null ? $this->rounded(SenseMetric::Temperature, (float) $row->temperature) : null,
                'humidity' => $row !== null ? $this->rounded(SenseMetric::Humidity, (float) $row->humidity) : null,
                'co2' => $row !== null ? $this->rounded(SenseMetric::Co2, (float) $row->co2) : null,
                'voc' => $row !== null ? $this->rounded(SenseMetric::Voc, (float) $row->voc) : null,
            ];
        }

        return $buckets;
    }

    private function heatmap(int $tenantId, SensePoint $point, CarbonImmutable $from, CarbonImmutable $until, SenseMetric $metric): SenseHeatmap
    {
        [$firstHour, $lastHour] = array_map('intval', (array) config('sense.overview.heatmap_hours', [6, 20]));
        $query = $this->readings($tenantId, $point, $from, $until);
        $driver = $query->getConnection()->getDriverName();
        $column = $metric->value;

        [$weekday, $hour] = $driver === 'sqlite'
            ? ["((CAST(strftime('%w', recorded_at) AS INTEGER) + 6) % 7)", "CAST(strftime('%H', recorded_at) AS INTEGER)"]
            : ['WEEKDAY(recorded_at)', 'HOUR(recorded_at)'];

        $cells = $query
            ->selectRaw("{$weekday} as weekday, {$hour} as hour, AVG({$column}) as value")
            ->whereRaw("{$hour} between ? and ?", [$firstHour, $lastHour])
            ->groupBy('weekday', 'hour')
            ->toBase()
            ->get()
            ->keyBy(fn (object $row): string => (int) $row->weekday.'-'.(int) $row->hour);

        $hours = range($firstHour, $lastHour);
        $rows = [];
        for ($day = 0; $day < 7; $day++) {
            $line = [];
            foreach ($hours as $each) {
                $cell = $cells->get($day.'-'.$each);
                $value = $cell !== null ? $this->rounded($metric, (float) $cell->value) : null;
                $line[] = [
                    'hour' => $each,
                    'value' => $value,
                    'status' => $value !== null ? $this->status($metric, $value, $point) : null,
                ];
            }
            $rows[] = ['weekday' => $day + 1, 'cells' => $line];
        }

        return new SenseHeatmap($metric, $hours, $rows);
    }

    /** @return list<SenseMetric> */
    private function metrics(): array
    {
        return [SenseMetric::Temperature, SenseMetric::Humidity, SenseMetric::Co2, SenseMetric::Voc];
    }

    private function rounded(SenseMetric $metric, float $value): float
    {
        return $metric === SenseMetric::Temperature || $metric === SenseMetric::Humidity
            ? round($value, 1)
            : round($value);
    }

    private function low(SensePoint $point, SenseMetric $metric): ?float
    {
        return match ($metric) {
            SenseMetric::Temperature => round((float) $point->temperature_low, 1),
            SenseMetric::Humidity => round((float) $point->humidity_low, 1),
            default => null,
        };
    }

    private function high(SensePoint $point, SenseMetric $metric): float
    {
        return match ($metric) {
            SenseMetric::Temperature => round((float) $point->temperature_high, 1),
            SenseMetric::Humidity => round((float) $point->humidity_high, 1),
            SenseMetric::Co2 => (float) $point->co2_high,
            default => (float) $point->voc_high,
        };
    }
}
