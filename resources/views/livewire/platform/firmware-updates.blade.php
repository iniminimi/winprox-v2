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

    {{-- 1. Versies: wacht op goedkeuring bovenaan, daarna de geschiedenis --}}
    @if ($releases->isEmpty())
        <p class="wp-muted">{{ __('ops.ota.no_releases') }}</p>
    @else
        <p class="wp-label">{{ __('ops.ota.releases_title') }}</p>
        <div class="wp-list wp-list--entity-rows">
            @foreach ($releases as $release)
                <div class="wp-list-row" wire:key="ota-release-{{ $release->id }}">
                    <div class="wp-grow wp-stack-tight">
                        <p class="wp-text-body"><strong>{{ $release->variant->label() }} {{ $release->version }}</strong>
                            <span class="wp-pill {{ $release->status->pillClass() }}">{{ __('ops.ota.release_status.'.$release->status->value) }}</span></p>
                        <p class="wp-muted wp-text-sm">{{ __('ops.ota.release_meta', ['size' => number_format($release->size / 1024, 0, ',', '.'), 'date' => $release->created_at?->timezone($tz)->format('d/m/Y H:i'), 'by' => $release->creator?->name ?? '—']) }}</p>
                        <p class="wp-text-sm"><strong>{{ __('ops.ota.changes') }}</strong><br>{!! nl2br(e($release->description ?: '—')) !!}</p>
                        <p class="wp-muted wp-text-sm">{{ __('ops.ota.release_evidence', ['evidence' => $release->test_evidence ?: '—']) }}</p>
                        @if ($release->reviewed_at)
                            <p class="wp-muted wp-text-sm">{{ __('ops.ota.reviewed_'.$release->status->value, ['date' => $release->reviewed_at->timezone($tz)->format('d/m/Y H:i'), 'by' => $release->reviewer?->name ?? '—']) }}</p>
                        @endif
                        @if ($release->rejected_reason)
                            <p class="wp-muted wp-text-sm">{{ __('ops.ota.rejected_reason', ['reason' => $release->rejected_reason]) }}</p>
                        @endif

                        @if ($reviewId === $release->id)
                            <div class="wp-card wp-card-pad wp-stack">
                                <fieldset class="wp-stack-tight">
                                    <legend class="wp-label">{{ __('ops.ota.approve_when') }}</legend>
                                    @foreach (\App\Enums\FirmwareRolloutMode::cases() as $option)
                                        <label class="wp-check">
                                            <input type="radio" name="ota-mode" value="{{ $option->value }}" wire:model.live="mode">
                                            <span>{{ __('ops.ota.mode.'.$option->value, ['from' => config('ota.window.from'), 'until' => config('ota.window.until')]) }}</span>
                                        </label>
                                    @endforeach
                                    @error('mode') <p class="wp-error">{{ $message }}</p> @enderror
                                </fieldset>
                                @if ($mode === \App\Enums\FirmwareRolloutMode::Scheduled->value)
                                    <div class="wp-cluster wp-cluster--wrap">
                                        <div>
                                            <label class="wp-label" for="ota-date">{{ __('ops.ota.approve_date') }}</label>
                                            <input id="ota-date" type="date" class="wp-input wp-input--auto" wire:model="date">
                                            @error('date') <p class="wp-error">{{ $message }}</p> @enderror
                                        </div>
                                        <div>
                                            <label class="wp-label" for="ota-time">{{ __('ops.ota.approve_time') }}</label>
                                            <input id="ota-time" type="time" class="wp-input wp-input--auto" wire:model="time">
                                            @error('time') <p class="wp-error">{{ $message }}</p> @enderror
                                        </div>
                                    </div>
                                @endif
                                <p class="wp-muted wp-text-sm">{{ __('ops.ota.approve_phases', ['size' => $batchSize]) }}</p>
                                <div class="wp-cluster wp-cluster--wrap">
                                    <button type="button" class="btn btn--primary btn--sm" wire:click="approve">{{ __('ops.ota.approve') }}</button>
                                    <button type="button" class="btn btn--ghost btn--sm" wire:click="closeReview">{{ __('common.button.cancel') }}</button>
                                </div>
                                <div class="wp-stack-tight">
                                    <label class="wp-label" for="ota-reason">{{ __('ops.ota.reject_reason') }}</label>
                                    <textarea id="ota-reason" rows="2" class="wp-input wp-textarea" wire:model="reason" maxlength="500"></textarea>
                                    @error('reason') <p class="wp-error">{{ $message }}</p> @enderror
                                    <div>
                                        <button type="button" class="btn btn--danger btn--sm" wire:click="reject">{{ __('ops.ota.reject') }}</button>
                                    </div>
                                </div>
                            </div>
                        @endif
                    </div>
                    @if ($release->isPending() && $reviewId !== $release->id)
                        <button type="button" class="btn btn--primary btn--sm" wire:click="openReview({{ $release->id }})">{{ __('ops.ota.review') }}</button>
                    @endif
                </div>
            @endforeach
        </div>
    @endif

    {{-- 2. Uitrollen: fase 1 testtoestellen, fase 2 klanten in groepjes --}}
    @if ($rollouts !== [])
        <p class="wp-label">{{ __('ops.ota.rollouts_title') }}</p>
        <div class="wp-list wp-list--entity-rows">
            @foreach ($rollouts as $row)
                @php($rollout = $row['rollout'])
                <div class="wp-list-row" wire:key="ota-rollout-{{ $rollout->id }}">
                    <div class="wp-grow wp-stack-tight">
                        <p class="wp-text-body"><strong>{{ $rollout->release?->variant->label() }} {{ $rollout->release?->version }}</strong>
                            <span @class(['wp-pill', 'wp-pill--progress' => $rollout->isActive(), 'wp-pill--closed' => ! $rollout->isActive()])>{{ __('ops.ota.rollout_status.'.$rollout->status->value) }}</span></p>
                        @if ($rollout->mode)
                            <p class="wp-muted wp-text-sm">{{ __('ops.ota.rollout_start.'.$rollout->mode->value, ['date' => $rollout->starts_at?->timezone($tz)->format('d/m/Y H:i')]) }}</p>
                            @if ($rollout->isActive())
                                @if ($rollout->phase === 1)
                                    <p class="wp-text-sm">{{ __('ops.ota.phase_test', ['ok' => $row['testsOk'], 'total' => $row['tests']]) }}</p>
                                @elseif ($rollout->next_batch_at)
                                    <p class="wp-text-sm">{{ __('ops.ota.phase_customers', ['batches' => $rollout->batches_released, 'size' => $rollout->batch_size, 'next' => $rollout->next_batch_at->timezone($tz)->format('d/m/Y H:i')]) }}</p>
                                @else
                                    <p class="wp-text-sm">{{ __('ops.ota.phase_all_offered', ['batches' => $rollout->batches_released]) }}</p>
                                @endif
                            @endif
                        @endif
                        <p class="wp-muted wp-text-sm">{{ __('ops.ota.rollout_counts', ['updated' => $row['updated'], 'waiting' => $row['waiting'], 'problems' => $row['problems'], 'offline' => $row['offline']]) }}</p>
                        @if ($rollout->stopped_reason)
                            <p class="wp-muted wp-text-sm">{{ __($rollout->stopped_by ? 'ops.ota.stopped_reason' : 'ops.ota.auto_stopped_reason', ['reason' => $rollout->stopped_reason]) }}</p>
                        @endif
                    </div>
                    @if ($rollout->isActive())
                        <button type="button" class="btn btn--surface btn--sm" wire:click="stopRollout({{ $rollout->id }})">{{ __('ops.ota.rollout_stop') }}</button>
                    @endif
                </div>
            @endforeach
        </div>
    @endif

    {{-- 3. Prikklokken met OTA-firmware: testtoestel, eigen tijdvenster, wacht al N nachten --}}
    <p class="wp-label">{{ __('ops.ota.devices_title') }}</p>
    @if ($devices->isEmpty())
        <p class="wp-muted">{{ __('ops.ota.no_devices') }}</p>
    @else
        <div class="wp-list wp-list--entity-rows">
            @foreach ($devices as $device)
                <div class="wp-list-row" wire:key="ota-device-{{ $device->id }}">
                    <div class="wp-grow wp-stack-tight">
                        <p class="wp-text-body"><strong>{{ $device->serial_number }}</strong> · {{ strtoupper((string) $device->ota_variant) }} · {{ $device->ota_slot ?? '—' }}
                            @if ($device->tenant) · {{ $device->tenant->name }} @endif
                            @if ($device->is_test_device) <span class="wp-pill wp-pill--progress">{{ __('ops.ota.test_device') }}</span> @endif</p>
                        <p class="wp-muted wp-text-sm">{{ __('ops.ota.device_versions', ['active' => $device->firmware_version ?? '—', 'previous' => $device->ota_previous_version ?? '—']) }}
                            @if ($device->ota_state) · {{ __('ops.ota.state.'.$device->ota_state->value) }} @endif
                        </p>
                        @if (($nights[$device->id] ?? 0) > 0)
                            <p class="wp-text-sm">{{ trans_choice('ops.ota.nights_waiting', $nights[$device->id], ['count' => $nights[$device->id]]) }}</p>
                        @endif
                        @if ($device->ota_last_result)
                            <p class="wp-muted wp-text-sm">{{ __('ops.ota.last_result', ['result' => $device->ota_last_result, 'ago' => $device->ota_last_result_at?->diffForHumans() ?? '—']) }}</p>
                        @endif
                        <label class="wp-check wp-text-sm">
                            <input type="checkbox" @checked($device->is_test_device) wire:click="toggleTestDevice({{ $device->id }})">
                            <span>{{ __('ops.ota.test_device_label') }}</span>
                        </label>
                        @if ($windowDeviceId === $device->id)
                            <div class="wp-cluster wp-cluster--wrap">
                                <div>
                                    <label class="wp-label" for="ota-win-from">{{ __('ops.ota.window_from') }}</label>
                                    <input id="ota-win-from" type="time" class="wp-input wp-input--auto" wire:model="window_from">
                                    @error('window_from') <p class="wp-error">{{ $message }}</p> @enderror
                                </div>
                                <div>
                                    <label class="wp-label" for="ota-win-until">{{ __('ops.ota.window_until') }}</label>
                                    <input id="ota-win-until" type="time" class="wp-input wp-input--auto" wire:model="window_until">
                                    @error('window_until') <p class="wp-error">{{ $message }}</p> @enderror
                                </div>
                            </div>
                            <p class="wp-muted wp-text-sm">{{ __('ops.ota.window_hint') }}</p>
                            <div class="wp-cluster">
                                <button type="button" class="btn btn--primary btn--sm" wire:click="saveWindow">{{ __('common.button.save') }}</button>
                                <button type="button" class="btn btn--ghost btn--sm" wire:click="cancelWindow">{{ __('common.button.cancel') }}</button>
                            </div>
                        @else
                            <p class="wp-muted wp-text-sm">
                                {{ $device->ota_window_from ? __('ops.ota.window_own', ['from' => $device->ota_window_from, 'until' => $device->ota_window_until]) : __('ops.ota.window_default') }}
                                · <button type="button" class="btn btn--ghost btn--sm" wire:click="editWindow({{ $device->id }})">{{ __('ops.ota.window_edit') }}</button>
                            </p>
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

    {{-- 4. Instellingen: groepsgrootte en uploadsleutel voor sign_release.py --upload --}}
    <p class="wp-label">{{ __('ops.ota.settings_title') }}</p>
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

    {{-- 5. Met de hand opladen (reserve), standaard dicht; een fout op het formulier opent het blok. --}}
    @php($uploadErrors = $errors->hasAny(['firmware', 'manifest']))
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
