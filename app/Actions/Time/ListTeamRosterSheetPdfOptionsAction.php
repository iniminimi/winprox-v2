<?php

namespace App\Actions\Time;

use App\Data\Time\TeamRosterSheetPdfOptions;
use App\Models\Location;
use App\Models\PlannedShift;
use App\Support\Time\TimeModuleAccess;
use Carbon\Carbon;

/**
 * Welke PDF's van het teamrooster een uitvoerder kan openen: de lopende
 * maand altijd, de volgende twee zolang er aaneensluitend iets
 * gepubliceerd is. Een onbekende locatie valt terug op de eerste eigen.
 */
class ListTeamRosterSheetPdfOptionsAction
{
    /**
     * @param  list<int>  $allowedLocationIds
     */
    public function handle(int $tenantId, array $allowedLocationIds, ?int $locationId, ?string $locale = null): TeamRosterSheetPdfOptions
    {
        TimeModuleAccess::assertEnabledForTenantId($tenantId);

        $locale = $locale ?: app()->getLocale();
        $ids = array_values(array_unique(array_map('intval', $allowedLocationIds)));
        $locations = $ids === [] ? [] : Location::query()
            ->where('tenant_id', $tenantId)
            ->whereIn('id', $ids)
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (Location $location) => ['id' => (int) $location->id, 'name' => (string) $location->name])
            ->values()
            ->all();

        $locationIds = array_column($locations, 'id');
        $locationId = in_array((int) $locationId, $locationIds, true)
            ? (int) $locationId
            : ($locationIds[0] ?? 0);
        if ($locationId === 0) {
            return new TeamRosterSheetPdfOptions($locations, 0, []);
        }

        $month = Carbon::today()->startOfMonth();
        $months = [$this->month($month, $locale)];
        for ($i = 1; $i <= ListPublishedLocationRosterSheetAction::MONTHS_AHEAD; $i++) {
            $month = $month->copy()->addMonthNoOverflow();
            $published = PlannedShift::query()
                ->publishedForLocationRoster($tenantId, $locationId)
                ->whereBetween('work_date', [$month->toDateString(), $month->copy()->endOfMonth()->toDateString()])
                ->exists();
            if (! $published) {
                break;
            }
            $months[] = $this->month($month, $locale);
        }

        return new TeamRosterSheetPdfOptions($locations, $locationId, $months);
    }

    /**
     * @return array{month: string, label: string}
     */
    private function month(Carbon $month, string $locale): array
    {
        return [
            'month' => $month->format('Y-m'),
            'label' => $month->copy()->locale($locale)->translatedFormat('F Y'),
        ];
    }
}
