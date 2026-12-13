{{-- Updates op afstand (OTA) voor prikklokken. Alleen superuser. Nieuwe versies wachten op goedkeuring. --}}
@php($tz = \App\Support\Ota\OtaSchedule::TZ)
<div class="wp-card wp-card-pad wp-stack">
    <div class="wp-cluster wp-cluster--wrap">
        <p class="wp-subhead wp-grow">{{ __('ops.ota.title') }}</p>
        @if ($stopped)
            <span class="wp-pill wp-pill--closed">{{ __('ops.ota.stopped_badge') }}</span>
            <button type="button" class="btn btn--surface btn--sm" wire:click="setStopped(false)"
                wire:confirm="{{ __('ops.ota.resume_confirm') }}">{{ __('ops.ota.resume_all') }}</button>
        @else
            <button type="button" class="btn btn--danger btn--sm" wire:click="setStopped(true)"
                wire:confirm="{{ __('ops.ota.stop_confirm') }}">{{ __('ops.ota.stop_all') }}</button>
        @endif
    </div>
    <p class="wp-text-sm">{{ __('ops.ota.steps') }}</p>
    <p class="wp-muted wp-text-sm">{{ __('ops.ota.hint', ['from' => config('ota.window.from'), 'until' => config('ota.window.until')]) }}</p>

    @if ($message)
        <div @class(['wp-flash', 'wp-flash--success' => $messageType !== 'error', 'wp-flash--danger' => $messageType === 'error'])>{{ $message }}</div>
    @endif

    {{-- 1. Versies: wacht op goedkeuring bovenaan, daarna de nieuwste goedgekeurde per variant. Oudere onder "Oude flashes". --}}
    @if ($releases->isEmpty() && $oldReleasesCount === 0)
        <p class="wp-muted">{{ __('ops.ota.no_releases') }}</p>
    @elseif ($releases->isNotEmpty())
        <p class="wp-label">{{ __('ops.ota.releases_title') }}</p>
        <div class="wp-list wp-list--entity-rows">
            @foreach ($releases as $release)
                @include('livewire.platform.partials.ota-release', ['release' => $release])
            @endforeach
        </div>
    @endif

    {{-- 2. Uitrollen: fase 1 testtoestellen, fase 2 klanten in groepjes --}}
    @if ($rollouts !== [])
        <p class="wp-label">{{ __('ops.ota.rollouts_title') }}</p>
        <div class="wp-list wp-list--entity-rows">
            @foreach ($rollouts as $row)
                @include('livewire.platform.partials.ota-rollout', ['row' => $row])
            @endforeach
        </div>
    @endif

    {{-- 2b. Oude flashes: oudere en afgewezen versies en vroegere uitrollen. Alles blijft bewaard, standaard dicht. --}}
    @if ($oldReleasesCount > 0 || $oldRollouts !== [])
        <details class="wp-stack" x-data="{ open: false }" x-bind:open="open" x-on:toggle="open = $el.open">
            <summary class="btn btn--ghost btn--sm">{{ __('ops.ota.old_title', ['count' => $oldReleasesCount]) }}</summary>
            <div class="wp-stack">
                <p class="wp-muted wp-text-sm">{{ __('ops.ota.old_hint') }}</p>
                @if ($oldReleases->isNotEmpty())
                    <div class="wp-list wp-list--entity-rows">
                        @foreach ($oldReleases as $release)
                            @include('livewire.platform.partials.ota-release', ['release' => $release])
                        @endforeach
                    </div>
                @endif
                @if ($oldRollouts !== [])
                    <p class="wp-label">{{ __('ops.ota.old_rollouts_title') }}</p>
                    <div class="wp-list wp-list--entity-rows">
                        @foreach ($oldRollouts as $row)
                            @include('livewire.platform.partials.ota-rollout', ['row' => $row])
                        @endforeach
                    </div>
                @endif
            </div>
        </details>
    @endif

    {{-- 3. Tellers; een klik toont de gefilterde lijst (zoeken, 25 per pagina). De volledige lijst alleen op vraag. --}}
    <p class="wp-label">{{ __('ops.ota.devices_title') }}</p>
    <div class="wp-cluster wp-cluster--wrap">
        @foreach (\App\Enums\OtaDeviceFilter::counters() as $counter)
            <button type="button" wire:click="showDevices('{{ $counter->value }}')"
                @class(['btn', 'btn--sm', 'btn--primary' => $filter === $counter, 'btn--surface' => $filter !== $counter])>
                {{ trans_choice('ops.ota.count.'.$counter->value, $counts[$counter->value], ['count' => $counts[$counter->value]]) }}
            </button>
        @endforeach
        <button type="button" wire:click="showDevices('all')"
            @class(['btn', 'btn--sm', 'btn--primary' => $filter === \App\Enums\OtaDeviceFilter::All, 'btn--ghost' => $filter !== \App\Enums\OtaDeviceFilter::All])>{{ __('ops.ota.show_all') }}</button>
    </div>

    @if ($devices !== null)
        <div class="wp-cluster wp-cluster--wrap">
            <div class="wp-grow">
                <label class="wp-label" for="ota-device-search">{{ __('ops.ota.search') }}</label>
                <input id="ota-device-search" type="search" class="wp-input" wire:model.live.debounce.300ms="deviceSearch"
                    placeholder="{{ __('ops.ota.search_placeholder') }}" autocomplete="off">
            </div>
            <button type="button" class="btn btn--ghost btn--sm" wire:click="hideDevices">{{ __('ops.ota.hide_list') }}</button>
        </div>
        @if ($devices->isEmpty())
            <p class="wp-muted">{{ __('ops.ota.no_devices') }}</p>
        @else
            <div class="wp-list wp-list--entity-rows">
                @foreach ($devices as $device)
                    @php($now = $updateNow[$device->id] ?? ['release' => null, 'reason' => 'not_capable'])
                    <div class="wp-list-row" wire:key="ota-device-{{ $device->id }}">
                        <div class="wp-grow wp-stack-tight">
                            <p class="wp-text-body"><strong>{{ $device->serial_number }}</strong> · {{ strtoupper((string) $device->ota_variant) }} · {{ $device->ota_slot ?? '—' }}
                                @if ($device->tenant) · {{ $device->tenant->name }} @endif
                                @if ($device->is_test_device) <span class="wp-pill wp-pill--progress">{{ __('ops.ota.test_device') }}</span> @endif</p>
                            <p class="wp-muted wp-text-sm">{{ __('ops.ota.device_versions', ['active' => $device->firmware_version ?? '—', 'previous' => $device->ota_previous_version ?? '—']) }}
                                @if ($now['state'] ?? null) · {{ __('ops.ota.state.'.$now['state']->value) }} @endif
                                · {{ $device->ota_window_from ? __('ops.ota.window_own', ['from' => $device->ota_window_from, 'until' => $device->ota_window_until]) : __('ops.ota.window_default') }}
                            </p>
                            @if (isset($offline[$device->id]))
                                <p class="wp-text-sm">{{ __('ops.ota.offline_waiting') }}</p>
                            @elseif (($nights[$device->id] ?? 0) > 0)
                                <p class="wp-text-sm">{{ trans_choice('ops.ota.nights_waiting', $nights[$device->id], ['count' => $nights[$device->id]]) }}</p>
                            @endif
                            @if ($now['result'] ?? null)
                                <p class="wp-muted wp-text-sm">{{ __('ops.ota.last_result', ['result' => $now['result'], 'ago' => $device->ota_last_result_at?->diffForHumans() ?? '—']) }}</p>
                            @endif
                            @if ($now['reason'] !== null)
                                <p class="wp-muted wp-text-sm">{{ __('ops.ota.now_blocked.'.$now['reason'], ['version' => $now['release']?->version ?? '—']) }}</p>
                            @endif
                        </div>
                        <div class="wp-cluster">
                            @if ($now['reason'] === null && $now['release'])
                                <button type="button" class="btn btn--primary btn--sm" wire:click="updateNow({{ $device->id }})"
                                    wire:confirm="{{ __('ops.ota.now_confirm', ['serial' => $device->serial_number, 'version' => $now['release']->version]) }}">{{ __('ops.ota.now_button', ['version' => $now['release']->version]) }}</button>
                            @endif
                            @if ($device->firmware_version && $device->ota_previous_version && $device->ota_rollback_requested_at === null)
                                <button type="button" class="btn btn--surface btn--sm" wire:click="rollback({{ $device->id }})"
                                    wire:confirm="{{ __('ops.ota.rollback_confirm') }}">{{ __('ops.ota.rollback') }}</button>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
            <div>{{ $devices->links() }}</div>
        @endif
    @endif

    {{-- 4. Onderaan dichtgeklapt: groepsgrootte, uploadsleutel en met de hand opladen (reserve). --}}
    @php($uploadErrors = $errors->hasAny(['firmware', 'manifest']))
    @php($settingsOpen = $uploadErrors || $errors->has('batch_size') || $newUploadKey !== null)
    <details class="wp-stack" x-data="{ open: @js($settingsOpen) }" x-bind:open="open" x-on:toggle="open = $el.open" @if ($settingsOpen) open @endif>
        <summary class="btn btn--ghost btn--sm">{{ __('ops.ota.settings_title') }}</summary>
        <div class="wp-stack">
            <form wire:submit="saveBatchSize" class="wp-cluster wp-cluster--wrap">
                <label class="wp-label" for="ota-batch">{{ __('ops.ota.batch_size', ['size' => $batchSize]) }}</label>
                <input id="ota-batch" type="number" min="1" max="50" class="wp-input wp-input--auto" wire:model="batch_size" placeholder="{{ $batchSize }}">
                <button type="submit" class="btn btn--ghost btn--sm">{{ __('common.button.save') }}</button>
                @error('batch_size') <p class="wp-error">{{ $message }}</p> @enderror
            </form>

            <div class="wp-stack-tight">
                <p class="wp-text-sm"><strong>{{ __('ops.ota.upload_key_title') }}</strong></p>
                <p class="wp-muted wp-text-sm">{{ __('ops.ota.upload_key_hint') }}</p>
                @forelse ($uploadKeys as $key)
                    <p class="wp-muted wp-text-sm">{{ __('ops.ota.upload_key_row', ['by' => $key->tokenable?->name ?? '—', 'date' => $key->created_at?->timezone($tz)->format('d/m/Y H:i'), 'used' => $key->last_used_at?->timezone($tz)->format('d/m/Y H:i') ?? '—']) }}</p>
                @empty
                    <p class="wp-muted wp-text-sm">{{ __('ops.ota.upload_key_none') }}</p>
                @endforelse
                @if ($newUploadKey)
                    <div class="wp-flash wp-flash--success wp-stack-tight">
                        <p class="wp-text-sm">{{ __('ops.ota.upload_key_once') }}</p>
                        <p class="wp-text-body"><code>{{ $newUploadKey }}</code></p>
                    </div>
                @endif
                <div class="wp-cluster wp-cluster--wrap">
                    <button type="button" class="btn btn--ghost btn--sm" wire:click="createUploadKey"
                        wire:confirm="{{ __('ops.ota.upload_key_confirm') }}">{{ __('ops.ota.upload_key_create') }}</button>
                    @if ($uploadKeys->isNotEmpty())
                        <button type="button" class="btn btn--danger btn--sm" wire:click="revokeUploadKeys"
                            wire:confirm="{{ __('ops.ota.upload_key_revoke_confirm') }}">{{ __('ops.ota.upload_key_revoke') }}</button>
                    @endif
                </div>
            </div>

            {{-- Met de hand opladen (reserve), standaard dicht; een fout op het formulier opent het blok. --}}
            <details class="wp-stack" x-data="{ open: @js($uploadErrors) }" x-bind:open="open" x-on:toggle="open = $el.open" @if ($uploadErrors) open @endif>
                <summary class="btn btn--ghost btn--sm">{{ __('ops.ota.upload_title') }}</summary>
                <form wire:submit="storeRelease" class="wp-stack">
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
            </details>
        </div>
    </details>
</div>
