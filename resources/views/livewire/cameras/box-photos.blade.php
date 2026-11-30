<div>
    <x-wp-settings-section :title="__('camera.box.title')">
        @if (! $canSee)
            <p class="wp-muted">{{ __('camera.box.admin_only') }}</p>
        @else
            <p class="wp-muted wp-text-sm">{{ __('camera.box.hint', ['days' => config('camera.box_retention_days')]) }}</p>
            {{-- Alleen dagen en uren waarin er foto's zijn; alles op één lijn. --}}
            <div class="wp-box-photo-filters">
                <label class="wp-field">
                    <span class="wp-label">{{ __('camera.box.date') }}</span>
                    <select class="wp-input" wire:model.live="photoDate">
                        <option value="">{{ __('camera.box.all_days') }}</option>
                        @foreach ($days as $day)
                            <option value="{{ $day }}">{{ \Illuminate\Support\Carbon::createFromFormat('Y-m-d', $day, config('app.timezone'))->translatedFormat('D d/m') }}</option>
                        @endforeach
                    </select>
                    @error('photoDate') <span class="wp-error">{{ $message }}</span> @enderror
                </label>
                @if ($photoDate !== '')
                    <label class="wp-field">
                        <span class="wp-label">{{ __('camera.box.from') }}</span>
                        <select class="wp-input" wire:model="photoFrom">
                            @foreach ($fromOptions as $hour)
                                <option value="{{ $hour }}">{{ $hour }}</option>
                            @endforeach
                        </select>
                        @error('photoFrom') <span class="wp-error">{{ $message }}</span> @enderror
                    </label>
                    <label class="wp-field">
                        <span class="wp-label">{{ __('camera.box.until') }}</span>
                        <select class="wp-input" wire:model="photoUntil">
                            @foreach ($untilOptions as $hour)
                                <option value="{{ $hour }}">{{ $hour }}</option>
                            @endforeach
                        </select>
                        @error('photoUntil') <span class="wp-error">{{ $message }}</span> @enderror
                    </label>
                @endif
                <button type="button" class="btn btn--primary" wire:click="showPhotos">{{ __('camera.box.request') }}</button>
                @if ($canDelete && $photos?->isNotEmpty())
                    <button type="button" class="btn btn--surface" wire:click="askDelete">{{ __('camera.box.delete') }}</button>
                @endif
            </div>
            <p class="wp-muted wp-text-sm">{{ __('camera.box.range_hint') }}</p>
            @if ($photos === null)
            @elseif ($photos->isEmpty())
                <p class="wp-muted">{{ __('camera.box.empty') }}</p>
            @else
                <div class="wp-photo-grid wp-photo-grid--gallery">
                    @foreach ($photos as $photo)
                        <x-wp-tooltip class="wp-tooltip--block" :text="($photo->takenAt() ?? $photo->created_at)?->timezone(config('app.timezone'))->format('d/m/Y H:i:s')">
                            <button type="button" class="wp-photo-thumb" wire:click="openPhoto({{ $photo->id }})" wire:key="box-photo-{{ $photo->id }}">
                                {{-- De sensor ligt op zijn zij: zelfde draai als bij de cameratest. --}}
                                <span class="wp-camera-upright">
                                    <img src="{{ route('cameras.photos.show', $photo) }}" alt="" loading="lazy" class="wp-camera-test-photo">
                                </span>
                            </button>
                        </x-wp-tooltip>
                    @endforeach
                </div>
                @if ($photos->hasPages())
                    <nav class="wp-pagination__pages" aria-label="{{ __('camera.box.title') }}">
                        <button type="button" class="wp-pagination__control" wire:click="previousPage" @disabled($photos->onFirstPage()) aria-label="{{ __('camera.photos.previous') }}">‹</button>
                        <button type="button" class="wp-pagination__control" wire:click="nextPage" @disabled(! $photos->hasMorePages()) aria-label="{{ __('camera.photos.next') }}">›</button>
                    </nav>
                @endif
            @endif
        @endif
    </x-wp-settings-section>

    @if ($openPhoto)
        <x-wp-modal closeMethod="closePhoto" aria-labelledby="box-photo-title">
            <div class="wp-card wp-card-pad wp-stack wp-modal-card wp-modal-card--photo">
                <div class="wp-modal-head">
                    <h2 id="box-photo-title" class="wp-h2">{{ ($openPhoto->takenAt() ?? $openPhoto->created_at)?->timezone(config('app.timezone'))->format('d/m/Y H:i:s') }}</h2>
                    <x-wp-modal-close wire:click="closePhoto" />
                </div>
                <div class="wp-camera-upright wp-camera-upright--large">
                    <img src="{{ route('cameras.photos.show', $openPhoto) }}" alt="" class="wp-camera-test-photo">
                </div>
            </div>
        </x-wp-modal>
    @endif

    @if ($confirmDelete)
        <x-wp-modal closeMethod="closeDelete" aria-labelledby="box-delete-title">
            <div class="wp-card wp-card-pad wp-stack wp-modal-card">
                <div class="wp-modal-head">
                    <h2 id="box-delete-title" class="wp-h2">{{ __('camera.box.delete') }}</h2>
                    <x-wp-modal-close wire:click="closeDelete" />
                </div>
                <p class="wp-muted">{{ __('camera.box.delete_body') }}</p>
                <div class="wp-cluster">
                    <button type="button" class="btn btn--surface" wire:click="closeDelete">{{ __('common.button.cancel') }}</button>
                    <button type="button" class="btn btn--primary" wire:click="deletePhotos">{{ __('camera.box.delete') }}</button>
                </div>
            </div>
        </x-wp-modal>
    @endif
</div>
