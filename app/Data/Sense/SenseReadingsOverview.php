<?php

declare(strict_types=1);

namespace App\Data\Sense;

use App\Enums\SenseMetric;
use Carbon\CarbonImmutable;

/** Visueel overzicht van de metingen van één Sense-scherm over een periode. */
final class SenseReadingsOverview
{
    /**
     * @param  list<SenseMetricSummary>  $metrics
     * @param  list<SenseDeviation>  $deviations
     */
    public function __construct(
        public int $sensePointId,
        public CarbonImmutable $from,
        public CarbonImmutable $until,
        public int $readings,
        public array $metrics,
        public SenseCourse $course,
        public SenseHeatmap $heatmap,
        public array $deviations,
    ) {}

    public function summary(SenseMetric $metric): ?SenseMetricSummary
    {
        foreach ($this->metrics as $summary) {
            if ($summary->metric === $metric) {
                return $summary;
            }
        }

        return null;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'sense_point_id' => $this->sensePointId,
            'from' => $this->from->toIso8601String(),
            'until' => $this->until->toIso8601String(),
            'readings' => $this->readings,
            'metrics' => array_map(fn (SenseMetricSummary $summary): array => $summary->toArray(), $this->metrics),
            'course' => $this->course->toArray(),
            'heatmap' => $this->heatmap->toArray(),
            'deviations' => array_map(fn (SenseDeviation $deviation): array => $deviation->toArray(), $this->deviations),
        ];
    }
}
