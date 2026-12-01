<?php

namespace App\Actions\Time;

use App\Models\ClockPoint;
use App\Models\Location;
use App\Models\Tenant;
use App\Models\Unit;
use App\Support\Audit\AuditRecorder;
use Illuminate\Support\Str;
use InvalidArgumentException;

class CreateClockPointAction
{
    public function __construct(
        private ScheduleClockPointQrRecommendationAction $scheduleRecommendation,
        private AuditRecorder $audit,
    ) {}

    public function handle(Tenant $tenant, array $data, ?int $actorUserId): ClockPoint
    {
        // Checkmate: max. één Clock Point («Aanmelden»). EnsureDefault mag de eerste
        // aanmaken; extra via UI/API wordt geweigerd.
        if ($tenant->checkmateMode()
            && ClockPoint::query()->where('tenant_id', $tenant->id)->exists()) {
            throw new InvalidArgumentException('checkmate_single_clock_point');
        }

        $locationId = $tenant->checkmateMode() ? null : ($data['location_id'] ?? null);
        if ($locationId !== null) {
            Location::query()
                ->where('tenant_id', $tenant->id)
                ->whereKey($locationId)
                ->firstOrFail();
        }

        $clockPoint = ClockPoint::create([
            'tenant_id' => $tenant->id,
            'location_id' => $locationId,
            'unit_id' => $this->unitIdFor((int) $tenant->id, $locationId, $data['unit_id'] ?? null),
            'name' => trim((string) $data['name']),
            'qr_token' => Str::lower(Str::random(40)),
            'qr_renewed_at' => now(),
            'is_active' => (bool) ($data['is_active'] ?? true),
            'homescreen_shortcut' => (bool) ($data['homescreen_shortcut'] ?? false),
            'album_photos_enabled' => (bool) ($data['album_photos_enabled'] ?? true),
            'sort_order' => (int) ($data['sort_order'] ?? 0),
        ]);

        if ($tenant->effectiveTimeQrRotationMonths() !== null) {
            $this->scheduleRecommendation->handle($clockPoint, $tenant, $clockPoint->qr_renewed_at);
        }

        $this->audit->record(
            userId: $actorUserId,
            tenantId: (int) $tenant->id,
            action: 'clock_point.created',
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
