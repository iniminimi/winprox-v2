<?php

declare(strict_types=1);

namespace App\Actions\Time;

use App\Actions\Locations\EnsureSiteUnitForLocationAction;
use App\Models\Location;
use App\Models\Unit;
use InvalidArgumentException;

/**
 * Een Clock Point met locatie hangt altijd aan een unit van die locatie.
 * Gekozen unit: moet bij de locatie horen. Geen keuze (API, automatisch
 * aangemaakt): de locatie-unit, anders de eerste actieve unit. Heeft de
 * locatie nog geen units, dan maakt dit de locatie-unit aan.
 */
final class ResolveClockPointUnitAction
{
    public function __construct(private EnsureSiteUnitForLocationAction $ensureSiteUnit) {}

    public function handle(int $tenantId, ?int $locationId, mixed $unitId, ?int $actorUserId = null): ?int
    {
        if ($locationId === null) {
            return null;
        }

        $unitId = ($unitId === null || $unitId === '') ? 0 : (int) $unitId;
        if ($unitId > 0) {
            $belongs = Unit::query()
                ->where('tenant_id', $tenantId)
                ->whereKey($unitId)
                ->where('location_id', $locationId)
                ->exists();

            if (! $belongs) {
                throw new InvalidArgumentException('unit_location_mismatch');
            }

            return $unitId;
        }

        return $this->defaultUnitId($tenantId, $locationId, $actorUserId);
    }

    private function defaultUnitId(int $tenantId, int $locationId, ?int $actorUserId): ?int
    {
        $existing = Unit::query()
            ->where('tenant_id', $tenantId)
            ->where('location_id', $locationId)
            ->where('is_active', true)
            ->orderByDesc('is_site_unit')
            ->orderBy('name')
            ->value('id');

        if ($existing !== null) {
            return (int) $existing;
        }

        $location = Location::query()
            ->where('tenant_id', $tenantId)
            ->whereKey($locationId)
            ->first();
        if (! $location instanceof Location) {
            return null;
        }

        $created = $this->ensureSiteUnit->handle($location, $tenantId, $actorUserId);

        return $created !== null ? (int) $created->id : null;
    }
}
