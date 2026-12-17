<?php

declare(strict_types=1);

namespace App\Data\Sense;

use App\Enums\SenseAttentionDirection;
use App\Enums\SenseMetric;
use Carbon\CarbonImmutable;

/** Opeenvolgende metingen buiten de grens van één meetwaarde. */
final class SenseDeviation
{
    public function __construct(
        public SenseMetric $metric,
        public SenseAttentionDirection $direction,
        public CarbonImmutable $startedAt,
        public CarbonImmutable $endedAt,
        public int $durationMinutes,
        public float $extreme,
        public float $limit,
        public int $readings,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'metric' => $this->metric->value,
            'direction' => $this->direction->value,
            'started_at' => $this->startedAt->toIso8601String(),
            'ended_at' => $this->endedAt->toIso8601String(),
            'duration_minutes' => $this->durationMinutes,
            'extreme' => $this->extreme,
            'limit' => $this->limit,
            'readings' => $this->readings,
        ];
    }
}
