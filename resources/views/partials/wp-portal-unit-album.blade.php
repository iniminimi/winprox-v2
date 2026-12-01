{{-- Albumfoto's: formulier + eigen foto's van vandaag. Gedeeld door unit-QR en Clock Point. Verwacht $photoAlbum. --}}
<form class="wp-card wp-card-pad wp-stack" @submit.prevent="await window.wpAwaitPhotoUploads($el); $wire.saveAlbumPhotos()">
    <p class="wp-hint">{{ __('portal.album.counter', ['count' => $photoAlbum['count'], 'max' => $photoAlbum['max']]) }}</p>
    @if ($photoAlbum['count'] < $photoAlbum['max'])
        @include('partials.wp-issue-photo-upload', [
            'model' => 'albumPhotos',
            'removeMethod' => 'removeAlbumPhoto',
            'preferCamera' => true,
            'max' => min(8, $photoAlbum['max'] - $photoAlbum['count']),
            'maxDimension' => 1000,
            'photoAltKey' => 'portal.album.add',
            'hintKey' => 'portal.album.hint',
        ])
        <button type="submit" class="btn btn--primary">{{ __('portal.album.save') }}</button>
    @else
        <p class="wp-muted">{{ __('portal.album.errors.day_full', ['max' => $photoAlbum['max']]) }}</p>
    @endif
    @error('albumPhotos') <p class="wp-error">{{ $message }}</p> @enderror
    @error('albumPhotos.*') <p class="wp-error">{{ $message }}</p> @enderror
</form>
@if ($photoAlbum['previewUrls'] !== [])
    <div class="wp-card wp-card-pad wp-stack">
        <p class="wp-section-title">{{ __('portal.album.own_today') }}</p>
        <div class="wp-photo-gallery" x-data="{ lightboxSrc: null }" @keydown.escape.window="lightboxSrc = null">
            <div class="wp-photo-grid wp-photo-grid--gallery">
                @foreach ($photoAlbum['previewUrls'] as $albumPhotoId => $albumPhotoUrl)
                    <div class="wp-photo-thumb" wire:key="portal-album-photo-{{ $albumPhotoId }}">
                        <button type="button" @click="lightboxSrc = @js($albumPhotoUrl)" aria-label="{{ __('issues.show.photo_enlarge') }}">
                            <img src="{{ $albumPhotoUrl }}" alt="" width="80" height="80" loading="lazy">
                        </button>
                        <button type="button" class="wp-photo-remove" @click.stop wire:click="deleteAlbumPhoto({{ $albumPhotoId }})" wire:confirm="{{ __('portal.album.delete_confirm') }}" aria-label="{{ __('portal.album.delete') }}">×</button>
                    </div>
                @endforeach
            </div>
            <div class="wp-photo-lightbox" x-show="lightboxSrc" x-cloak x-transition.opacity role="dialog" aria-modal="true" @click="lightboxSrc = null">
                <img :src="lightboxSrc" alt="" @click.stop>
            </div>
        </div>
    </div>
@endif
