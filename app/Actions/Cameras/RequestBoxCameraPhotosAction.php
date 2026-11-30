<?php

declare(strict_types=1);

namespace App\Actions\Cameras;

use App\Models\Camera;
use App\Support\Audit\AuditRecorder;
use Carbon\CarbonInterface;
use InvalidArgumentException;

/**
 * Een beheerder vraagt de foto's op van de camera in de doos, eventueel enkel
 * tussen twee tijdstippen. De camera ziet dat bij haar volgende statuscheck
 * en stuurt alleen de foto's uit die periode versleuteld door.
 */
final class RequestBoxCameraPhotosAction
{
    public function __construct(private AuditRecorder $audit) {}

    public function handle(
        Camera $camera,
        int $tenantId,
        ?int $actorUserId,
        ?CarbonInterface $from = null,
        ?CarbonInterface $until = null,
    ): Camera {
        if ((int) $camera->tenant_id !== $tenantId || ! $camera->isBox() || ! $camera->isLinked()) {
            throw new InvalidArgumentException('camera_not_linked');
        }
        if ($from !== null && $until !== null && $until->lte($from)) {
            throw new InvalidArgumentException('range_invalid');
        }

        $camera->update([
            'photos_requested_at' => now(),
            'photos_from' => $from,
            'photos_until' => $until,
        ]);

        $this->audit->record(
            userId: $actorUserId,
            tenantId: $tenantId,
            action: 'camera.photos_requested',
            modelType: Camera::class,
            modelId: (int) $camera->id,
            payload: [
                'clock_point_id' => $camera->clock_point_id,
                'unit_id' => $camera->unit_id,
                'from' => $from?->toIso8601String(),
                'until' => $until?->toIso8601String(),
            ],
        );

        return $camera;
    }
}
