<?php

declare(strict_types=1);

namespace App\Data\Sense;

use App\Enums\SenseLimitStatus;
use App\Enums\SenseMetric;

/** Eén meetwaarde in het overzicht: laatste waarde, uitersten, reeks en tijd binnen de grenzen. */
final class SenseMetricSummary
{
    /**
     * @param  list<float|null>  $series  uurgemiddelden over de laatste 24 uur tot de laatste meting, null = geen meting
     */
    public function __construct(
        public SenseMetric $metric,
        public ?float $latest,
        public ?float $min,
        public ?float $max,
        public ?float $withinPercent,
        public ?SenseLimitStatus $status,
        public ?float $low,
        public float $high,
        public array $series,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'metric' => $this->metric->value,
            'latest' => $this->latest,
            'min' => $this->min,
            'max' => $this->max,
            'within_percent' => $this->withinPercent,
            'status' => $this->status?->value,
            'low' => $this->low,
            'high' => $this->high,
            'series' => $this->series,
        ];
    }
}
