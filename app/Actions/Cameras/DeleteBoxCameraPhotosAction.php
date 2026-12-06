<?php

declare(strict_types=1);

namespace App\Actions\Cameras;

use App\Models\Camera;
use App\Models\CameraPhoto;
use App\Support\Audit\AuditRecorder;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

/**
 * Een beheerder wist de opgehaalde foto's van de camera in de doos uit WinProx.
 * De versleutelde originelen op de kaart blijven (die verdwijnen na 30 dagen).
 */
final class DeleteBoxCameraPhotosAction
{
    public function __construct(private AuditRecorder $audit) {}

    public function handle(Camera $camera, int $tenantId, ?int $actorUserId): int
    {
        // Ook een losgekoppelde camera: de beheerder wist haar bewaarde foto's.
        if ((int) $camera->tenant_id !== $tenantId || (! $camera->isBox() && ! $camera->photos()->exists())) {
            throw new InvalidArgumentException('camera_not_linked');
        }

        $disk = Storage::disk(CameraPhoto::DISK);
        $removed = 0;
        CameraPhoto::query()
            ->where('camera_id', $camera->id)
            ->orderBy('id')
            ->chunkById(200, function ($photos) use ($disk, &$removed): void {
                foreach ($photos as $photo) {
                    $disk->delete((string) $photo->path);
                    $photo->delete();
                    $removed++;
                }
            });

        $this->audit->record(
            userId: $actorUserId,
            tenantId: $tenantId,
            action: 'camera.photos_deleted',
            modelType: Camera::class,
            modelId: (int) $camera->id,
            payload: ['count' => $removed],
        );

        return $removed;
    }
}
