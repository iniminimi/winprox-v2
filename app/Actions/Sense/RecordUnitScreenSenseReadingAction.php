<?php

declare(strict_types=1);

namespace App\Actions\Sense;

use App\Data\Sense\RecordSenseReadingData;
use App\Models\Screen;
use App\Models\SensePoint;
use App\Support\Screens\DisplayHours;
use InvalidArgumentException;

class RecordUnitScreenSenseReadingAction
{
    public function __construct(private RecordSenseReadingAction $record) {}

    /**
     * Buiten de schermuren van het scherm bewaren we niets: null.
     *
     * @return array{reading: \App\Models\SenseReading, created: bool}|null
     */
    public function handle(Screen $screen, RecordSenseReadingData $data): ?array
    {
        $point = SensePoint::query()->where('screen_id', $screen->id)->first();

        if (! $screen->has_sense || ! $point instanceof SensePoint) {
            throw new InvalidArgumentException('sense_disabled');
        }

        if (! DisplayHours::contains($screen->display_on_from, $screen->display_on_until, $data->recordedAt)) {
            return null;
        }

        return $this->record->handle($point, $data);
    }
}
