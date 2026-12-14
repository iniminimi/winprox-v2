<div class="wp-stack" x-data="wpUsbFlash()">
    <x-wp-page-head-title
        icon="document"
        :title="__('ops.devices.title')"
        help-page="platform.devices"
        :subtitle="__('ops.devices.subtitle')"
    />

    @if ($flashMessage)
        <div @class([
            'wp-flash',
            'wp-flash--success' => $flashType !== 'error',
            'wp-flash--danger' => $flashType === 'error',
        ])>{{ $flashMessage }}</div>
    @endif

    <div class="wp-card wp-card-pad wp-stack">
        <p class="wp-subhead">{{ __('ops.portal.qr_title') }}</p>
        <p class="wp-muted">{{ __('ops.portal.qr_hint') }}</p>
        <div class="wp-cluster wp-cluster--wrap">
            <div class="wp-ops-qr" aria-hidden="true">{!! $opsQrSvg !!}</div>
            <div class="wp-stack-tight wp-grow">
                <p class="wp-text-body"><code>{{ $opsPortalUrl }}</code></p>
                <p class="wp-muted wp-text-sm">{{ __('ops.portal.qr_phone') }}</p>
            </div>
        </div>
    </div>

    {{-- Schijfruimte van de camerafoto's per organisatie (de server heeft beperkte ruimte). --}}
    <div class="wp-card wp-card-pad wp-stack">
        <p class="wp-subhead">{{ __('ops.devices.photo_usage_title') }}</p>
        @if ($photoUsage === [])
            <p class="wp-muted">{{ __('ops.devices.photo_usage_empty') }}</p>
        @else
            <div class="wp-list wp-list--entity-rows">
                @foreach ($photoUsage as $usage)
                    <div class="wp-list-row">
                        <p class="wp-grow wp-text-body"><strong>{{ $usage['tenant'] }}</strong></p>
                        <p class="wp-muted">{{ __('ops.devices.photo_usage_row', ['photos' => number_format($usage['photos'], 0, ',', '.'), 'size' => number_format($usage['bytes'] / 1048576, 1, ',', '.')]) }}</p>
                    </div>
                @endforeach
            </div>
            <p class="wp-muted wp-text-sm">{{ __('ops.devices.photo_usage_total', ['size' => number_format(array_sum(array_column($photoUsage, 'bytes')) / 1048576, 1, ',', '.')]) }}</p>
        @endif
        {{-- De regels uit de camera (reeks, pauze, wachtrij) en config/camera.php (bewaartermijn, maximum); opruimen: winprox:camera-photos-prune, elk uur. --}}
        <p class="wp-label">{{ __('ops.devices.photo_usage_rules_title') }}</p>
        <ul class="wp-list-plain wp-stack-tight wp-muted wp-text-sm">
            <li>{{ __('ops.devices.photo_usage_rule_series') }}</li>
            <li>{{ __('ops.devices.photo_usage_rule_pause') }}</li>
            <li>{{ __('ops.devices.photo_usage_rule_offline') }}</li>
            <li>{{ __('ops.devices.photo_usage_rule_keep', ['days' => max(1, (int) config('camera.box_retention_days')), 'max' => number_format(max(1, (int) config('camera.box_max_photos')), 0, ',', '.')]) }}</li>
            <li>{{ __('ops.devices.photo_usage_rule_wifi', ['days' => max(1, (int) config('camera.retention_days'))]) }}</li>
            <li>{{ __('ops.devices.photo_usage_rule_cleanup') }}</li>
        </ul>
    </div>

    {{-- Updates op afstand (OTA) voor prikklokken. --}}
    <livewire:platform.firmware-updates />

    <div class="wp-card wp-card-pad wp-stack">
        {{-- Acties boven de filters. --}}
        <div class="wp-cluster">
            <button type="button" class="btn btn--primary" wire:click="openRegister">
                {{ __('ops.devices.register') }}
            </button>
            <button type="button" class="btn btn--ghost" @click="detectLocal('d1')" :disabled="busy">
                <span x-show="board !== 'd1' || !busy">{{ __('ops.devices.flash_d1') }}</span>
                <span x-show="board === 'd1' && busy" x-cloak>{{ __('ops.devices.flash_working') }}</span>
            </button>
            <button type="button" class="btn btn--ghost" @click="detectLocal('d1s')" :disabled="busy">
                <span x-show="board !== 'd1s' || !busy">{{ __('ops.devices.flash_d1s') }}</span>
                <span x-show="board === 'd1s' && busy" x-cloak>{{ __('ops.devices.flash_working') }}</span>
            </button>
            <button type="button" class="btn btn--ghost" @click="detectLocal('cam')" :disabled="busy">
                <span x-show="board !== 'cam' || !busy">{{ __('ops.devices.flash_cam') }}</span>
                <span x-show="board === 'cam' && busy" x-cloak>{{ __('ops.devices.flash_working') }}</span>
            </button>
        </div>
        <div class="wp-cluster wp-cluster--wrap">
            <div class="wp-grow">
                <label class="wp-label" for="ops-device-search">{{ __('ops.devices.search') }}</label>
                <input id="ops-device-search" type="search" class="wp-input"
                       wire:model.live.debounce.300ms="search"
                       placeholder="{{ __('ops.devices.search_placeholder') }}" autocomplete="off">
            </div>
            <div>
                <label class="wp-label" for="ops-device-status">{{ __('ops.devices.filter_status') }}</label>
                <select id="ops-device-status" class="wp-input" wire:model.live="status">
                    <option value="">{{ __('ops.devices.filter_all') }}</option>
                    @foreach ($statuses as $statusCase)
                        <option value="{{ $statusCase->value }}">{{ __($statusCase->labelKey()) }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="wp-label" for="ops-device-type">{{ __('ops.devices.filter_type') }}</label>
                <select id="ops-device-type" class="wp-input" wire:model.live="type">
                    <option value="">{{ __('ops.devices.filter_all') }}</option>
                    @foreach ($types as $typeCase)
                        <option value="{{ $typeCase->value }}">{{ __($typeCase->labelKey()) }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="wp-label" for="ops-device-tenant">{{ __('ops.devices.filter_tenant') }}</label>
                <select id="ops-device-tenant" class="wp-input" wire:model.live="tenantFilter">
                    <option value="">{{ __('ops.devices.filter_all') }}</option>
                    <option value="none">{{ __('ops.devices.filter_no_tenant') }}</option>
                    @foreach ($tenants as $tenant)
                        <option value="{{ $tenant->id }}">{{ $tenant->name }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <label class="wp-check" for="ops-without-mac">
            <input id="ops-without-mac" type="checkbox" wire:model.live="withoutMac">
            <span>{{ __('ops.devices.filter_without_mac') }}</span>
        </label>

        @if ($devices->isEmpty())
            <p class="wp-muted">{{ __('ops.devices.empty') }}</p>
        @else
            <div class="wp-list wp-list--entity-rows">
                @foreach ($devices as $device)
                    <div class="wp-list-row" wire:key="device-{{ $device->id }}">
                        <div class="wp-grow">
                            <p class="wp-text-body">
                                <strong>{{ $device->serial_number }}</strong>
                                <span class="wp-pill">{{ __($device->status->labelKey()) }}</span>
                            </p>
                            <p class="wp-muted wp-text-sm">
                                {{ $device->brand }}
                                @if ($device->model)
                                    · {{ $device->model }}
                                @endif
                                · {{ __($device->type->labelKey()) }}
                                @if ($device->sku)
                                    · SKU {{ $device->sku }}
                                @endif
                                @if ($device->mac)
                                    · MAC {{ \App\Support\Ops\HardwareMac::formatForDisplay($device->mac) }}
                                @else
                                    · {{ __('ops.devices.mac_missing') }}
                                @endif
                                · {{ $device->tenant?->name ?? __('ops.devices.no_tenant') }}
                                @if ($device->sn_scanned_at)
                                    · {{ __('ops.devices.scanned_at') }} {{ $device->sn_scanned_at->format('d-m-Y H:i') }}
                                @endif
                            </p>
                            @include('livewire.ops.device-placement', ['placement' => $placements[$device->id] ?? null])
                            @php $screenCamera = $screenCameras[$device->id]['camera'] ?? null; @endphp
                            @if ($screenCamera?->expected_mac)
                                <p class="wp-muted wp-text-sm">{{ __('ops.devices.screen_camera_expected', ['mac' => \App\Support\Ops\HardwareMac::formatForDisplay($screenCamera->expected_mac)]) }}</p>
                            @elseif ($screenCamera?->isLinked())
                                <p class="wp-muted wp-text-sm">{{ __('ops.devices.screen_camera_linked', ['mac' => \App\Support\Ops\HardwareMac::formatForDisplay($screenCamera->device_hint) ?? '—']) }}</p>
                            @endif
                            @if ($device->type === \App\Enums\HardwareDeviceType::Camera)
                                <livewire:platform.camera-wifi-status :device-id="$device->id" :key="'camera-wifi-'.$device->id" />
                            @endif
                            @if ($device->type === \App\Enums\HardwareDeviceType::ClockDisplay && $device->last_ping_at)
                                <p class="wp-muted wp-text-sm">
                                    {{ __('ops.devices.firmware', ['version' => $device->firmware_version ?? __('ops.devices.firmware_unknown')]) }}
                                    @if ($device->heap_max_alloc !== null)
                                        · {{ __('ops.devices.memory', ['free' => intdiv((int) $device->heap_free, 1000), 'block' => intdiv($device->heap_max_alloc, 1000)]) }}
                                    @endif
                                    · {{ __('ops.devices.last_ping', ['when' => $device->last_ping_at->format('d-m-Y H:i')]) }}
                                </p>
                                @if ($device->lowMemory())
                                    <p class="wp-error wp-text-sm">{{ __('ops.devices.memory_low', ['block' => intdiv($device->heap_max_alloc, 1000), 'min' => intdiv((int) config('ops.device_health.min_max_alloc'), 1000)]) }}</p>
                                @endif
                                @if ($device->pingStale())
                                    <p class="wp-error wp-text-sm">{{ __('ops.devices.ping_stale', ['minutes' => (int) config('ops.device_health.ping_stale_minutes'), 'ago' => $device->last_ping_at->diffForHumans()]) }}</p>
                                @endif
                            @endif
                            @if ($device->ble_until?->isFuture())
                                <p class="wp-muted wp-text-sm">{{ __('ops.devices.bluetooth_on') }}</p>
                            @endif
                        </div>
                        <div class="wp-cluster">
                            @can('armBluetooth', $device)
                                <button type="button" class="btn btn--surface btn--sm" wire:click="armBluetooth({{ $device->id }})">
                                    {{ __('ops.devices.bluetooth') }}
                                </button>
                            @endcan
                            @if (($cameraStatuses[$device->id]['status'] ?? null) === \App\Enums\CameraLinkStatus::Expected)
                                @can('retryCameraEnroll', $device)
                                    <button type="button" class="btn btn--surface btn--sm" wire:click="retryCameraEnroll({{ $device->id }})">
                                        {{ __('ops.devices.retry_enroll') }}
                                    </button>
                                @endcan
                            @endif
                            @can('assignCamera', $device)
                                @if ($device->type === \App\Enums\HardwareDeviceType::Camera)
                                    <button type="button" class="btn btn--surface btn--sm" wire:click="openAssignCamera({{ $device->id }})">
                                        {{ __('ops.devices.assign_to_screen') }}
                                    </button>
                                @elseif (isset($screenCameras[$device->id]))
                                    <button type="button" class="btn btn--surface btn--sm" wire:click="openAssignCamera({{ $device->id }})">
                                        {{ __('ops.devices.assign_replace_camera') }}
                                    </button>
                                @endif
                                @if (! empty($unlinkableCameras[$device->id]))
                                    <button type="button" class="btn btn--surface btn--sm" wire:click="openUnlinkCamera({{ $device->id }})">
                                        {{ __('ops.devices.unlink_camera') }}
                                    </button>
                                @endif
                            @endcan
                            @php $now = $updateNow[$device->id] ?? null; @endphp
                            @if ($now !== null && $now['reason'] === null && $now['release'])
                                @can('otaUpdateNow', $device)
                                    <button type="button" class="btn btn--primary btn--sm" wire:click="updateFirmwareNow({{ $device->id }})"
                                        wire:confirm="{{ __('ops.ota.now_confirm', ['serial' => $device->serial_number, 'version' => $now['release']->version]) }}">
                                        {{ __('ops.ota.now_button', ['version' => $now['release']->version]) }}
                                    </button>
                                @endcan
                            @endif
                            @can('testCamera', $device)
                                <button type="button" class="btn btn--surface btn--sm" wire:click="openCameraTest({{ $device->id }})">
                                    {{ __('ops.devices.camera_test') }}
                                </button>
                            @endcan
                            <button type="button" class="btn btn--ghost btn--sm" wire:click="openEdit({{ $device->id }})">
                                {{ __('ops.devices.edit') }}
                            </button>
                        </div>
                    </div>
                @endforeach
            </div>
            <div>
                {{ $devices->links() }}
            </div>
        @endif
    </div>

    @if ($showRegister)
        <x-wp-modal closeMethod="closeRegister" aria-labelledby="ops-register-title">
            <form wire:submit="register" class="wp-card wp-modal-card wp-modal-card--form">
                <div class="wp-modal-head wp-modal-head--bordered">
                    <div class="wp-stack-tight">
                        <h2 id="ops-register-title" class="wp-section-title">{{ __('ops.devices.register_title') }}</h2>
                        <p class="wp-muted wp-text-sm">{{ __('ops.devices.register_hint') }}</p>
                    </div>
                    <x-wp-modal-close wire:click="closeRegister" />
                </div>
                <div class="wp-modal-body wp-stack">
                    <div>
                        <label class="wp-label" for="ops-reg-sn">{{ __('ops.fields.serial_number') }}</label>
                        <input id="ops-reg-sn" type="text" class="wp-input" wire:model="serial_number" autocomplete="off">
                        @error('serial_number') <p class="wp-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="wp-cluster wp-cluster--wrap">
                        <div class="wp-grow">
                            <label class="wp-label" for="ops-reg-brand">{{ __('ops.fields.brand') }}</label>
                            <input id="ops-reg-brand" type="text" class="wp-input" wire:model="brand" autocomplete="off">
                        </div>
                        <div class="wp-grow">
                            <label class="wp-label" for="ops-reg-model">{{ __('ops.fields.model') }}</label>
                            <input id="ops-reg-model" type="text" class="wp-input" wire:model="model" autocomplete="off">
                        </div>
                    </div>
                    <div class="wp-cluster wp-cluster--wrap">
                        <div class="wp-grow">
                            <label class="wp-label" for="ops-reg-type">{{ __('ops.fields.type') }}</label>
                            <select id="ops-reg-type" class="wp-input" wire:model="registerType">
                                @foreach ($types as $typeCase)
                                    <option value="{{ $typeCase->value }}">{{ __($typeCase->labelKey()) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="wp-grow">
                            <label class="wp-label" for="ops-reg-sku">{{ __('ops.fields.sku') }}</label>
                            <input id="ops-reg-sku" type="text" class="wp-input" wire:model="sku" autocomplete="off">
                        </div>
                    </div>
                    <div class="wp-cluster wp-cluster--wrap">
                        <div class="wp-grow">
                            <label class="wp-label" for="ops-reg-condition">{{ __('ops.fields.condition') }}</label>
                            <select id="ops-reg-condition" class="wp-input" wire:model="condition">
                                @foreach ($conditions as $conditionCase)
                                    <option value="{{ $conditionCase->value }}">{{ __($conditionCase->labelKey()) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="wp-grow">
                            <label class="wp-label" for="ops-reg-purchase">{{ __('ops.fields.purchase_ref') }}</label>
                            <input id="ops-reg-purchase" type="text" class="wp-input" wire:model="purchase_ref" autocomplete="off">
                        </div>
                    </div>
                    <div>
                        <label class="wp-label" for="ops-reg-notes">{{ __('ops.fields.notes') }}</label>
                        <textarea id="ops-reg-notes" class="wp-input" rows="2" wire:model="notes"></textarea>
                    </div>
                </div>
                <div class="wp-modal-foot">
                    <button type="button" class="btn btn--ghost" wire:click="closeRegister">{{ __('common.button.cancel') }}</button>
                    <button type="submit" class="btn btn--primary">{{ __('ops.devices.register_submit') }}</button>
                </div>
            </form>
        </x-wp-modal>
    @endif

    @if ($editDeviceId !== null)
        <x-wp-modal closeMethod="closeEdit" aria-labelledby="ops-edit-title">
            <form wire:submit="saveEdit" class="wp-card wp-modal-card wp-modal-card--form">
                <div class="wp-modal-head wp-modal-head--bordered">
                    <div class="wp-stack-tight">
                        <h2 id="ops-edit-title" class="wp-section-title">{{ __('ops.devices.edit_title') }}</h2>
                    </div>
                    <x-wp-modal-close wire:click="closeEdit" />
                </div>
                <div class="wp-modal-body wp-stack">
                    <div class="wp-cluster wp-cluster--wrap">
                        <div class="wp-grow">
                            <label class="wp-label" for="ops-edit-brand">{{ __('ops.fields.brand') }}</label>
                            <input id="ops-edit-brand" type="text" class="wp-input" wire:model="editBrand" autocomplete="off">
                            @error('editBrand') <p class="wp-error">{{ $message }}</p> @enderror
                        </div>
                        <div class="wp-grow">
                            <label class="wp-label" for="ops-edit-model">{{ __('ops.fields.model') }}</label>
                            <input id="ops-edit-model" type="text" class="wp-input" wire:model="editModel" autocomplete="off">
                        </div>
                    </div>
                    <div class="wp-cluster wp-cluster--wrap">
                        <div class="wp-grow">
                            <label class="wp-label" for="ops-edit-type">{{ __('ops.fields.type') }}</label>
                            <select id="ops-edit-type" class="wp-input" wire:model="editType">
                                @foreach ($types as $typeCase)
                                    <option value="{{ $typeCase->value }}">{{ __($typeCase->labelKey()) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="wp-grow">
                            <label class="wp-label" for="ops-edit-sku">{{ __('ops.fields.sku') }}</label>
                            <input id="ops-edit-sku" type="text" class="wp-input" wire:model="editSku" autocomplete="off">
                        </div>
                    </div>
                    <div class="wp-cluster wp-cluster--wrap">
                        <div class="wp-grow">
                            <label class="wp-label" for="ops-edit-status">{{ __('ops.fields.status') }}</label>
                            <select id="ops-edit-status" class="wp-input" wire:model="editStatus">
                                @foreach ($statuses as $statusCase)
                                    <option value="{{ $statusCase->value }}">{{ __($statusCase->labelKey()) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="wp-grow">
                            <label class="wp-label" for="ops-edit-condition">{{ __('ops.fields.condition') }}</label>
                            <select id="ops-edit-condition" class="wp-input" wire:model="editCondition">
                                @foreach ($conditions as $conditionCase)
                                    <option value="{{ $conditionCase->value }}">{{ __($conditionCase->labelKey()) }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div>
                        <label class="wp-label" for="ops-edit-mac">{{ __('ops.fields.mac') }}</label>
                        <input id="ops-edit-mac" type="text" class="wp-input" wire:model="editMac" autocomplete="off"
                               @disabled($editMacLocked && ! $editMacCorrecting)>
                        @if ($editMacCorrecting)
                            <p class="wp-muted wp-text-sm">{{ __('ops.devices.mac_correct_hint') }}</p>
                        @else
                            <p class="wp-muted wp-text-sm">{{ __('ops.devices.mac_hint') }}</p>
                        @endif
                        @if ($editMacLocked && ! $editMacCorrecting && $editDeviceId !== null)
                            @can('correctMac', \App\Models\HardwareDevice::find($editDeviceId))
                                <button type="button" class="btn btn--surface btn--sm" wire:click="startMacCorrection">{{ __('ops.devices.mac_correct') }}</button>
                            @endcan
                        @endif
                        @error('editMac') <p class="wp-error">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="wp-label" for="ops-edit-tenant">{{ __('ops.fields.tenant') }}</label>
                        <select id="ops-edit-tenant" class="wp-input" wire:model="editTenantId">
                            <option value="">{{ __('ops.devices.no_tenant') }}</option>
                            @foreach ($tenants as $tenant)
                                <option value="{{ $tenant->id }}">{{ $tenant->name }}</option>
                            @endforeach
                        </select>
                        @error('editTenantId') <p class="wp-error">{{ $message }}</p> @enderror
                    </div>
                    @if ($editIsClock)
                        {{-- Updates op afstand: testtoestel, eigen tijdvenster en één klik "Nu bijwerken". --}}
                        @php $editNow = $updateNow[$editDeviceId] ?? null; @endphp
                        <div class="wp-stack-tight">
                            <p class="wp-label">{{ __('ops.ota.title') }}</p>
                            <label class="wp-check">
                                <input type="checkbox" wire:model="editIsTestDevice">
                                <span>{{ __('ops.ota.test_device_label') }}</span>
                            </label>
                            <div class="wp-cluster wp-cluster--wrap">
                                <div>
                                    <label class="wp-label" for="ops-edit-win-from">{{ __('ops.ota.window_from') }}</label>
                                    <input id="ops-edit-win-from" type="time" class="wp-input wp-input--auto" wire:model="editWindowFrom">
                                    @error('editWindowFrom') <p class="wp-error">{{ $message }}</p> @enderror
                                </div>
                                <div>
                                    <label class="wp-label" for="ops-edit-win-until">{{ __('ops.ota.window_until') }}</label>
                                    <input id="ops-edit-win-until" type="time" class="wp-input wp-input--auto" wire:model="editWindowUntil">
                                    @error('editWindowUntil') <p class="wp-error">{{ $message }}</p> @enderror
                                </div>
                            </div>
                            <p class="wp-muted wp-text-sm">{{ __('ops.ota.window_hint') }}</p>
                            @if ($editNow !== null && $editNow['reason'] === null && $editNow['release'])
                                <div>
                                    <button type="button" class="btn btn--primary btn--sm" wire:click="updateFirmwareNow({{ $editDeviceId }})"
                                        wire:confirm="{{ __('ops.ota.now_confirm', ['serial' => $editSerial,'version' => $editNow['release']->version]) }}">
                                        {{ __('ops.ota.now_button', ['version' => $editNow['release']->version]) }}
                                    </button>
                                </div>
                                <p class="wp-muted wp-text-sm">{{ __('ops.ota.now_hint') }}</p>
                            @elseif ($editNow !== null)
                                <p class="wp-muted wp-text-sm">{{ __('ops.ota.now_blocked.'.$editNow['reason'], ['version' => $editNow['release']?->version ?? '—']) }}</p>
                            @endif
                        </div>
                    @endif
                    <div>
                        <label class="wp-label" for="ops-edit-purchase">{{ __('ops.fields.purchase_ref') }}</label>
                        <input id="ops-edit-purchase" type="text" class="wp-input" wire:model="editPurchaseRef" autocomplete="off">
                    </div>
                    <div>
                        <label class="wp-label" for="ops-edit-notes">{{ __('ops.fields.notes') }}</label>
                        <textarea id="ops-edit-notes" class="wp-input" rows="2" wire:model="editNotes"></textarea>
                    </div>
                </div>
                <div class="wp-modal-foot">
                    <button type="button" class="btn btn--ghost" wire:click="closeEdit">{{ __('common.button.cancel') }}</button>
                    <button type="submit" class="btn btn--primary">{{ __('ops.devices.save') }}</button>
                </div>
            </form>
        </x-wp-modal>
    @endif

    @if ($assign !== null)
        @php
            $cameraName = fn ($mac) => $assign['cameraNames'][\App\Support\Ops\HardwareMac::normalize($mac)] ?? (\App\Support\Ops\HardwareMac::formatForDisplay($mac) ?? '—');
            $fixed = $assign['fixed'];
            $current = $assign['screenPlace']['camera'] ?? null;
        @endphp
        <x-wp-modal closeMethod="closeAssign" aria-labelledby="ops-assign-title">
            <form wire:submit="saveAssign" class="wp-card wp-modal-card wp-modal-card--form">
                <div class="wp-modal-head wp-modal-head--bordered">
                    <div class="wp-stack-tight">
                        <h2 id="ops-assign-title" class="wp-section-title">
                            {{ __($assignFrom === 'camera' ? 'ops.devices.assign_to_screen' : 'ops.devices.assign_replace_camera') }}
                        </h2>
                        @if ($fixed && $assignFrom === 'camera')
                            <p class="wp-muted wp-text-sm">{{ __('ops.devices.assign_fixed_camera', ['camera' => $cameraName($fixed->mac)]) }}</p>
                        @elseif ($fixed && isset($assign['places'][$fixed->id]))
                            <p class="wp-muted wp-text-sm">{{ __('ops.devices.assign_fixed_screen', ['place' => $assign['places'][$fixed->id]['label']]) }}</p>
                        @endif
                    </div>
                    <x-wp-modal-close wire:click="closeAssign" />
                </div>
                <div class="wp-modal-body wp-stack">
                    @if ($assignFrom === 'camera')
                        <div>
                            <label class="wp-label" for="ops-assign-screen">{{ __('ops.devices.assign_screen') }}</label>
                            <select id="ops-assign-screen" class="wp-input" wire:model.live="assignScreenId">
                                <option value="">{{ __('ops.devices.assign_choose') }}</option>
                                @foreach ($assign['screens'] as $option)
                                    <option value="{{ $option->id }}">{{ $assign['places'][$option->id]['label'] }} · {{ $option->serial_number }}</option>
                                @endforeach
                            </select>
                            @error('assignScreenId') <p class="wp-error">{{ $message }}</p> @enderror
                        </div>
                    @else
                        <div>
                            <label class="wp-label" for="ops-assign-camera">{{ __('ops.devices.assign_camera') }}</label>
                            <select id="ops-assign-camera" class="wp-input" wire:model="assignCameraId">
                                <option value="">{{ __('ops.devices.assign_choose') }}</option>
                                @foreach ($assign['cameras'] as $option)
                                    <option value="{{ $option->id }}">{{ $cameraName($option->mac) }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endif
                    @if ($assign['screenPlace'])
                        <p class="wp-text-body">
                            @if ($current?->isLinked())
                                {{ __('ops.devices.assign_current', ['camera' => $cameraName($current->device_hint)]) }}
                            @elseif ($current?->expected_mac)
                                {{ __('ops.devices.assign_current_expected', ['camera' => $cameraName($current->expected_mac)]) }}
                            @else
                                {{ __('ops.devices.assign_current_none') }}
                            @endif
                        </p>
                    @endif
                    <p class="wp-muted wp-text-sm">{{ __('ops.devices.assign_hint') }}</p>
                    @error('assignCameraId') <p class="wp-error">{{ $message }}</p> @enderror
                </div>
                <div class="wp-modal-foot">
                    <button type="button" class="btn btn--ghost" wire:click="closeAssign">{{ __('common.button.cancel') }}</button>
                    <button type="submit" class="btn btn--primary">{{ __('ops.devices.assign_confirm') }}</button>
                </div>
            </form>
        </x-wp-modal>
    @endif

    @if ($unlinkDeviceId !== null)
        <x-wp-modal closeMethod="closeUnlinkCamera" aria-labelledby="ops-unlink-camera-title">
            <div class="wp-card wp-modal-card wp-modal-card--form">
                <div class="wp-modal-head wp-modal-head--bordered">
                    <h2 id="ops-unlink-camera-title" class="wp-section-title">{{ __('ops.devices.unlink_camera_title') }}</h2>
                    <x-wp-modal-close wire:click="closeUnlinkCamera" />
                </div>
                <div class="wp-modal-body">
                    <p class="wp-muted">{{ __('ops.devices.unlink_camera_body') }}</p>
                </div>
                <div class="wp-modal-foot">
                    <button type="button" class="btn btn--ghost" wire:click="closeUnlinkCamera">{{ __('common.button.cancel') }}</button>
                    <button type="button" class="btn btn--primary" wire:click="unlinkCamera">{{ __('ops.devices.unlink_camera_confirm') }}</button>
                </div>
            </div>
        </x-wp-modal>
    @endif

    @if ($cameraTestId !== null)
        <x-wp-modal closeMethod="closeCameraTest" aria-labelledby="ops-camera-test-title">
            <div class="wp-card wp-modal-card wp-modal-card--form wp-modal-card--wide" wire:poll.2s>
                <div class="wp-modal-head wp-modal-head--bordered">
                    <div class="wp-stack-tight">
                        <h2 id="ops-camera-test-title" class="wp-section-title">{{ __('ops.devices.camera_test_title', ['device' => $cameraTestLabel]) }}</h2>
                        <p class="wp-muted wp-text-sm">{{ __('ops.devices.camera_test_hint') }}</p>
                    </div>
                    <x-wp-modal-close wire:click="closeCameraTest" />
                </div>
                <div class="wp-modal-body wp-stack">
                    <div class="wp-cluster">
                        @if ($cameraTestBox)
                            <button type="button" class="btn btn--primary btn--sm" wire:click="requestCameraTest('snap')">{{ __('ops.devices.camera_test_snap') }}</button>
                        @else
                            <button type="button" class="btn btn--primary btn--sm" wire:click="requestCameraTest('arm')">{{ __('ops.devices.camera_arm') }}</button>
                        @endif
                        <button type="button" class="btn btn--surface btn--sm" wire:click="requestCameraTest('look')">{{ __('ops.devices.camera_test_look') }}</button>
                    </div>
                    <p class="wp-muted wp-text-sm">{{ __('ops.devices.camera_test_last_seen', ['when' => $cameraTestLastSeen ?? __('ops.devices.camera_test_never')]) }}</p>
                    @error('cameraTest')
                        <p class="wp-muted">{{ $message }}</p>
                    @enderror
                    @if ($cameraTestSilent)
                        {{-- Opdracht klaar, maar de camera vroeg ze al 20 s niet op: niet eindeloos "kijkt" tonen. --}}
                        <p class="wp-muted">{{ __('ops.devices.camera_test_silent', ['when' => $cameraTestLastSeen ?? __('ops.devices.camera_test_never')]) }}</p>
                    @elseif (in_array($cameraTestPull, ['snap', 'look'], true))
                        <p class="wp-muted">{{ __('ops.devices.wifi_snap_working') }}</p>
                    @elseif ($cameraTestPull === 'arm')
                        <p class="wp-muted">{{ __('ops.devices.camera_arm_watching') }}</p>
                    @elseif ($cameraTestPull === 'fail-snap')
                        <p class="wp-muted">{{ $cameraTestBox ? __('ops.devices.camera_arm_failed') : __('ops.devices.wifi_snap_failed') }}</p>
                    @elseif ($cameraTestPull === 'fail-look')
                        <p class="wp-muted">{{ __('ops.devices.camera_test_look_failed') }}</p>
                    @elseif ($cameraTestPull === 'fail-arm')
                        <p class="wp-muted">{{ __('ops.devices.camera_arm_failed') }}</p>
                    @endif
                    <div class="wp-stack">
                        @foreach ($cameraTestFiles as $file)
                            @if ($file->name === 'l0001.jpg')
                                <p class="wp-subhead">{{ __('ops.devices.camera_test_frame') }}</p>
                            @elseif ($file->name === 'b0001.jpg')
                                <p class="wp-subhead">{{ __('ops.devices.camera_test_photo_title') }}</p>
                            @elseif ($file->name === 's0001.jpg')
                                <p class="wp-subhead">{{ __('ops.devices.camera_test_photo_title') }}</p>
                            @endif
                            {{-- De camera ligt nu liggend in de doos: geen draai meer. --}}
                            <img src="{{ route('platform.camera-card.show', $file) }}?t={{ $file->updated_at?->getTimestamp() }}" alt="{{ $file->name }}" class="wp-camera-test-photo">
                        @endforeach
                    </div>
                </div>
                <div class="wp-modal-foot">
                    <button type="button" class="btn btn--ghost" wire:click="closeCameraTest">{{ __('common.button.close') }}</button>
                </div>
            </div>
        </x-wp-modal>
    @endif


    @if ($showFlashConfirm)
        <x-wp-modal closeMethod="cancelFlash" aria-labelledby="flash-device-title">
            <div class="wp-card wp-card-pad wp-stack wp-modal-card">
                <div class="wp-modal-head">
                    <h2 id="flash-device-title" class="wp-h2">{{ __('ops.devices.flash_'.$flashBoard) }}</h2>
                    <x-wp-modal-close wire:click="cancelFlash" />
                </div>
                <p>{{ __('ops.devices.flash_confirm', ['type' => $flashTargetType, 'mac' => $flashTargetMac]) }}</p>
                <div class="wp-cluster">
                    <button type="button" class="btn btn--surface" wire:click="cancelFlash">{{ __('ops.devices.flash_no') }}</button>
                    <button type="button" class="btn btn--primary" @click="confirmLocal()" :disabled="busy">
                        <span x-show="!busy">{{ __('ops.devices.flash_yes') }}</span>
                        <span x-show="busy" x-cloak x-text="progressText || @js(__('ops.devices.flash_working'))"></span>
                    </button>
                </div>
            </div>
        </x-wp-modal>
    @endif
</div>
<script>
    function wpUsbFlash() {
        return {
            busy: false,
            board: '',
            raw: '',
            progressText: '',
            progressTemplate: @js(__('ops.devices.flash_progress')),
            progressUrl: 'http://127.0.0.1/platform/usb-flash/progress',
            detectUrl: 'http://127.0.0.1/platform/usb-flash/detect',
            runUrl: 'http://127.0.0.1/platform/usb-flash/run',
            async detectLocal(board) {
                this.board = board;
                this.busy = true;
                await this.$wire.set('flashBoard', board);
                try {
                    const data = await this.post(this.detectUrl, { board });
                    if (data.status === 'found') {
                        this.raw = data.raw;
                        this.$wire.set('flashTargetType', data.type);
                        this.$wire.set('flashTargetMac', data.mac);
                        this.$wire.set('flashExpectedMac', data.raw);
                        this.$wire.set('showFlashConfirm', true);
                        this.$wire.set('flashMessage', null);
                        return;
                    }
                    this.raw = '';
                    this.$wire.set('showFlashConfirm', false);
                    this.$wire.set('flashMessage', data.message);
                    this.$wire.set('flashType', 'error');
                } catch (e) {
                    await this.$wire.detectFlash(board);
                } finally {
                    this.busy = false;
                }
            },
            async confirmLocal() {
                if (!this.raw) {
                    await this.$wire.confirmFlash();
                    return;
                }
                this.busy = true;
                this.progressText = '';
                // Teller: elke seconde vragen hoe ver esptool staat.
                const timer = setInterval(async () => {
                    try {
                        const p = (await this.post(this.progressUrl, {})).progress;
                        if (p) {
                            this.progressText = this.progressTemplate
                                .replace(':step', p.step).replace(':steps', p.steps).replace(':percent', p.percent);
                        }
                    } catch (e) {}
                }, 1000);
                try {
                    const data = await this.post(this.runUrl, { mac: this.raw, board: this.board });
                    this.raw = '';
                    await this.$wire.set('flashMessage', data.message);
                    await this.$wire.set('flashType', data.status === 'ok' ? 'success' : 'error');
                    await this.$wire.set('showFlashConfirm', false);
                    // De brug schrijft lokaal: zet "geflasht" ook op het toestel van deze omgeving.
                    if (data.status === 'ok' && data.raw) {
                        await this.$wire.recordLocalFlash(data.raw, this.board);
                    }
                } catch (e) {
                    await this.$wire.confirmFlash();
                } finally {
                    clearInterval(timer);
                    this.progressText = '';
                    this.busy = false;
                }
            },
            async post(url, body) {
                const response = await fetch(url, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify(body),
                });
                if (!response.ok) {
                    throw new Error('usb-flash');
                }
                return response.json();
            },
        };
    }
</script>
