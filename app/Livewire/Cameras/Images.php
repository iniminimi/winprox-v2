<?php

declare(strict_types=1);

namespace App\Livewire\Cameras;

use App\Models\Camera;
use App\Models\CameraPhoto;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('components.layouts.app')]
#[Title('WinProx')]
class Images extends Component
{
    use WithPagination;

    public int $cameraId;

    public ?int $openPhotoId = null;

    public function mount(Camera $camera): void
    {
        $this->authorize('viewPhotos', $camera);
        $this->cameraId = (int) $camera->id;
    }

    public function openPhoto(int $photoId): void
    {
        $photo = CameraPhoto::query()->whereKey($photoId)->first();
        if ($photo === null || (int) $photo->camera_id !== $this->cameraId) {
            return;
        }

        $this->authorize('view', $photo);
        $this->openPhotoId = $photo->id;
    }

    public function closePhoto(): void
    {
        $this->openPhotoId = null;
    }

    public function render(): View
    {
        $camera = Camera::query()
            ->with(['unit.location', 'unit.translations', 'clockPoint.location'])
            ->findOrFail($this->cameraId);
        $this->authorize('viewPhotos', $camera);

        $photos = $camera->isBox()
            ? null
            : CameraPhoto::query()->where('camera_id', $camera->id)->orderByDesc('id')->paginate(24);

        return view('livewire.cameras.images', [
            'camera' => $camera,
            'name' => $camera->clock_point_id !== null
                ? (string) ($camera->clockPoint?->name ?: '—')
                : (string) ($camera->unit?->localizedName() ?: '—'),
            'photos' => $photos,
            'openPhoto' => $this->currentPhoto($photos),
        ]);
    }

    /**
     * @param  LengthAwarePaginator<int, CameraPhoto>|null  $photos
     */
    private function currentPhoto(?LengthAwarePaginator $photos): ?CameraPhoto
    {
        if ($this->openPhotoId === null || $photos === null) {
            return null;
        }

        return $photos->getCollection()->firstWhere('id', $this->openPhotoId)
            ?? CameraPhoto::query()->whereKey($this->openPhotoId)->where('camera_id', $this->cameraId)->first();
    }
}
