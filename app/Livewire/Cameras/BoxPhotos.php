<?php

declare(strict_types=1);

namespace App\Livewire\Cameras;

use App\Actions\Cameras\DeleteBoxCameraPhotosAction;
use App\Actions\Cameras\ListCameraPhotosAction;
use App\Actions\Cameras\RequestBoxCameraPhotosAction;
use App\Http\Requests\Cameras\RequestBoxCameraPhotosRequest;
use App\Models\Camera;
use App\Support\Tenancy;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Foto's van de camera in de doos van een klokscherm (bij een Clock Point of
 * een Unit). Alleen een beheerder vraagt ze op en bekijkt ze; beide komen in
 * de audit (zie de Actions).
 */
class BoxPhotos extends Component
{
    use WithPagination;

    public int $cameraId;

    public ?int $openPhotoId = null;

    // Gerichte opvraging: één dag, van-tot (lokale tijd). Leeg = alles op de kaart.
    public string $photoDate = '';

    public string $photoFrom = '';

    public string $photoUntil = '';

    public bool $confirmDelete = false;

    public function mount(int $cameraId): void
    {
        $this->cameraId = $cameraId;
        $this->authorize('update', $this->camera());
    }

    public function requestPhotos(RequestBoxCameraPhotosAction $request): void
    {
        $camera = $this->camera();
        $this->authorize('requestPhotos', $camera);
        $this->validate(RequestBoxCameraPhotosRequest::fieldRules());

        $from = $until = null;
        if ($this->photoDate !== '') {
            $tz = (string) config('app.timezone');
            $from = Carbon::createFromFormat('Y-m-d H:i', $this->photoDate.' '.$this->photoFrom, $tz);
            $until = Carbon::createFromFormat('Y-m-d H:i', $this->photoDate.' '.$this->photoUntil, $tz);
        }

        try {
            $request->handle($camera, (int) Tenancy::id(), auth()->id(), $from, $until);
        } catch (InvalidArgumentException $e) {
            $this->addError('photoUntil', __('camera.box.errors.'.$e->getMessage()));
        }
    }

    public function askDelete(): void
    {
        $this->authorize('requestPhotos', $this->camera());
        $this->confirmDelete = true;
    }

    public function closeDelete(): void
    {
        $this->confirmDelete = false;
    }

    public function deletePhotos(DeleteBoxCameraPhotosAction $delete): void
    {
        $camera = $this->camera();
        $this->authorize('requestPhotos', $camera);
        $delete->handle($camera, (int) Tenancy::id(), auth()->id());
        $this->confirmDelete = false;
        $this->openPhotoId = null;
        $this->resetPage();
    }

    public function openPhoto(int $photoId): void
    {
        $this->authorize('requestPhotos', $this->camera());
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

    private function camera(): Camera
    {
        return Camera::query()->findOrFail($this->cameraId);
    }
}
