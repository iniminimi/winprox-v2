<?php

declare(strict_types=1);

namespace App\Support\Locations;

use App\Models\ClockPoint;
use App\Models\EsgMeasurement;
use App\Models\IssueRoundStop;
use App\Models\Location;
use App\Models\Unit;
use App\Models\User;
use App\Models\WorkVisit;
use App\Models\Worker;
use App\Support\Units\UnitDeletionGuard;

/**
 * Eén bron voor "mag deze locatie weg" — gebruikt door DeleteLocationAction en
 * de import-undo's (locaties én klanten). Locaties met enkel onaangeroerde
 * site-units ("Hele locatie") mogen mee gewist worden; een werkadres met
 * WorkVisits nooit (CIAO-bewijs, work_visits cascadet mee).
 *
 * Wissen mag ook geen rechten stil veranderen: een Clock Point zonder
 * vestiging geldt voor iedereen, een medewerker zonder vestiging ziet alles
 * en een uitvoerder zonder vestiging (zonder overal-vlag) mag nergens meer.
 */
final class LocationDeletionGuard
{
    public const BLOCK_HAS_UNITS = 'location_has_units';

    public const BLOCK_HAS_ISSUES = 'location_has_issues';

    public const BLOCK_HAS_CONTENT = 'location_has_content';

    public const BLOCK_HAS_ESG_MEASUREMENTS = 'location_has_esg_measurements';

    public const BLOCK_HAS_WORK_VISITS = 'location_has_work_visits';

    public const BLOCK_HAS_CLOCK_POINTS = 'location_has_clock_points';

    public const BLOCK_ONLY_LOCATION_OF_USER = 'location_only_location_of_user';

    public const BLOCK_ONLY_LOCATION_OF_WORKER = 'location_only_location_of_worker';

    public static function canDelete(Location $location): bool
    {
        return self::blockReason($location) === null;
    }

    public static function blockReason(Location $location): ?string
    {
        if (! self::hasOnlyPristineSiteUnits($location)) {
            return self::BLOCK_HAS_UNITS;
        }

        if ($location->issues()->exists()) {
            return self::BLOCK_HAS_ISSUES;
        }

        if ($location->documents()->exists()
            || $location->announcements()->exists()
            || $location->bulkBatches()->exists()) {
            return self::BLOCK_HAS_CONTENT;
        }

        if (EsgMeasurement::query()->where('location_id', $location->id)->exists()) {
            return self::BLOCK_HAS_ESG_MEASUREMENTS;
        }

        if (WorkVisit::query()->where('location_id', $location->id)->exists()) {
            return self::BLOCK_HAS_WORK_VISITS;
        }

        if (ClockPoint::query()->withoutGlobalScopes()->where('location_id', $location->id)->exists()) {
            return self::BLOCK_HAS_CLOCK_POINTS;
        }

        if (self::isOnlyLocationOfSomeUser($location)) {
            return self::BLOCK_ONLY_LOCATION_OF_USER;
        }

        if (self::isOnlyLocationOfSomeWorker($location)) {
            return self::BLOCK_ONLY_LOCATION_OF_WORKER;
        }

        return null;
    }

    /**
     * Site-unit die nog onaangeroerd is: geen meldingen/taken, rondestops,
     * reserveringen, documenten, mededelingen, ESG-metingen of werkbezoeken.
     */
    public static function isPristineSiteUnit(Unit $unit): bool
    {
        return (bool) $unit->is_site_unit
            && UnitDeletionGuard::canDelete($unit)
            && ! IssueRoundStop::query()->where('unit_id', $unit->id)->exists()
            && ! $unit->reservations()->exists()
            && ! $unit->documents()->exists()
            && ! $unit->announcements()->exists()
            && ! WorkVisit::query()->where('unit_id', $unit->id)->exists();
    }

    private static function hasOnlyPristineSiteUnits(Location $location): bool
    {
        return $location->units()->get()->every(
            static fn (Unit $unit): bool => self::isPristineSiteUnit($unit),
        );
    }

    /**
     * Medewerker die enkel aan deze locatie hangt: na het wissen zou ze geen
     * enkele locatie meer hebben. Een medewerker is nooit zonder locatie.
     */
    private static function isOnlyLocationOfSomeUser(Location $location): bool
    {
        $locationId = (int) $location->id;

        return User::query()
            ->whereHas('locations', static fn ($query) => $query->where('locations.id', $locationId))
            ->whereDoesntHave('locations', static fn ($query) => $query->where('locations.id', '!=', $locationId))
            ->exists();
    }

    /** Uitvoerder zonder overal-vlag die enkel aan deze locatie hangt. */
    private static function isOnlyLocationOfSomeWorker(Location $location): bool
    {
        $locationId = (int) $location->id;

        return Worker::query()
            ->withoutGlobalScopes()
            ->where('is_active', true)
            ->where('clocks_all_locations', false)
            ->whereHas('locations', static fn ($query) => $query->where('locations.id', $locationId))
            ->whereDoesntHave('locations', static fn ($query) => $query->where('locations.id', '!=', $locationId))
            ->exists();
    }
}
