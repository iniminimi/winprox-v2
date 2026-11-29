<?php

declare(strict_types=1);

namespace App\Actions\Cameras;

use App\Models\Camera;
use App\Models\CameraPhoto;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

final class ListCameraPhotosAction
{
    /**
     * @return LengthAwarePaginator<int, CameraPhoto>
     */
    public function handle(Camera $camera, int $perPage = 24): LengthAwarePaginator
    {
        return CameraPhoto::query()
            ->where('camera_id', $camera->id)
            ->orderByDesc('id')
            ->paginate($perPage);
    }
}
