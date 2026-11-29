<?php

declare(strict_types=1);

namespace App\Livewire\Cameras;

use App\Actions\Cameras\ListCameraPhotosAction;
use App\Actions\Cameras\RequestBoxCameraPhotosAction;
use App\Models\Camera;
use App\Models\ClockPoint;
use App\Support\Tenancy;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Foto's van de camera in de doos van een klokscherm. Alleen een beheerder
 * vraagt ze op en bekijkt ze; beide komen in de audit (zie de Actions).
 */
class BoxPhotos extends Component
{
    use WithPagination;

    public int $clockPointId;

    public ?int $openPhotoId = null;

    public function mount(int $clockPointId): void
    {
        $this->clockPointId = $clockPointId;
        $this->authorize('update', $this->point());
    }

    public function requestPhotos(RequestBoxCameraPhotosAction $request): void
    {
        $camera = $this->camera();
        $this->authorize('requestPhotos', $camera);
        $request->handle($camera, (int) Tenancy::id(), auth()->id());
    }

    public function openPhoto(int $photoId): void
    {
        $camera = $this->camera();
        $this->authorize('requestPhotos', $camera);
        $this->openPhotoId = $photoId;
    }

    public function closePhoto(): void
    {
        $this->openPhotoId = null;
    }

    public function render(ListCameraPhotosAction $list): \Illuminate\View\View
    {
        $camera = $this->camera();
        $canSee = auth()->user()?->can('requestPhotos', $camera) ?? false;
        $photos = $canSee ? $list->handle($camera) : null;

        return view('livewire.cameras.box-photos', [
            'camera' => $camera,
            'canSee' => $canSee,
            'photos' => $photos,
            'openPhoto' => $canSee && $this->openPhotoId !== null
                ? $photos?->getCollection()->firstWhere('id', $this->openPhotoId)
                : null,
        ]);
    }

    private function point(): ClockPoint
    {
        return ClockPoint::query()->findOrFail($this->clockPointId);
    }

    private function camera(): Camera
    {
        $camera = $this->point()->boxCamera;
        abort_if($camera === null, 404);

        return $camera;
    }
}
