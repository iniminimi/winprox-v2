<?php

declare(strict_types=1);

namespace App\Data\Sense;

final class SenseRoomView
{
    public function __construct(
        public int $id,
        public string $name,
        public bool $ok,
        public ?string $preset,
        public SenseScaleView $temperature,
        public SenseScaleView $humidity,
        public SenseScaleView $co2,
        public SenseScaleView $voc,
        public string $locale,
        public float $temperatureOffset = 0.0,
        public float $humidityOffset = 0.0,
    ) {}
}
