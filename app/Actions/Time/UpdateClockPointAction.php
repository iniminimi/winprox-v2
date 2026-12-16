<?php

namespace App\Actions\Time;

use App\Models\ClockPoint;
use App\Models\Location;
use App\Models\Tenant;
use App\Support\Audit\AuditRecorder;

class UpdateClockPointAction
{
    public function __construct(
        private AuditRecorder $audit,
        private ResolveClockPointUnitAction $resolveUnit,
    ) {}

    public function handle(ClockPoint $clockPoint, array $data, ?int $actorUserId): ClockPoint
    {
        $tenant = Tenant::query()->find((int) $clockPoint->tenant_id);
        $checkmate = $tenant?->checkmateMode() ?? false;

        // Checkmate: geen vestiging op Clock Point (klantlocaties ≠ prikklok-vestiging).
        $locationId = $checkmate ? null : ($data['location_id'] ?? $clockPoint->location_id);
        if ($locationId !== null) {
            Location::query()
                ->where('tenant_id', $clockPoint->tenant_id)
                ->whereKey($locationId)
                ->firstOrFail();
        }

        // Andere locatie zonder nieuwe unit: de oude unit past niet meer, dus opnieuw kiezen.
        $sameLocation = (int) ($locationId ?? 0) === (int) ($clockPoint->location_id ?? 0);
        $rawUnitId = array_key_exists('unit_id', $data)
            ? $data['unit_id']
            : ($sameLocation ? $clockPoint->unit_id : null);

        $clockPoint->update([
            'name' => trim((string) ($data['name'] ?? $clockPoint->name)),
            'location_id' => $locationId,
            'unit_id' => $this->resolveUnit->handle(
                (int) $clockPoint->tenant_id,
                $locationId !== null ? (int) $locationId : null,
                $rawUnitId,
                $actorUserId,
            ),
            'sort_order' => $checkmate
                ? (int) $clockPoint->sort_order
                : (int) ($data['sort_order'] ?? $clockPoint->sort_order),
            'homescreen_shortcut' => (bool) ($data['homescreen_shortcut'] ?? $clockPoint->homescreen_shortcut),
            'album_photos_enabled' => (bool) ($data['album_photos_enabled'] ?? $clockPoint->album_photos_enabled),
        ]);

        $this->audit->record(
            userId: $actorUserId,
            tenantId: (int) $clockPoint->tenant_id,
            action: 'clock_point.updated',
            modelType: ClockPoint::class,
            modelId: $clockPoint->id,
            payload: [
                'clock_point_id' => $clockPoint->id,
                'album_photos_enabled' => (bool) $clockPoint->album_photos_enabled,
            ],
        );

        return $clockPoint->fresh(['location', 'unit']);
    }
}
