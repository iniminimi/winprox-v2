<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

use App\Actions\PhotoAlbum\DeleteUnitAlbumPhotoAction;
use App\Actions\PhotoAlbum\LoadWorkerPhotoAlbumAction;
use App\Actions\PhotoAlbum\UploadUnitAlbumPhotoAction;
use App\Actions\PhotoAlbum\WorkerMayTakeUnitAlbumPhotoAction;
use App\Http\Requests\PhotoAlbum\UploadUnitAlbumPhotosRequest;
use App\Models\Unit;
use App\Models\Worker;

/**
 * Albumfoto's vanuit een portaal: na scan van een unit-QR (UnitPortal) of van
 * een Clock Point die aan een lokaal hangt (TimePortal). Eén formulier, één
 * upload-pad (UploadUnitAlbumPhotoAction); het portaal bepaalt unit en worker.
 */
trait ManagesPortalUnitAlbum
{
    /** @var array<int, \Livewire\Features\SupportFileUploads\TemporaryUploadedFile> */
    public array $albumPhotos = [];

    /** Het lokaal waarvan het album open mag; null = geen album in dit portaal. */
    abstract protected function portalAlbumUnit(): ?Unit;

    abstract protected function portalAlbumWorker(): ?Worker;

    public function saveAlbumPhotos(UploadUnitAlbumPhotoAction $upload): void
    {
        if ($this->inactiveReasonKey !== null || ! $this->workerMayUsePhotoAlbum()) {
            return;
        }

        $this->validate(
            UploadUnitAlbumPhotosRequest::portalRuleSet(),
            UploadUnitAlbumPhotosRequest::portalValidationMessages(),
        );

        $worker = $this->portalAlbumWorker();
        $unit = $this->portalAlbumUnit();
        if ($worker === null || $unit === null) {
            return;
        }

        $saved = 0;
        foreach ($this->albumPhotos as $file) {
            try {
                $upload->handle($unit, $file, (int) $this->tenantId, $worker);
                $saved++;
            } catch (\InvalidArgumentException $e) {
                $this->addError('albumPhotos', __($e->getMessage() === 'album_day_full'
                    ? 'portal.album.errors.day_full'
                    : 'portal.album.errors.not_allowed', ['max' => UploadUnitAlbumPhotoAction::maxPerDay()]));
                break;
            }
        }

        $this->albumPhotos = [];
        $this->dispatch('wp-clear-photo-previews');
        if ($saved > 0) {
            $this->portalFlash('portal.album.saved', ['count' => $saved]);
        }
    }

    public function removeAlbumPhoto(int $index): void
    {
        if (isset($this->albumPhotos[$index])) {
            array_splice($this->albumPhotos, $index, 1);
        }
    }

    public function deleteAlbumPhoto(int $photoId, DeleteUnitAlbumPhotoAction $delete): void
    {
        $worker = $this->portalAlbumWorker();
        if ($worker === null || ! $this->workerMayUsePhotoAlbum()) {
            return;
        }

        try {
            $delete->handleForWorker($photoId, (int) $this->tenantId, $worker);
        } catch (\InvalidArgumentException) {
            $this->addError('albumPhotos', __('portal.album.errors.not_allowed'));
        }
    }

    protected function workerMayUsePhotoAlbum(): bool
    {
        $worker = $this->portalAlbumWorker();
        $unit = $worker !== null ? $this->portalAlbumUnit() : null;
        if ($worker === null || $unit === null) {
            return false;
        }

        return app(WorkerMayTakeUnitAlbumPhotoAction::class)->handle($worker, $unit);
    }

    /** Leeg formulier en camera-inputs klaarzetten bij het openen van het album. */
    protected function prepareAlbumPhotoForm(): void
    {
        $this->albumPhotos = [];
        $this->resetErrorBag(['albumPhotos']);
        $this->dispatch('wp-prepare-photo-inputs');
    }

    /**
     * @return array{photos: \Illuminate\Support\Collection<int, \App\Models\UnitAlbumPhoto>, previewUrls: array<int, string>, count: int, max: int}|null
     */
    protected function portalPhotoAlbumView(): ?array
    {
        $worker = $this->portalAlbumWorker();
        $unit = $this->portalAlbumUnit();
        if ($worker === null || $unit === null || ! $this->workerMayUsePhotoAlbum()) {
            return null;
        }

        return app(LoadWorkerPhotoAlbumAction::class)->handle($worker, $unit);
    }
}
