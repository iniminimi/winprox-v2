<?php

namespace App\Support\Time;

use App\Models\ShiftType;
use App\Models\Worker;
use Illuminate\Support\Collection;

/**
 * Welke shifttype hoort bij een code, als dezelfde code op verschillende
 * locaties andere uren heeft. De volgorde van de locaties beslist:
 * groep in de cel, dan de locatie van het gefilterde rooster, dan de
 * standaardgroep van de uitvoerder en daarna de andere locaties van de uitvoerder.
 */
final class ShiftTypeLocations
{
    /**
     * Laatste plaats in de volgorde voor wie overal mag inklokken: daarna
     * telt elke locatie, zolang de code niet dubbelzinnig is.
     */
    public const ANYWHERE = 0;

    /**
     * Locaties in volgorde van voorrang voor een uitvoerder. null = geen
     * voorkeur bekend (overal inklokken zonder standaardgroep).
     *
     * @return list<int>|null
     */
    public static function priorityFor(?Worker $worker, ?int $filterLocationId = null, ?bool $checkmate = null): ?array
    {
        if ($filterLocationId !== null) {
            return [$filterLocationId];
        }

        if (! $worker instanceof Worker) {
            return null;
        }

        // Checkmate kent geen vaste vestigingen (zie Worker::canClockAt).
        // Geef de vlag mee als de tenant al geladen is: geen query per uitvoerder.
        if ($checkmate === null) {
            $tenant = $worker->relationLoaded('tenant') ? $worker->tenant : $worker->tenant()->first();
            $checkmate = $tenant !== null && $tenant->checkmateMode();
        }
        if ($checkmate) {
            return null;
        }

        $priority = [];
        $defaultLocation = $worker->default_unit_id !== null
            ? ($worker->relationLoaded('defaultUnit') ? $worker->defaultUnit : $worker->defaultUnit()->first())?->location_id
            : null;
        if ($defaultLocation !== null) {
            $priority[] = (int) $defaultLocation;
        }

        foreach ($worker->assignedLocationIds() as $locationId) {
            if (! in_array($locationId, $priority, true)) {
                $priority[] = $locationId;
            }
        }

        if ($worker->clocksAllLocations()) {
            $priority[] = self::ANYWHERE;
        }

        return $priority === [] ? null : $priority;
    }

    /**
     * @param  list<int>|null  $priority
     */
    public static function allows(ShiftType $type, ?array $priority): bool
    {
        if ($priority === null || in_array(self::ANYWHERE, $priority, true)) {
            return true;
        }

        return $type->appliesAtAny($priority);
    }

    /**
     * @param  Collection<int, ShiftType>  $types  actieve types met deze code
     * @param  list<int>|null  $priority
     * @return array{0: ?ShiftType, 1: ?string} type of fout-sleutel
     */
    public static function pick(Collection $types, ?array $priority): array
    {
        if ($types->isEmpty()) {
            return [null, 'time.schedule.errors.unknown_code'];
        }

        if ($priority === null) {
            return self::pickAnywhere($types);
        }

        foreach ($priority as $locationId) {
            if ($locationId === self::ANYWHERE) {
                return self::pickAnywhere($types);
            }
            $match = $types->first(fn (ShiftType $type) => $type->appliesAt($locationId));
            if ($match instanceof ShiftType) {
                return [$match, null];
            }
        }

        return [null, 'time.schedule.errors.code_not_at_location'];
    }

    /**
     * @param  Collection<int, ShiftType>  $types
     * @return array{0: ?ShiftType, 1: ?string}
     */
    private static function pickAnywhere(Collection $types): array
    {
        if ($types->count() === 1) {
            return [$types->first(), null];
        }

        $global = $types->first(fn (ShiftType $type) => $type->all_locations);

        return $global instanceof ShiftType
            ? [$global, null]
            : [null, 'time.schedule.errors.ambiguous_code'];
    }
}
