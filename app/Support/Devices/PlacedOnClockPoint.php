<?php

declare(strict_types=1);

namespace App\Support\Devices;

use App\Models\Camera;
use App\Models\ClockPoint;
use App\Models\Screen;
use App\Support\Ops\HardwareMac;

/** Een scherm of camera die bij een Clock Point hoort, niet nog eens bij een lokaal. */
final class PlacedOnClockPoint
{
    /**
     * @param  list<string>  $cameraMacs
     * @param  list<string>  $screenMacs
     */
    public function __construct(
        private array $cameraMacs,
        private array $screenMacs,
    ) {}

    public static function current(): self
    {
        $cameraMacs = Camera::query()
            ->whereNotNull('clock_point_id')
            ->whereNotNull('device_hint')
            ->pluck('device_hint')
            ->map(fn ($mac) => HardwareMac::normalize((string) $mac))
            ->filter()
            ->unique()
            ->values()
            ->all();

        $screenMacs = ClockPoint::query()
            ->whereNotNull('display_paired_at')
            ->whereNotNull('display_device_hint')
            ->pluck('display_device_hint')
            ->map(fn ($mac) => HardwareMac::normalize((string) $mac))
            ->filter()
            ->unique()
            ->values()
            ->all();

        return new self($cameraMacs, $screenMacs);
    }

    public function camera(?Camera $camera): bool
    {
        if (! $camera instanceof Camera || ! $camera->isLinked()) {
            return false;
        }

        if ($camera->clock_point_id !== null) {
            return true;
        }

        $mac = HardwareMac::normalize($camera->device_hint);

        return $mac !== null && in_array($mac, $this->cameraMacs, true);
    }

    public function screen(?Screen $screen): bool
    {
        if (! $screen instanceof Screen || ! $screen->isLinked()) {
            return false;
        }

        if ($screen->clock_point_id !== null) {
            return true;
        }

        $mac = HardwareMac::normalize($screen->device_hint);

        return $mac !== null && in_array($mac, $this->screenMacs, true);
    }
}
