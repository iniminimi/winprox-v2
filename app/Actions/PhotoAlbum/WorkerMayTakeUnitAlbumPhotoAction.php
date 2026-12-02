<?php

declare(strict_types=1);

namespace App\Actions\PhotoAlbum;

use App\Actions\Time\FindOpenWorkShiftForWorkerAction;
use App\Models\Unit;
use App\Models\Worker;

/**
 * Albumfoto's op een unit-QR of een Clock Point: alleen een uitvoerder
 * die op de locatie van dat lokaal is ingeklokt. Geen bezoeker, geen
 * aanmelding zonder open dienst.
 */
final class WorkerMayTakeUnitAlbumPhotoAction
{
    public function __construct(private FindOpenWorkShiftForWorkerAction $findShift) {}

    public function handle(Worker $worker, Unit $unit): bool
    {
        return $this->denial($worker, $unit) === null;
    }

    public function denial(Worker $worker, Unit $unit): ?string
    {
        if ((int) $worker->tenant_id !== (int) $unit->tenant_id) {
            return 'album_unit_not_allowed';
        }

        if (! $unit->allowsPhotoAlbum()) {
            return 'album_disabled';
        }

        $locationId = $unit->location_id !== null ? (int) $unit->location_id : null;
        if (! $worker->canClockAt($locationId)) {
            return 'album_unit_not_allowed';
        }

        if ($locationId === null) {
            return 'album_not_clocked_in';
        }

        $shift = $this->findShift->handle($worker);
        $point = $shift?->currentClockPoint();
        if ($point === null
            || $point->location_id === null
            || (int) $point->location_id !== $locationId) {
            return 'album_not_clocked_in';
        }

        return null;
    }
}
