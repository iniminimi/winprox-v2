<?php

namespace App\Actions\Time;

use App\Models\ClockPoint;
use App\Models\Location;
use App\Models\Tenant;
use App\Models\Unit;
use App\Support\Audit\AuditRecorder;
use InvalidArgumentException;

class UpdateClockPointAction
{
    public function __construct(private AuditRecorder $audit) {}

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

        $rawUnitId = array_key_exists('unit_id', $data) ? $data['unit_id'] : $clockPoint->unit_id;

        $clockPoint->update([
            'name' => trim((string) ($data['name'] ?? $clockPoint->name)),
            'location_id' => $locationId,
            'unit_id' => $this->unitIdFor((int) $clockPoint->tenant_id, $locationId !== null ? (int) $locationId : null, $rawUnitId),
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

    private function unitIdFor(int $tenantId, ?int $locationId, mixed $unitId): ?int
    {
        if ($locationId === null || $unitId === null || $unitId === '') {
            return null;
        }

        $unitId = (int) $unitId;
        if ($unitId <= 0) {
            return null;
        }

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
}
