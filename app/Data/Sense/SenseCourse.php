<?php

declare(strict_types=1);

namespace App\Data\Sense;

use App\Enums\SenseMetric;
use Carbon\CarbonImmutable;

/** Verloop van één meetwaarde over de periode, met de grenzen en de piek. */
final class SenseCourse
{
    /**
     * @param  list<array{at: CarbonImmutable, value: float|null}>  $points
     */
    public function __construct(
        public SenseMetric $metric,
        public int $bucketMinutes,
        public array $points,
        public ?float $low,
        public float $high,
        public ?float $peakValue,
        public ?CarbonImmutable $peakAt,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'metric' => $this->metric->value,
            'bucket_minutes' => $this->bucketMinutes,
            'points' => array_map(fn (array $point): array => [
                'at' => $point['at']->toIso8601String(),
                'value' => $point['value'],
            ], $this->points),
            'low' => $this->low,
            'high' => $this->high,
            'peak' => $this->peakAt !== null ? [
                'value' => $this->peakValue,
                'at' => $this->peakAt->toIso8601String(),
            ] : null,
        ];
    }
}
