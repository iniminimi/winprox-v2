<?php

namespace App\Actions\Time;

use App\Enums\PlannedShiftStatus;
use App\Models\PlannedShift;
use App\Models\Tenant;
use App\Models\Worker;
use App\Support\Checkmate\CheckmateMode;
use App\Support\Time\TimeModuleAccess;
use Carbon\Carbon;

/**
 * Zet na publiceren of wijzigen de PDF van het teamrooster-maandblad klaar
 * voor de geraakte locaties en maanden (lopende maand + twee vooruit), in
 * de standaardtaal. Andere talen worden aangemaakt bij het eerste openen.
 * Geeft het aantal opnieuw gerenderde PDF's terug.
 */
class PrerenderTeamRosterSheetPdfsAction
{
    public function __construct(private RenderTeamRosterSheetPdfAction $render) {}

    /**
     * @param  list<int>  $workerIds
     * @param  list<string>  $dates  Y-m-d
     */
    public function handle(int $tenantId, array $workerIds, array $dates): int
    {
        $tenant = Tenant::query()->find($tenantId);
        if ($tenant === null
            || ! $tenant->time_team_roster
            || ! TimeModuleAccess::rosterEnabled($tenant)
            || CheckmateMode::isActive($tenant)) {
            return 0;
        }

        $firstMonth = Carbon::today()->startOfMonth();
        $lastMonth = $firstMonth->copy()->addMonthsNoOverflow(ListPublishedLocationRosterSheetAction::MONTHS_AHEAD);
        $months = collect($dates)
            ->map(fn (string $date) => Carbon::parse($date)->startOfMonth())
            ->filter(fn (Carbon $month) => $month->betweenIncluded($firstMonth, $lastMonth))
            ->unique(fn (Carbon $month) => $month->toDateString())
            ->values();

        $workerIds = array_values(array_unique(array_map('intval', $workerIds)));
        if ($months->isEmpty() || $workerIds === []) {
            return 0;
        }

        $assigned = Worker::query()
            ->where('tenant_id', $tenantId)
            ->whereIn('id', $workerIds)
            ->with('locations:id')
            ->get()
            ->flatMap(fn (Worker $worker) => $worker->locations->pluck('id'));

        $atLocation = PlannedShift::query()
            ->where('tenant_id', $tenantId)
            ->whereIn('worker_id', $workerIds)
            ->where('status', PlannedShiftStatus::Published->value)
            ->whereNotNull('location_id')
            ->whereBetween('work_date', [
                $months->first()->toDateString(),
                $months->last()->copy()->endOfMonth()->toDateString(),
            ])
            ->distinct()
            ->pluck('location_id');

        $locationIds = $assigned->merge($atLocation)->map(fn ($id) => (int) $id)->unique()->values();
        $locale = (string) config('locales.default', 'nl');

        $rendered = 0;
        foreach ($locationIds as $locationId) {
            foreach ($months as $month) {
                if ($this->render->handle($tenantId, $locationId, $month->toDateString(), $locale)->rendered) {
                    $rendered++;
                }
            }
        }

        return $rendered;
    }
}
