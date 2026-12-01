<?php

declare(strict_types=1);

namespace App\Actions\Cameras;

use App\Models\Camera;
use App\Models\CameraPhoto;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

final class ListCameraPhotosAction
{
    /**
     * @return LengthAwarePaginator<int, CameraPhoto>
     */
    public function handle(
        Camera $camera,
        int $perPage = 24,
        ?CarbonInterface $from = null,
        ?CarbonInterface $until = null,
    ): LengthAwarePaginator {
        return CameraPhoto::query()
            ->where('camera_id', $camera->id)
            ->when($from !== null, fn ($query) => $query->where('created_at', '>=', $from))
            ->when($until !== null, fn ($query) => $query->where('created_at', '<=', $until))
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate($perPage);
    }

    /**
     * Id's in dezelfde volgorde als de lijst, om in het grote venster te bladeren.
     *
     * @return list<int>
     */
    public function ids(Camera $camera, ?CarbonInterface $from = null, ?CarbonInterface $until = null): array
    {
        return CameraPhoto::query()
            ->where('camera_id', $camera->id)
            ->when($from !== null, fn ($query) => $query->where('created_at', '>=', $from))
            ->when($until !== null, fn ($query) => $query->where('created_at', '<=', $until))
            ->orderByDesc('created_at')->orderByDesc('id')
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }
}
