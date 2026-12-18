<?php

declare(strict_types=1);

namespace App\Actions\Cameras;

use App\Models\CameraPhoto;
use App\Support\Audit\AuditRecorder;
use App\Support\Cameras\CameraPhotoCipher;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

/**
 * Een camerafoto bekijken. Een versleutelde foto wordt alleen in het geheugen
 * geopend, nooit leesbaar op schijf gezet. Een groot geopende foto komt in de
 * audit; een tegel in de galerij niet (de opzoeking zelf staat al in de audit).
 */
final class ReadCameraPhotoAction
{
    public function __construct(
        private AuditRecorder $audit,
        private LoadCameraPhotoKeyAction $loadKey,
    ) {}

    public function handle(CameraPhoto $photo, int $tenantId, ?int $actorUserId, bool $recordView = true): string
    {
        $disk = Storage::disk(CameraPhoto::DISK);
        if ((int) $photo->tenant_id !== $tenantId || ! $disk->exists((string) $photo->path)) {
            throw new InvalidArgumentException('photo_missing');
        }

        $bytes = (string) $disk->get((string) $photo->path);
        if ($photo->encrypted) {
            $bytes = CameraPhotoCipher::open($bytes, $this->loadKey->handle()['private'])
                ?? throw new InvalidArgumentException('photo_unreadable');
        }

        if (! $recordView) {
            return $bytes;
        }

        $this->audit->record(
            userId: $actorUserId,
            tenantId: $tenantId,
            action: 'camera.photo_viewed',
            modelType: CameraPhoto::class,
            modelId: (int) $photo->id,
            payload: ['camera_id' => $photo->camera_id],
        );

        return $bytes;
    }
}
