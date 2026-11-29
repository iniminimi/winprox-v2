<?php

declare(strict_types=1);

namespace App\Actions\Cameras;

use App\Models\Camera;
use App\Support\Audit\AuditRecorder;
use InvalidArgumentException;

/**
 * Een beheerder vraagt de foto's op van de camera in de doos. De camera ziet
 * dat bij haar volgende statuscheck en stuurt haar foto's versleuteld door.
 */
final class RequestBoxCameraPhotosAction
{
    public function __construct(private AuditRecorder $audit) {}

    public function handle(Camera $camera, int $tenantId, ?int $actorUserId): Camera
    {
        if ((int) $camera->tenant_id !== $tenantId || $camera->clock_point_id === null || ! $camera->isLinked()
            || $camera->key_fingerprint === null) {
            throw new InvalidArgumentException('camera_not_linked');
        }

        $camera->update(['photos_requested_at' => now()]);

        $this->audit->record(
            userId: $actorUserId,
            tenantId: $tenantId,
            action: 'camera.photos_requested',
            modelType: Camera::class,
            modelId: (int) $camera->id,
            payload: ['clock_point_id' => $camera->clock_point_id],
        );

        return $camera;
    }
}
