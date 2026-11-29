<?php

declare(strict_types=1);

namespace App\Actions\Cameras;

use App\Models\Camera;
use App\Models\CameraPhoto;
use App\Support\Cameras\CameraPhotoCipher;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Een versleutelde foto van de camera in de doos, alleen terwijl een beheerder
 * ze opvroeg. Ze blijft versleuteld op de server; dezelfde naam komt één keer.
 */
final class StoreBoxCameraPhotoAction
{
    public function handle(Camera $camera, UploadedFile $file, string $name): ?CameraPhoto
    {
        if ($camera->clock_point_id === null || ! $camera->hasOpenPhotoRequest()) {
            throw new InvalidArgumentException('not_requested');
        }

        $blob = (string) file_get_contents($file->getRealPath());
        if (! CameraPhotoCipher::looksEncrypted($blob)) {
            throw new InvalidArgumentException('not_encrypted');
        }

        $camera->update(['last_seen_at' => now()]);

        $exists = CameraPhoto::query()
            ->withoutGlobalScopes()
            ->where('camera_id', $camera->id)
            ->where('name', $name)
            ->exists();
        if ($exists) {
            return null;
        }

        $path = sprintf('cameras/%d/%d/%s.wpx', $camera->tenant_id, $camera->id, Str::lower(Str::ulid()));
        Storage::disk(CameraPhoto::DISK)->put($path, $blob);

        return CameraPhoto::query()->create([
            'tenant_id' => $camera->tenant_id,
            'camera_id' => $camera->id,
            'path' => $path,
            'mime' => 'image/jpeg',
            'encrypted' => true,
            'name' => $name,
        ]);
    }
}
