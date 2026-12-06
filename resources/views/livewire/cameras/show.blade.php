<div class="wp-stack">
    <div class="wp-page-head">
        <div class="wp-grow wp-stack-tight">
            <x-wp-page-head-title
                :title="__('camera.title', ['name' => $unit->localizedName()])"
                :subtitle="__('camera.box_page.subtitle')"
                help-page="cameras.show"
            />
            <p>
                <a href="{{ route('locations.show', ['location' => $unit->location_id, 'unit_id' => $unit->id]) }}" class="btn btn--ghost btn--sm">
                    ← {{ __('camera.back') }}
                </a>
            </p>
        </div>
    </div>

    @if (session('camera_flash'))
        <div class="wp-flash wp-flash--success">{{ session('camera_flash') }}</div>
    @endif

    @unless ($legacy)
        {{-- Camera in de doos van het klokscherm: koppelt zich via dat scherm. --}}
        @if (! $cameraAtClock && $camera->isBox() && $camera->isLinked())
            <x-wp-settings-section :title="__('camera.linked.title')">
                <p class="wp-muted">{{ __('camera.box_page.camera_id') }}: <strong>{{ $camera->shortId() }}</strong></p>
                <p class="wp-muted">
                    {{ __('camera.linked.paired_at') }}: {{ $camera->paired_at?->timezone(config('app.timezone'))->format('d/m/Y H:i') }}
                </p>
                <p class="wp-muted">
                    {{ __('camera.linked.last_seen') }}: {{ $camera->last_seen_at?->timezone(config('app.timezone'))->format('d/m/Y H:i') ?? '—' }}
                </p>
                @can('unlink', $camera)
                    <div class="wp-cluster">
                        <button type="button" class="btn btn--surface btn--sm" wire:click="$set('confirmUnlink', true)">
                            {{ __('camera.linked.unlink') }}
                        </button>
                    </div>
                @else
                    <p class="wp-muted">{{ __('camera.linked.replace_by_technician') }}</p>
                @endcan
            </x-wp-settings-section>
            <livewire:cameras.box-photos :camera-id="$camera->id" :key="'box-photos-'.$camera->id" />
        @else
            <x-wp-settings-section :title="__('camera.code.title')">
                <p class="wp-muted">{{ __('camera.box_page.pair_hint') }}</p>
                <div class="wp-cluster">
                    <a href="{{ route('screens.pair', $unit) }}" class="btn btn--primary btn--sm">{{ __('camera.box_page.to_screen') }}</a>
                </div>
            </x-wp-settings-section>
            {{-- Losgekoppeld: de bewaarde foto's blijven zichtbaar. --}}
            @if (! $cameraAtClock && $camera->showsBoxPhotos())
                <livewire:cameras.box-photos :camera-id="$camera->id" :key="'box-photos-'.$camera->id" />
            @endif
        @endif
    @else
        {{-- Nog op de oude manier gekoppeld (code over USB): alleen loskoppelen;
             daarna koppelt het klokscherm de camera opnieuw. --}}
        <x-wp-settings-section :title="__('camera.linked.title')">
            <p class="wp-muted">{{ __('camera.box_page.legacy_hint') }}</p>
            <p class="wp-muted">
                {{ __('camera.linked.paired_at') }}: {{ $camera->paired_at?->timezone(config('app.timezone'))->format('d/m/Y H:i') }}
            </p>
            <div class="wp-cluster">
                <button type="button" class="btn btn--primary btn--sm" wire:click="$set('confirmUnlink', true)">
                    {{ __('camera.linked.unlink') }}
                </button>
            </div>
        </x-wp-settings-section>
    @endunless

    @if ($confirmUnlink)
        <x-wp-modal closeMethod="closeUnlink" aria-labelledby="camera-unlink-title">
            <div class="wp-card wp-card-pad wp-stack wp-modal-card">
                <div class="wp-modal-head">
                    <h2 id="camera-unlink-title" class="wp-h2">{{ __('camera.unlink_modal.title') }}</h2>
                    <x-wp-modal-close wire:click="closeUnlink" />
                </div>
                <p class="wp-muted">{{ __('camera.unlink_modal.body') }}</p>
                <div class="wp-cluster">
                    <button type="button" class="btn btn--surface" wire:click="closeUnlink">{{ __('common.button.cancel') }}</button>
                    <button type="button" class="btn btn--primary" wire:click="unlink">{{ __('camera.unlink_modal.confirm') }}</button>
                </div>
            </div>
        </x-wp-modal>
    @endif

</div>
