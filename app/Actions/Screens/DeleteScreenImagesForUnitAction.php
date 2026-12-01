<?php

declare(strict_types=1);

namespace App\Actions\Screens;

use App\Models\ClockDisplayImage;
use App\Models\Unit;
use Illuminate\Support\Facades\Storage;

/** Screensaverfoto's van het scherm van een unit wissen vóór de unit weggaat (de rijen volgen via cascade). */
class DeleteScreenImagesForUnitAction
{
    public function handle(Unit $unit): void
    {
        $disk = Storage::disk('public');

        ClockDisplayImage::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $unit->tenant_id)
            ->whereIn('screen_id', $unit->screen()->select('id'))
            ->orderBy('id')
            ->each(function (ClockDisplayImage $image) use ($disk): void {
                $disk->delete((string) $image->path);
            });
    }
}
