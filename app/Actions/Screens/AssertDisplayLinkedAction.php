<?php

declare(strict_types=1);

namespace App\Actions\Screens;

use App\Models\ClockPoint;
use App\Models\Screen;
use InvalidArgumentException;

/**
 * Scherminstellingen gelden pas als er een toestel gekoppeld is. Zonder scherm
 * weigeren de instel-Actions met de code `display_not_linked`. Koppelen zelf en
 * foto's wissen blijven mogelijk; bewaarde waarden blijven staan.
 */
class AssertDisplayLinkedAction
{
    public function handle(Screen|ClockPoint $target): void
    {
        if (! $this->isLinked($target)) {
            throw new InvalidArgumentException('display_not_linked');
        }
    }

    public function isLinked(Screen|ClockPoint $target): bool
    {
        if ($target instanceof ClockPoint) {
            return $target->hasLinkedDisplay();
        }

        if ($target->clock_point_id !== null) {
            return (bool) $target->clockPoint?->hasLinkedDisplay();
        }

        return $target->isLinked();
    }
}
