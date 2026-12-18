<div class="wp-stack">
    <div class="wp-page-head">
        <div class="wp-grow wp-stack-tight">
            <x-wp-page-head-title
                icon="camera"
                :title="$name"
                help-page="cameras.index"
                :subtitle="__('camera.index.images_subtitle')"
            />
            <p>
                <a href="{{ route('cameras.index') }}" class="btn btn--ghost btn--sm">
                    ← {{ __('camera.index.back') }}
                </a>
            </p>
        </div>
    </div>

    @if ($camera->isBox())
        <livewire:cameras.box-photos :camera-id="$camera->id" :key="'box-photos-'.$camera->id" />
    @else
        <x-wp-settings-section :title="__('camera.photos.title')">
            @if ($photos->isEmpty())
                <p class="wp-muted">{{ __('camera.photos.empty') }}</p>
            @else
                <div class="wp-photo-grid wp-photo-grid--gallery">
                    @foreach ($photos as $photo)
                        <button type="button" class="wp-photo-thumb" wire:click="openPhoto({{ $photo->id }})" wire:key="camera-image-{{ $photo->id }}">
                            <img src="{{ route('cameras.photos.thumb', $photo) }}" alt="" loading="lazy">
                        </button>
                    @endforeach
                </div>
                @if ($photos->hasPages())
                    <nav class="wp-pagination__pages" aria-label="{{ __('camera.photos.title') }}">
                        <button type="button" class="wp-pagination__control" wire:click="previousPage" @disabled($photos->onFirstPage()) aria-label="{{ __('camera.photos.previous') }}">‹</button>
                        <button type="button" class="wp-pagination__control" wire:click="nextPage" @disabled(! $photos->hasMorePages()) aria-label="{{ __('camera.photos.next') }}">›</button>
                    </nav>
                @endif
            @endif
        </x-wp-settings-section>
    @endif

    @if ($openPhoto)
        <x-wp-modal closeMethod="closePhoto" aria-labelledby="camera-image-title">
            <div class="wp-card wp-card-pad wp-stack wp-modal-card wp-modal-card--wide">
                <div class="wp-modal-head">
                    <h2 id="camera-image-title" class="wp-h2">{{ $openPhoto->created_at?->timezone(config('app.timezone'))->format('d/m/Y H:i') }}</h2>
                    <x-wp-modal-close wire:click="closePhoto" />
                </div>
                <img src="{{ route('cameras.photos.show', $openPhoto) }}" alt="">
            </div>
        </x-wp-modal>
    @endif
</div>
