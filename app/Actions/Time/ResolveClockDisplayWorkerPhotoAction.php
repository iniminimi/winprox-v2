<?php

declare(strict_types=1);

namespace App\Actions\Time;

use App\Models\ClockPoint;
use Illuminate\Support\Facades\Storage;

/**
 * Werkerfoto voor een klokscherm: enkel als de worker in de lijst van dit
 * Clock Point zit (zelfde tenant- en locatiescope als
 * ListClockDisplayWorkersAction) en een JPEG-foto heeft. Geeft de bytes
 * van het bestaande bestand terug — de server verkleint niets (§7).
 * null = niet tonen (onbekend, buiten scope, geen foto of geen JPEG).
 */
class ResolveClockDisplayWorkerPhotoAction
{
    public function __construct(
        private ListClockDisplayWorkersAction $listWorkers,
    ) {}

    public function handle(ClockPoint $clockPoint, int $workerId): ?string
    {
        $photoPath = $this->listWorkers->scopedQuery($clockPoint)
            ->whereKey($workerId)
            ->value('photo_path');

        if (! is_string($photoPath) || $photoPath === '') {
            return null;
        }

        $disk = Storage::disk('public');
        if (! $disk->exists($photoPath)) {
            return null;
        }

        $bytes = $disk->get($photoPath);

        // Het scherm decodeert enkel JPEG (TJpgD).
        if (! is_string($bytes) || ! str_starts_with($bytes, "\xFF\xD8\xFF")) {
            return null;
        }

        return $bytes;
    }
}
