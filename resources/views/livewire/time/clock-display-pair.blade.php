<div class="wp-stack" wire:poll.5s>
    <div class="wp-page-head">
        <div class="wp-grow wp-stack-tight">
            <x-wp-page-head-title
                icon="screens"
                :title="__('time.clock_displays.title', ['name' => $point?->name])"
                :subtitle="__('time.clock_displays.subtitle')"
                help-page="time.clock_display"
            >
                @if ($point)
                    <x-slot:toolbar>
                        <x-wp-detail-nav
                            route-name="time.clock-displays.pair"
                            :current-id="$point->id"
                            :nav-label="__('time.clock_displays.nav_label')"
                            :first-id="$nav['firstId']"
                            :prev-id="$nav['prevId']"
                            :next-id="$nav['nextId']"
                            :last-id="$nav['lastId']"
                        />
                    </x-slot:toolbar>
                @endif
            </x-wp-page-head-title>
            <p>
                <a href="{{ route('time.clock-points.index') }}" class="btn btn--ghost btn--sm">
                    ← {{ __('time.clock_displays.back') }}
                </a>
            </p>
        </div>
    </div>

    @if (session('time_flash'))
        <div class="wp-flash wp-flash--success">{{ session('time_flash') }}</div>
    @endif

    {{-- Zonder gekoppeld scherm alleen Koppelen: instellingen zouden niets doen. --}}
    @if ($displayLinked)
    <x-wp-settings-section :title="__('screen.sense.title')">
        <p class="wp-muted">{{ __('screen.sense.hint') }}</p>
        <button type="button" @class(['btn', 'btn--sm', 'btn--primary' => $screen?->has_sense, 'btn--ghost' => ! $screen?->has_sense]) wire:click="toggleSense">
            {{ $screen?->has_sense ? __('screen.sense.on') : __('screen.sense.off') }}
        </button>
        @if ($screen?->has_sense && $screen->sensePoint)
            @include('partials.sense-display-locale', ['screen' => $screen])
            <livewire:screens.sense-card :screen-id="$screen->id" :readings-url="route('time.clock-displays.sense', $point)" :key="'sense-card-'.$screen->id" />
        @endif
    </x-wp-settings-section>

    {{-- Aan-uren van het scherm --}}
    <x-wp-settings-section :title="__('time.clock_displays.schedule.title')">
        <p class="wp-muted wp-text-sm">{{ __('time.clock_displays.schedule.hint') }}</p>
        @php
            $scheduleSlots = [];
            for ($h = 0; $h < 24; $h++) {
                $scheduleSlots[] = sprintf('%02d:00', $h);
                $scheduleSlots[] = sprintf('%02d:30', $h);
            }
            // Screensaver-tijden mogen enkel binnen de schermuren vallen;
            // over-middernacht (22:00–06:00) gelden beide dagdelen.
            $albumSlots = $scheduleSlots;
            if (filled($displayOnFrom) && filled($displayOnUntil)) {
                $overnight = $displayOnFrom > $displayOnUntil;
                $albumSlots = array_values(array_filter(
                    $scheduleSlots,
                    fn (string $s) => $overnight
                        ? ($s >= $displayOnFrom || $s <= $displayOnUntil)
                        : ($s >= $displayOnFrom && $s <= $displayOnUntil),
                ));
            }
        @endphp
        <div class="wp-cluster wp-cluster--wrap">
            <span class="wp-label">{{ __('time.clock_displays.schedule.block') }} :</span>
            <span class="wp-muted wp-text-sm">{{ __('time.clock_displays.schedule.from') }}</span>
            <select id="display-on-from" class="wp-input wp-input--auto" wire:model.live="displayOnFrom">
                <option value="">{{ __('time.clock_displays.schedule.always_on') }}</option>
                @foreach ($scheduleSlots as $slot)
                    <option value="{{ $slot }}">{{ $slot }}</option>
                @endforeach
            </select>
            <span class="wp-muted wp-text-sm">{{ __('time.clock_displays.schedule.until') }}</span>
            <select id="display-on-until" class="wp-input wp-input--auto" wire:model.live="displayOnUntil">
                <option value="">{{ __('time.clock_displays.schedule.always_on') }}</option>
                @foreach ($scheduleSlots as $slot)
                    <option value="{{ $slot }}">{{ $slot }}</option>
                @endforeach
            </select>
        </div>
        @error('displayOnFrom') <p class="wp-error">{{ $message }}</p> @enderror
        @error('displayOnUntil') <p class="wp-error">{{ $message }}</p> @enderror
        <div class="wp-cluster">
            <button type="button" class="btn btn--primary btn--sm" wire:click="saveSchedule">
                {{ __('time.clock_displays.schedule.save') }}
            </button>
        </div>
    </x-wp-settings-section>

    {{-- Geluid van het scherm: schakelaar bewaart meteen --}}
    <x-wp-settings-section :title="__('time.clock_displays.sound.title')">
        <label class="wp-switch wp-check--boxed">
            <input type="checkbox" wire:model.live="displaySoundEnabled">
            <span class="wp-switch__track" aria-hidden="true"></span>
            <span>
                {{ __('time.clock_displays.sound.label') }}
                <br><span class="wp-hint">{{ __('time.clock_displays.sound.hint') }}</span>
            </span>
        </label>
    </x-wp-settings-section>

    {{-- Rust-scherm tijdens de album-vensters: foto's, wijzerklok of niets --}}
    <x-wp-settings-section :title="__('time.clock_displays.album.title')">
        <p class="wp-muted wp-text-sm">{{ __('time.clock_displays.album.hint') }}</p>

        <div class="wp-cluster wp-cluster--wrap">
            <label class="wp-label" for="album-mode">{{ __('time.clock_displays.album.mode_label') }}</label>
            <select id="album-mode" class="wp-input wp-input--auto" wire:model.live="albumMode">
                <option value="none">{{ __('time.clock_displays.album.mode_none') }}</option>
                @if (config('screens.slideshow_ui') || $albumMode === 'photos')
                    <option value="photos">{{ __('time.clock_displays.album.mode_photos') }}</option>
                @else
                    <option value="photos" disabled>{{ __('time.clock_displays.album.mode_photos') }} ({{ __('time.clock_displays.album.mode_unavailable') }})</option>
                @endif
                <option value="clock">{{ __('time.clock_displays.album.mode_clock') }}</option>
                <option value="flipclock">{{ __('time.clock_displays.album.mode_flipclock') }}</option>
                <option value="sense">{{ __('time.clock_displays.album.mode_sense') }}</option>
                <option value="black">{{ __('time.clock_displays.album.mode_black') }}</option>
            </select>
        </div>
        @error('albumMode') <p class="wp-error">{{ $message }}</p> @enderror

        @if ($albumMode !== 'none')
        @foreach ([1 => 'album1', 2 => 'album2'] as $n => $p)
            <div class="wp-cluster wp-cluster--wrap">
                <span class="wp-label">{{ __('time.clock_displays.album.block') }} {{ $n }} :</span>
                <span class="wp-muted wp-text-sm">{{ __('time.clock_displays.album.from') }}</span>
                <select id="{{ $p }}-from" class="wp-input wp-input--auto" wire:model="{{ $p }}From">
                    <option value="">—</option>
                    @foreach ($albumSlots as $slot)
                        <option value="{{ $slot }}">{{ $slot }}</option>
                    @endforeach
                </select>
                <span class="wp-muted wp-text-sm">{{ __('time.clock_displays.album.until') }}</span>
                <select id="{{ $p }}-until" class="wp-input wp-input--auto" wire:model="{{ $p }}Until">
                    <option value="">—</option>
                    @foreach ($albumSlots as $slot)
                        <option value="{{ $slot }}">{{ $slot }}</option>
                    @endforeach
                </select>
            </div>
            @error($p.'From') <p class="wp-error">{{ $message }}</p> @enderror
            @error($p.'Until') <p class="wp-error">{{ $message }}</p> @enderror
        @endforeach
        <div class="wp-cluster wp-cluster--wrap">
            <span class="wp-label">{{ __('time.clock_displays.album.days_label') }}</span>
            @foreach (['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'] as $i => $dayKey)
                <label class="wp-muted wp-text-sm">
                    <input type="checkbox" wire:model="albumDays.{{ $i }}">
                    {{ __('time.clock_displays.album.days.'.$dayKey) }}
                </label>
            @endforeach
        </div>
        @endif
        <div class="wp-cluster">
            <button type="button" class="btn btn--primary btn--sm" wire:click="saveAlbumWindows">
                {{ __('time.clock_displays.album.save') }}
            </button>
        </div>

        @if ($albumMode === 'photos' && config('screens.slideshow_ui'))
        <div class="wp-cluster wp-cluster--wrap">
            <input
                wire:ignore
                type="file"
                id="albumPhotoInput"
                class="wp-file-input-native"
                accept="image/jpeg,image/png,image/webp,image/*"
                aria-label="{{ __('time.clock_displays.album.upload') }}"
                x-on:change="
                    const input = $event.target;
                    const file = input.files?.[0];
                    if (!file) { return; }
                    const crop = typeof window.wpCropImageFile === 'function'
                        ? window.wpCropImageFile(file, {
                            free: true,
                            maxEdge: 480,
                            title: @js(__('common.photo.crop_title')),
                            applyLabel: @js(__('common.photo.crop_apply')),
                            cancelLabel: @js(__('common.button.cancel')),
                          })
                        : Promise.resolve(file);
                    crop.then((cropped) => {
                        if (!cropped) { return null; }
                        if (typeof window.wpCompressImageFile !== 'function') { return cropped; }
                        return window.wpCompressImageFile(cropped, { maxDimension: 480, quality: 0.8 });
                    }).then((compressed) => {
                        if (!compressed) { return; }
                        const share = document.getElementById('album-global')?.checked === true;
                        return $wire.set('albumGlobal', share).then(() => {
                            $wire.upload('albumPhoto', compressed);
                        });
                    }).finally(() => { input.value = ''; });
                "
            >
            @if ($albumImages->count() >= \App\Models\ClockDisplayImage::MAX_PER_SCOPE)
                <button type="button" class="btn btn--primary btn--sm" disabled>
                    {{ __('time.clock_displays.album.max_reached') }}
                </button>
            @else
                <label for="albumPhotoInput" class="btn btn--primary btn--sm wp-file-input-trigger">
                    {{ __('time.clock_displays.album.upload') }}
                </label>
            @endif
            <label class="wp-muted wp-text-sm" for="album-global">
                <input id="album-global" type="checkbox" wire:model.live="albumGlobal">
                {{ __('time.clock_displays.album.all_points') }}
            </label>
        </div>
        @error('albumPhoto') <p class="wp-error">{{ $message }}</p> @enderror

        @if ($albumImages->isNotEmpty())
            <div class="wp-photo-grid">
                @foreach ($albumImages as $img)
                    <div class="wp-photo-thumb">
                        <img src="{{ $img->publicUrl() }}" alt="" loading="lazy">
                        @if ($img->clock_point_id === null)
                            <span class="wp-photo-thumb-tag">{{ __('time.clock_displays.album.all_points_badge') }}</span>
                        @endif
                        <button
                            type="button"
                            class="wp-photo-remove"
                            wire:click="deleteAlbumImage({{ $img->id }})"
                            aria-label="{{ __('common.button.delete') }}"
                        >✕</button>
                    </div>
                @endforeach
            </div>
        @endif
        @endif
    </x-wp-settings-section>

    @else
        <div class="wp-flash">{{ __('screen.code.first') }}</div>
    @endif

    {{-- Pairing-code + gekoppeld scherm --}}
    <x-wp-settings-section :title="__('time.clock_displays.code.title')">
        <p class="wp-muted wp-text-sm">{{ __('time.clock_displays.code.hint') }}</p>
        @if ($point?->hasLinkedDisplay())
            <div class="wp-flash wp-flash--danger">{{ __('time.clock_displays.code.replace_warning') }}</div>
        @endif
        @if ($pairingCode !== null)
            <p class="wp-display-code">{{ $pairingCode }}</p>
            <p class="wp-muted wp-text-sm">
                {{ __('time.clock_displays.code.valid_until', ['time' => $point?->display_pairing_expires_at?->format('H:i')]) }}
            </p>
        @elseif ($point?->display_pairing_code !== null && $point?->display_pairing_expires_at?->isFuture())
            <p class="wp-muted wp-text-sm">{{ __('time.clock_displays.code.open') }}</p>
        @endif
        <div class="wp-cluster">
            <button type="button" class="btn btn--primary btn--sm" wire:click="issueCode">
                {{ __('time.clock_displays.code.issue') }}
            </button>
            @if ($point?->hasLinkedDisplay())
                <button type="button" class="btn btn--surface btn--sm" wire:click="$set('confirmUnlink', true)">
                    {{ __('time.clock_displays.linked.unlink') }}
                </button>
            @endif
        </div>

        {{-- Gekoppeld scherm en camera: elk op één regel met serienummer, MAC en laatst gezien --}}
        @if ($point?->hasLinkedDisplay())
            @php
                $fmtMac = fn ($mac) => \App\Support\Ops\HardwareMac::formatForDisplay($mac) ?: '—';
            @endphp
            <div class="wp-settings-subblock wp-stack-tight">
                <p class="wp-issue-card-meta">
                    <strong>{{ __('time.clock_displays.linked.title') }}</strong>
                    ({{ __('time.clock_displays.linked.serial') }}: <strong>{{ $linkedInventory?->serial_number ?: '—' }}</strong>,
                    {{ __('time.clock_displays.linked.mac') }}: <strong>{{ $fmtMac($point->display_device_hint) }}</strong>),
                    {{ __('time.clock_displays.linked.last_seen') }}: <strong>{{ $point->display_last_seen_at?->diffForHumans() ?? __('time.clock_displays.linked.last_seen_never') }}</strong>
                </p>
                @if ($point->boxCamera?->isLinked())
                    <p class="wp-issue-card-meta">
                        <strong>{{ __('time.clock_displays.linked.camera_title') }}</strong>
                        ({{ __('time.clock_displays.linked.serial') }}: <strong>{{ $cameraSerial ?: '—' }}</strong>,
                        {{ __('time.clock_displays.linked.mac') }}: <strong>{{ $fmtMac($point->boxCamera->device_hint) }}</strong>),
                        {{ __('time.clock_displays.linked.last_seen') }}: <strong>{{ $point->boxCamera->last_seen_at?->diffForHumans() ?? __('time.clock_displays.linked.last_seen_never') }}</strong>
                    </p>
                    @can('replace', $point->boxCamera)
                        <div class="wp-cluster">
                            <button type="button" class="btn btn--surface btn--sm" wire:click="$set('confirmReplaceCamera', true)">
                                {{ __('time.clock_displays.linked.replace_camera') }}
                            </button>
                        </div>
                    @else
                        <p class="wp-issue-card-meta">{{ __('time.clock_displays.linked.replace_by_technician') }}</p>
                    @endcan
                @elseif ($point->boxCamera)
                    {{-- Camera vervangen: de oude is los, de nieuwe is nog niet ingeschreven. --}}
                    <p class="wp-issue-card-meta">
                        <strong>{{ __('time.clock_displays.linked.camera_title') }}</strong>:
                        {{ __('time.clock_displays.linked.camera_waiting') }}
                    </p>
                @endif
            </div>
        @endif

        @if ($pairHistory->isNotEmpty())
            <div class="wp-settings-subblock wp-stack-tight">
                <h3 class="wp-settings-subblock-title">{{ __('time.clock_displays.history.title') }}</h3>
                <p class="wp-muted wp-text-sm">{{ __('time.clock_displays.history.hint') }}</p>
                <div class="wp-clock-pair-history-wrap">
                    <table class="wp-clock-pair-history">
                        <thead>
                            <tr>
                                <th scope="col">{{ __('time.clock_displays.linked.serial') }}</th>
                                <th scope="col">{{ __('time.clock_displays.linked.mac') }}</th>
                                <th scope="col">{{ __('time.clock_displays.history.paired_at') }}</th>
                                <th scope="col">{{ __('time.clock_displays.history.status') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($pairHistory as $entry)
                                @php
                                    $serial = $historySerials[$entry->id] ?? null;
                                    $mac = \App\Support\Ops\HardwareMac::formatForDisplay($entry->device_hint);
                                    $isCurrent = $point?->hasLinkedDisplay()
                                        && $point->display_device_hint === $entry->device_hint
                                        && $loop->first;
                                @endphp
                                <tr @class(['wp-clock-pair-history__row--current' => $isCurrent])>
                                    <td>{{ $serial ?: '—' }}</td>
                                    <td>{{ $mac ?: '—' }}</td>
                                    <td>{{ $entry->confirmed_at?->format('d/m/Y H:i') ?? '—' }}</td>
                                    <td>
                                        @if ($isCurrent)
                                            <span class="wp-pill wp-pill--done">{{ __('time.clock_displays.history.current') }}</span>
                                        @else
                                            <span class="wp-muted">—</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
    </x-wp-settings-section>

    {{-- Camera in de doos: eigen blok, naast koppelcode --}}
    {{-- Foto's opvragen alleen voor de beheerder; medewerkers zien dit blok niet.
         Ook na loskoppelen, zolang er nog bewaarde foto's zijn. --}}
    @if ($point?->boxCamera?->showsBoxPhotos())
        @can('requestPhotos', $point->boxCamera)
            <livewire:cameras.box-photos :camera-id="$point->boxCamera->id" :key="'box-photos-'.$point->boxCamera->id" />
        @endcan
    @endif

    {{-- Pending claim --}}
    @if ($pendingClaim !== null)
        <div class="wp-card wp-card-pad wp-stack-tight">
            <div class="wp-cluster wp-cluster--wrap">
                <p class="wp-section-title">{{ __('time.clock_displays.pending.title') }}</p>
                <span class="wp-pill wp-pill--progress">{{ __('time.clock_displays.pending.waiting') }}</span>
            </div>
            <p class="wp-issue-card-meta">
                {{ __('time.clock_displays.pending.serial') }}:
                <strong>{{ $pendingInventory?->serial_number ?? $pendingClaim->device_hint }}</strong>
                @if ($pendingInventory?->serial_number && $pendingClaim->device_hint)
                    — {{ __('time.clock_displays.linked.mac') }} {{ \App\Support\Ops\HardwareMac::formatForDisplay($pendingClaim->device_hint) }}
                @endif
                @if ($pendingClaim->ip)
                    — IP {{ $pendingClaim->ip }}
                @endif
            </p>
            <p class="wp-issue-card-meta">
                {{ __('time.clock_displays.pending.expires', ['time' => $pendingClaim->expires_at?->diffForHumans()]) }}
            </p>
            <div class="wp-cluster">
                <button type="button" class="btn btn--primary btn--sm" wire:click="confirmClaim({{ $pendingClaim->id }})">
                    {{ __('time.clock_displays.pending.confirm') }}
                </button>
                <button type="button" class="btn btn--surface btn--sm" wire:click="denyClaim({{ $pendingClaim->id }})">
                    {{ __('time.clock_displays.pending.deny') }}
                </button>
            </div>
        </div>
    @endif

    {{-- Confirm modals --}}
    @if ($confirmUnlink)
        <x-wp-modal closeMethod="$set('confirmUnlink', false)" aria-labelledby="unlink-title">
            <div class="wp-card wp-card-pad wp-stack wp-modal-card">
                <div class="wp-modal-head">
                    <h2 id="unlink-title" class="wp-h2">{{ __('time.clock_displays.unlink_modal.title') }}</h2>
                    <x-wp-modal-close wire:click="$set('confirmUnlink', false)" />
                </div>
                <p class="wp-muted">{{ __('time.clock_displays.unlink_modal.body') }}</p>
                <div class="wp-cluster">
                    <button type="button" class="btn btn--surface" wire:click="$set('confirmUnlink', false)">{{ __('common.button.cancel') }}</button>
                    <button type="button" class="btn btn--primary" wire:click="unlink">{{ __('time.clock_displays.unlink_modal.confirm') }}</button>
                </div>
            </div>
        </x-wp-modal>
    @endif

    @if ($confirmReplaceCamera)
        <x-wp-modal closeMethod="$set('confirmReplaceCamera', false)" aria-labelledby="replace-camera-title">
            <div class="wp-card wp-card-pad wp-stack wp-modal-card">
                <div class="wp-modal-head">
                    <h2 id="replace-camera-title" class="wp-h2">{{ __('time.clock_displays.replace_camera_modal.title') }}</h2>
                    <x-wp-modal-close wire:click="$set('confirmReplaceCamera', false)" />
                </div>
                <p class="wp-muted">{{ __('time.clock_displays.replace_camera_modal.body') }}</p>
                <ol class="wp-muted wp-text-sm">
                    <li>{{ __('time.clock_displays.replace_camera_modal.step_unlink') }}</li>
                    <li>{{ __('time.clock_displays.replace_camera_modal.step_power') }}</li>
                    <li>{{ __('time.clock_displays.replace_camera_modal.step_status') }}</li>
                </ol>
                <div class="wp-cluster">
                    <button type="button" class="btn btn--surface" wire:click="$set('confirmReplaceCamera', false)">{{ __('common.button.cancel') }}</button>
                    <button type="button" class="btn btn--primary" wire:click="replaceCamera">{{ __('time.clock_displays.replace_camera_modal.confirm') }}</button>
                </div>
            </div>
        </x-wp-modal>
    @endif


</div>
