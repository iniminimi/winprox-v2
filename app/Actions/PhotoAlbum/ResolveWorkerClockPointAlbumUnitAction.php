<?php

declare(strict_types=1);

namespace App\Actions\PhotoAlbum;

use App\Actions\Time\FindOpenWorkShiftForWorkerAction;
use App\Models\ClockPoint;
use App\Models\Unit;
use App\Models\Worker;

/**
 * Voor welke unit neemt een uitvoerder albumfoto's op het portaal? Die van de
 * Clock Point waar ze nu ingeklokt is, ook als ze het portaal via het icoon
 * op haar startscherm of een andere Clock Point opende. Niet ingeklokt (of
 * geen album op die klok): de unit van de Clock Point van de geopende pagina.
 */
final class ResolveWorkerClockPointAlbumUnitAction
{
    public function __construct(private FindOpenWorkShiftForWorkerAction $findShift) {}

    public function handle(?Worker $worker, ?ClockPoint $pagePoint): ?Unit
    {
        if ($worker !== null) {
            $shiftPoint = $this->findShift->handle($worker)?->currentClockPoint();
            if ($shiftPoint !== null && (int) $shiftPoint->tenant_id === (int) $worker->tenant_id) {
                $unit = $shiftPoint->albumUnit();
                if ($unit !== null) {
                    return $unit;
                }
            }
        }

        return $pagePoint?->albumUnit();
    }
}
