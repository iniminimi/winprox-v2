<?php

namespace App\Actions\Time;

use App\Models\InternalTeam;
use App\Models\Location;

/**
 * Houdt alleen een team- en locatiefilter over die het uurrooster ook als
 * keuze toont: een actief team van de tenant, en een actieve locatie waar
 * de kijker toegang toe heeft. Een onthouden filter (cookie of link) van
 * een team dat intussen uit staat of van een andere organisatie zou anders
 * onzichtbaar blijven filteren: de keuzelijst toont dan "Alle teams" terwijl
 * het rooster leeg blijft.
 */
class ResolveRosterScopeAction
{
    /**
     * @param  list<int>|null  $actorLocationIds  null = alle locaties
     * @return array{0: int|null, 1: int|null} [teamId, locationId]
     */
    public function handle(int $tenantId, ?int $teamId, ?int $locationId, ?array $actorLocationIds): array
    {
        if ($teamId !== null) {
            $teamExists = InternalTeam::query()
                ->where('tenant_id', $tenantId)
                ->where('is_active', true)
                ->whereKey($teamId)
                ->exists();
            if (! $teamExists) {
                $teamId = null;
            }
        }

        if ($locationId !== null) {
            $locationExists = Location::query()
                ->where('tenant_id', $tenantId)
                ->where('is_active', true)
                ->whereKey($locationId)
                ->when($actorLocationIds !== null, fn ($q) => $q->whereIn('id', $actorLocationIds ?: [0]))
                ->exists();
            if (! $locationExists) {
                $locationId = null;
            }
        }

        return [$teamId, $locationId];
    }
}
