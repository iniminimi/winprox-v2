<?php

declare(strict_types=1);

namespace App\Actions\Cameras;

use App\Models\Camera;
use App\Support\Audit\AuditRecorder;
use Carbon\CarbonInterface;
use InvalidArgumentException;

/**
 * Een beheerder zoekt in de bewaarde foto's van de camera in de doos, voor een
 * dag en tijdvenster. Elke opzoeking komt in de audit; elke bekeken foto ook
 * (zie ReadCameraPhotoAction).
 */
final class SearchBoxCameraPhotosAction
{
    public function __construct(private AuditRecorder $audit) {}

    public function handle(
        Camera $camera,
        int $tenantId,
        ?int $actorUserId,
        ?CarbonInterface $from,
        ?CarbonInterface $until,
    ): void {
        if ((int) $camera->tenant_id !== $tenantId || ! $camera->isBox()) {
            throw new InvalidArgumentException('camera_not_linked');
        }
        if ($from !== null && $until !== null && $until->lte($from)) {
            throw new InvalidArgumentException('range_invalid');
        }

        $this->audit->record(
            userId: $actorUserId,
            tenantId: $tenantId,
            action: 'camera.photos_searched',
            modelType: Camera::class,
            modelId: (int) $camera->id,
            payload: [
                'clock_point_id' => $camera->clock_point_id,
                'unit_id' => $camera->unit_id,
                'from' => $from?->toIso8601String(),
                'until' => $until?->toIso8601String(),
            ],
        );
    }
}
