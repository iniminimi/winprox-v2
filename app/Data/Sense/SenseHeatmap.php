<?php

declare(strict_types=1);

namespace App\Data\Sense;

use App\Enums\SenseLimitStatus;
use App\Enums\SenseMetric;

/** Gemiddelde per weekdag (1 = maandag) en uur, met de status tegenover de grenzen. */
final class SenseHeatmap
{
    /**
     * @param  list<int>  $hours
     * @param  list<array{weekday: int, cells: list<array{hour: int, value: float|null, status: SenseLimitStatus|null}>}>  $rows
     */
    public function __construct(
        public SenseMetric $metric,
        public array $hours,
        public array $rows,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'metric' => $this->metric->value,
            'hours' => $this->hours,
            'rows' => array_map(fn (array $row): array => [
                'weekday' => $row['weekday'],
                'cells' => array_map(fn (array $cell): array => [
                    'hour' => $cell['hour'],
                    'value' => $cell['value'],
                    'status' => $cell['status']?->value,
                ], $row['cells']),
            ], $this->rows),
        ];
    }
}
