<?php

declare(strict_types=1);

namespace App\Livewire\Cameras;

use App\Actions\Cameras\DeleteBoxCameraPhotosAction;
use App\Actions\Cameras\ListBoxCameraPhotoHoursAction;
use App\Actions\Cameras\ListCameraPhotosAction;
use App\Actions\Cameras\SearchBoxCameraPhotosAction;
use App\Http\Requests\Cameras\SearchBoxCameraPhotosRequest;
use App\Models\Camera;
use App\Models\CameraPhoto;
use App\Support\Tenancy;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Foto's van de camera in de doos van een klokscherm (bij een Clock Point of
 * een Unit). Bekijken mag wie de beelden mag zien; wissen blijft voor de
 * beheerder. Opzoeken en bekijken komen in de audit (zie de Actions).
 */
class BoxPhotos extends Component
{
    use WithPagination;

    public int $cameraId;

    public ?int $openPhotoId = null;

    // Zoeken: één dag en eventueel één uur (lokale tijd). Leeg = alle bewaarde foto's.
    public string $photoDate = '';

    // Uur 0-23 als tekst; leeg = de hele dag.
    public string $photoHour = '';

    public string $photoFrom = '';

    public string $photoUntil = '';

    public bool $confirmDelete = false;

    // Toegepaste zoekperiode (Unix-tijd); pas na "Toon foto's" zichtbaar.
    public ?int $shownFrom = null;

    public ?int $shownUntil = null;

    public bool $shown = false;

    public function mount(int $cameraId): void
    {
        $this->cameraId = $cameraId;
        $this->authorize('viewPhotos', $this->camera());
    }

    /**
     * Andere dag gekozen: de hele dag, tot een uur gekozen wordt.
     */
    public function updatedPhotoDate(ListBoxCameraPhotoHoursAction $hours): void
    {
        $this->resetErrorBag();
        $this->photoHour = '';
        $list = $this->photoDate !== '' ? ($hours->handle($this->camera())[$this->photoDate] ?? []) : [];
        if ($list === []) {
            $this->photoDate = '';
            $this->photoFrom = '';
            $this->photoUntil = '';

            return;
        }
        $this->photoFrom = '00:00';
        $this->photoUntil = '23:59';
    }

    /**
     * Uur gekozen: alleen de foto's van dat uur; leeg = de hele dag.
     */
    public function updatedPhotoHour(): void
    {
        $this->resetErrorBag();
        if ($this->photoDate === '') {
            $this->photoHour = '';

            return;
        }
        if ($this->photoHour === '' || ! ctype_digit($this->photoHour) || (int) $this->photoHour > 23) {
            $this->photoHour = '';
            $this->photoFrom = '00:00';
            $this->photoUntil = '23:59';

            return;
        }
        $this->photoFrom = self::hourStart((int) $this->photoHour);
        $this->photoUntil = self::hourEnd((int) $this->photoHour);
    }

    public static function hourStart(int $hour): string
    {
        return sprintf('%02d:00', $hour);
    }

    // Einde van het uur; het laatste uur van de dag eindigt om 23:59.
    public static function hourEnd(int $hour): string
    {
        return $hour >= 23 ? '23:59' : sprintf('%02d:00', $hour + 1);
    }

    public function showPhotos(SearchBoxCameraPhotosAction $search): void
    {
        $camera = $this->camera();
        $this->authorize('viewPhotos', $camera);
        $this->validate(SearchBoxCameraPhotosRequest::fieldRules());

        $from = $until = null;
        if ($this->photoDate !== '') {
            $tz = (string) config('app.timezone');
            $from = Carbon::createFromFormat('Y-m-d H:i', $this->photoDate.' '.$this->photoFrom, $tz);
            $until = Carbon::createFromFormat('Y-m-d H:i', $this->photoDate.' '.$this->photoUntil, $tz);
        }

        try {
            $search->handle($camera, (int) Tenancy::id(), auth()->id(), $from, $until);
        } catch (InvalidArgumentException $e) {
            $this->addError('photoUntil', __('camera.box.errors.'.$e->getMessage()));

            return;
        }
        $this->shownFrom = $from?->getTimestamp();
        $this->shownUntil = $until?->getTimestamp();
        $this->shown = true;
        $this->openPhotoId = null;
        $this->resetPage();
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
        $this->authorize('viewPhotos', $this->camera());
        $this->openPhotoId = $photoId;
    }

    public function closePhoto(): void
    {
        $this->openPhotoId = null;
    }

    // Pijltjes in het grote venster: vorige = nieuwere foto, volgende = oudere.
    public function previousPhoto(ListCameraPhotosAction $list): void
    {
        $this->stepPhoto($list, -1);
    }

    public function nextPhoto(ListCameraPhotosAction $list): void
    {
        $this->stepPhoto($list, 1);
    }

    private function stepPhoto(ListCameraPhotosAction $list, int $step): void
    {
        $camera = $this->camera();
        $this->authorize('viewPhotos', $camera);
        if ($this->openPhotoId === null) {
            return;
        }
        $ids = $list->ids($camera, $this->shownFromAt(), $this->shownUntilAt());
        $index = array_search($this->openPhotoId, $ids, true);
        if ($index === false || ! isset($ids[$index + $step])) {
            return;
        }
        $this->openPhotoId = $ids[$index + $step];
    }

    private function shownFromAt(): ?Carbon
    {
        return $this->shownFrom !== null ? Carbon::createFromTimestamp($this->shownFrom, (string) config('app.timezone')) : null;
    }

    private function shownUntilAt(): ?Carbon
    {
        return $this->shownUntil !== null ? Carbon::createFromTimestamp($this->shownUntil, (string) config('app.timezone')) : null;
    }

    public function render(ListCameraPhotosAction $list, ListBoxCameraPhotoHoursAction $hours): \Illuminate\View\View
    {
        $camera = $this->camera();
        $canSee = auth()->user()?->can('viewPhotos', $camera) ?? false;
        $canDelete = auth()->user()?->can('requestPhotos', $camera) ?? false;
        $days = $canSee ? $hours->handle($camera) : [];
        $dayHours = $days[$this->photoDate] ?? [];
        $photos = $canSee && $this->shown
            ? $list->handle($camera, 48, $this->shownFromAt(), $this->shownUntilAt())
            : null;
        // Per dag (lokale tijd), nieuwste dag eerst; elke dag een rij foto's in de breedte.
        $tz = (string) config('app.timezone');
        $photoDays = $photos?->getCollection()
            ->groupBy(fn (CameraPhoto $photo): string => ($photo->takenAt() ?? $photo->created_at)->timezone($tz)->format('Y-m-d'))
            ->sortKeysDesc();
        $openPhoto = null;
        $openPosition = null;
        $openTotal = 0;
        if ($canSee && $this->openPhotoId !== null) {
            $openPhoto = $photos?->getCollection()->firstWhere('id', $this->openPhotoId)
                ?? CameraPhoto::query()->whereKey($this->openPhotoId)->where('camera_id', $camera->id)->first();
            $ids = $list->ids($camera, $this->shownFromAt(), $this->shownUntilAt());
            $found = array_search($this->openPhotoId, $ids, true);
            $openPosition = $found === false ? null : $found + 1;
            $openTotal = count($ids);
        }

        return view('livewire.cameras.box-photos', [
            'camera' => $camera,
            'canSee' => $canSee,
            'canDelete' => $canDelete,
            'days' => array_keys($days),
            'hourOptions' => $dayHours,
            'photos' => $photos,
            'photoDays' => $photoDays,
            'openPhoto' => $openPhoto,
            'openPosition' => $openPosition,
            'openTotal' => $openTotal,
        ]);
    }

    private function camera(): Camera
    {
        return Camera::query()->findOrFail($this->cameraId);
    }
}
