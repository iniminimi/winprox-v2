<?php

namespace App\Listeners;

use App\Events\Time\SchedulePublished;
use App\Events\Time\ScheduleSaved;
use App\Jobs\PrerenderTeamRosterSheetPdfsJob;
use Carbon\Carbon;

/**
 * Na publiceren of wijzigen van het rooster de PDF van het teamrooster-
 * maandblad op de achtergrond klaarzetten. Geregistreerd via event
 * discovery (app/Listeners).
 */
class PrerenderTeamRosterSheetPdfs
{
    public function handle(SchedulePublished|ScheduleSaved $event): void
    {
        $dates = $event instanceof ScheduleSaved
            ? $event->dates
            : [$event->weekStart, Carbon::parse($event->weekStart)->addDays(6)->toDateString()];

        if ($event->workerIds === [] || $dates === []) {
            return;
        }

        PrerenderTeamRosterSheetPdfsJob::dispatch($event->tenantId, $event->workerIds, array_values($dates));
    }
}
