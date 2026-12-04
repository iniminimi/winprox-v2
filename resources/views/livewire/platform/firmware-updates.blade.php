{{-- Updates op afstand (OTA) voor prikklokken. Alleen superuser. --}}
<div class="wp-card wp-card-pad wp-stack">
    <div class="wp-cluster wp-cluster--wrap">
        <p class="wp-subhead wp-grow">{{ __('ops.ota.title') }}</p>
        @if ($stopped)
            <span class="wp-pill">{{ __('ops.ota.stopped_badge') }}</span>
            <button type="button" class="btn btn--surface btn--sm" wire:click="setStopped(false)"
                wire:confirm="{{ __('ops.ota.resume_confirm') }}">{{ __('ops.ota.resume_all') }}</button>
        @else
            <button type="button" class="btn btn--danger btn--sm" wire:click="setStopped(true)"
                wire:confirm="{{ __('ops.ota.stop_confirm') }}">{{ __('ops.ota.stop_all') }}</button>
        @endif
    </div>
    <p class="wp-muted wp-text-sm">{{ __('ops.ota.hint', ['from' => config('ota.window.from'), 'until' => config('ota.window.until')]) }}</p>

    @if ($message)
        <div @class(['wp-flash', 'wp-flash--success' => $messageType !== 'error', 'wp-flash--danger' => $messageType === 'error'])>{{ $message }}</div>
    @endif

    {{-- 1. Ondertekende versie opladen: de twee bestanden uit flash/<variant>/upload/<variant>-<versie> (scripts/sign_release.py) --}}
    <form wire:submit="storeRelease" class="wp-stack">
        <p class="wp-label">{{ __('ops.ota.upload_title') }}</p>
        <p class="wp-muted wp-text-sm">{{ __('ops.ota.upload_hint') }}</p>
        <div class="wp-cluster wp-cluster--wrap">
            <div class="wp-grow">
                <label class="wp-label" for="ota-firmware">{{ __('ops.ota.firmware_file') }}</label>
                <input id="ota-firmware" type="file" class="wp-input" accept=".bin" wire:model="firmware">
                @error('firmware') <p class="wp-error">{{ $message }}</p> @enderror
            </div>
            <div class="wp-grow">
                <label class="wp-label" for="ota-manifest">{{ __('ops.ota.manifest_file') }}</label>
                <input id="ota-manifest" type="file" class="wp-input" accept=".json" wire:model="manifest">
                @error('manifest') <p class="wp-error">{{ $message }}</p> @enderror
            </div>
        </div>
        <div>
            <button type="submit" class="btn btn--primary btn--sm" wire:loading.attr="disabled" wire:target="firmware,manifest,storeRelease">{{ __('ops.ota.upload') }}</button>
        </div>
        <p class="wp-muted wp-text-sm" wire:loading wire:target="firmware,manifest,storeRelease">{{ __('ops.ota.uploading') }}</p>
    </form>

    @if ($releases->isNotEmpty())
        <p class="wp-label">{{ __('ops.ota.releases_title') }}</p>
        <div class="wp-list wp-list--entity-rows">
            @foreach ($releases as $release)
                <div class="wp-list-row">
                    <div class="wp-grow wp-stack-tight">
                        <p class="wp-text-body"><strong>{{ $release->variant->label() }} {{ $release->version }}</strong></p>
                        <p class="wp-muted wp-text-sm">{{ __('ops.ota.release_meta', ['size' => number_format($release->size / 1024, 0, ',', '.'), 'date' => $release->created_at?->format('d/m/Y H:i'), 'by' => $release->creator?->name ?? '—']) }}</p>
                        <p class="wp-muted wp-text-sm">{{ __('ops.ota.release_evidence', ['evidence' => $release->test_evidence ?: '—']) }}</p>
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    {{-- 2. Uitrol naar een groepje prikklokken --}}
    @if ($releases->isNotEmpty() && $devices->isNotEmpty())
        <form wire:submit="startRollout" class="wp-stack">
            <p class="wp-label">{{ __('ops.ota.rollout_title') }}</p>
            <div>
                <label class="wp-label" for="ota-release">{{ __('ops.ota.release') }}</label>
                <select id="ota-release" class="wp-input wp-input--auto" wire:model="release_id">
                    <option value="">—</option>
                    @foreach ($releases as $release)
                        <option value="{{ $release->id }}">{{ $release->variant->label() }} {{ $release->version }}</option>
                    @endforeach
                </select>
                @error('release_id') <p class="wp-error">{{ $message }}</p> @enderror
            </div>
            <div class="wp-stack-tight">
                @foreach ($devices as $device)
                    <label class="wp-text-sm">
                        <input type="checkbox" value="{{ $device->id }}" wire:model="device_ids">
                        {{ $device->serial_number }} · {{ strtoupper((string) $device->ota_variant) }} · {{ $device->firmware_version ?? '—' }}
                        @if ($device->tenant) · {{ $device->tenant->name }} @endif
                    </label>
                @endforeach
                @error('device_ids') <p class="wp-error">{{ $message }}</p> @enderror
            </div>
            <div>
                <button type="submit" class="btn btn--primary btn--sm" wire:confirm="{{ __('ops.ota.rollout_confirm') }}">{{ __('ops.ota.rollout_start') }}</button>
            </div>
        </form>
    @endif

    @if ($rollouts !== [])
        <div class="wp-list wp-list--entity-rows">
            @foreach ($rollouts as $row)
                <div class="wp-list-row">
                    <div class="wp-grow wp-stack-tight">
                        <p class="wp-text-body"><strong>{{ $row['rollout']->release?->variant->label() }} {{ $row['rollout']->release?->version }}</strong>
                            <span class="wp-pill">{{ __('ops.ota.rollout_status.'.$row['rollout']->status->value) }}</span></p>
                        <p class="wp-muted wp-text-sm">{{ __('ops.ota.rollout_counts', ['updated' => $row['updated'], 'waiting' => $row['waiting'], 'problems' => $row['problems'], 'offline' => $row['offline']]) }}</p>
                        @if ($row['rollout']->stopped_reason)
                            <p class="wp-muted wp-text-sm">{{ __('ops.ota.stopped_reason', ['reason' => $row['rollout']->stopped_reason]) }}</p>
                        @endif
                    </div>
                    @if ($row['rollout']->isActive())
                        <button type="button" class="btn btn--surface btn--sm" wire:click="stopRollout({{ $row['rollout']->id }})">{{ __('ops.ota.rollout_stop') }}</button>
                    @endif
                </div>
            @endforeach
        </div>
    @endif

    {{-- 3. Prikklokken met OTA-firmware --}}
    @if ($devices->isEmpty())
        <p class="wp-muted">{{ __('ops.ota.no_devices') }}</p>
    @else
        <div class="wp-list wp-list--entity-rows">
            @foreach ($devices as $device)
                <div class="wp-list-row">
                    <div class="wp-grow wp-stack-tight">
                        <p class="wp-text-body"><strong>{{ $device->serial_number }}</strong> · {{ strtoupper((string) $device->ota_variant) }} · {{ $device->ota_slot ?? '—' }}</p>
                        <p class="wp-muted wp-text-sm">{{ __('ops.ota.device_versions', ['active' => $device->firmware_version ?? '—', 'previous' => $device->ota_previous_version ?? '—']) }}
                            @if ($device->ota_state) · {{ __('ops.ota.state.'.$device->ota_state->value) }} @endif
                        </p>
                        @if ($device->ota_last_result)
                            <p class="wp-muted wp-text-sm">{{ __('ops.ota.last_result', ['result' => $device->ota_last_result, 'ago' => $device->ota_last_result_at?->diffForHumans() ?? '—']) }}</p>
                        @endif
                    </div>
                    @if ($device->firmware_version && $device->ota_previous_version && $device->ota_rollback_requested_at === null)
                        <button type="button" class="btn btn--surface btn--sm" wire:click="rollback({{ $device->id }})"
                            wire:confirm="{{ __('ops.ota.rollback_confirm') }}">{{ __('ops.ota.rollback') }}</button>
                    @endif
                </div>
            @endforeach
        </div>
    @endif
</div>
