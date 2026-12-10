<?php

declare(strict_types=1);

namespace App\Livewire\Platform;

use App\Actions\Ops\ArmHardwareBluetoothAction;
use App\Actions\Ops\AssignBoxCameraToScreenAction;
use App\Actions\Ops\AssignHardwareDeviceTenantAction;
use App\Actions\Ops\BindHardwareDeviceMacAction;
use App\Actions\Ops\CorrectHardwareDeviceMacAction;
use App\Actions\Ops\DetectUsbFlashTargetAction;
use App\Actions\Ops\EnsureOpsPortalAction;
use App\Actions\Ops\FlashUsbClockAction;
use App\Actions\Ops\ListBoxCameraAssignOptionsAction;
use App\Actions\Ops\ListCameraPhotoUsageAction;
use App\Actions\Ops\ListHardwareDevicesAction;
use App\Actions\Ops\RecordHardwareDeviceFlashAction;
use App\Actions\Ops\RegisterHardwareDeviceAction;
use App\Actions\Ops\RequestCameraCardAction;
use App\Actions\Ops\RequestCameraTestAction;
use App\Actions\Ops\ResolveCameraStatusesAction;
use App\Actions\Ops\ResolveHardwareDeviceByMacAction;
use App\Actions\Ops\ResolveHardwareDevicePlacementsAction;
use App\Actions\Ops\ResolveScreenCameraPlacesAction;
use App\Actions\Ops\RetryCameraEnrollAction;
use App\Actions\Ops\SetHardwareDeviceCameraWifiAction;
use App\Actions\Ops\UnlinkHardwareCameraAction;
use App\Actions\Ops\UpdateHardwareDeviceAction;
use App\Actions\Ota\ResolveFirmwareNowAction;
use App\Actions\Ota\UpdateDeviceFirmwareNowAction;
use App\Actions\Ota\UpdateDeviceOtaSettingsAction;
use App\Data\Ops\AssignHardwareDeviceTenantData;
use App\Data\Ops\BindHardwareDeviceMacData;
use App\Data\Ops\RegisterHardwareDeviceData;
use App\Data\Ops\UpdateHardwareDeviceData;
use App\Data\Ota\DeviceOtaSettingsData;
use App\Enums\HardwareDeviceCondition;
use App\Enums\HardwareDeviceStatus;
use App\Enums\HardwareDeviceType;
use App\Http\Requests\Ops\AssignBoxCameraRequest;
use App\Http\Requests\Ops\BindHardwareDeviceMacRequest;
use App\Http\Requests\Ops\FlashUsbClockRequest;
use App\Http\Requests\Ops\RegisterHardwareDeviceRequest;
use App\Http\Requests\Ops\UpdateHardwareDeviceRequest;
use App\Http\Requests\Ota\UpdateDeviceFirmwareNowRequest;
use App\Http\Requests\Ota\UpdateDeviceOtaSettingsRequest;
use App\Models\CameraCardFile;
use App\Models\HardwareDevice;
use App\Models\OpsPortal;
use App\Models\Tenant;
use App\Support\Ops\HardwareMac;
use App\Support\Ops\UsbClockBridge;
use App\Support\Qr\QrSvg;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('components.layouts.app')]
#[Title('WinProx')]
class Devices extends Component
{
    use AuthorizesRequests;
    use WithPagination;

    #[Url]
    public string $search = '';

    #[Url]
    public string $status = '';

    #[Url]
    public string $type = '';

    #[Url]
    public string $tenantFilter = '';

    #[Url]
    public bool $withoutMac = false;

    public bool $showRegister = false;

    public string $serial_number = '';

    public string $brand = 'Seeed';

    public string $registerType = 'clock_display';

    public string $model = 'Indicator D1';

    public string $sku = '';

    public string $condition = 'new';

    public string $purchase_ref = '';

    public string $notes = '';

    public ?int $editDeviceId = null;

    public string $editBrand = '';

    public string $editType = 'clock_display';

    public string $editModel = '';

    public string $editSku = '';

    public string $editStatus = 'in_stock';

    public string $editCondition = 'new';

    public string $editPurchaseRef = '';

    public string $editNotes = '';

    public string $editMac = '';

    public bool $editMacLocked = false;

    /** Superuser heeft "MAC corrigeren" gekozen: het vergrendelde veld mag dan wijzigen. */
    public bool $editMacCorrecting = false;

    public string $editTenantId = '';

    /** Updates op afstand (alleen prikklok): testtoestel en eigen tijdvenster. */
    public bool $editIsClock = false;

    public bool $editIsTestDevice = false;

    public string $editWindowFrom = '';

    public string $editWindowUntil = '';

    public ?string $flashMessage = null;

    public string $flashType = 'success';

    public bool $showFlashConfirm = false;

    public string $flashTargetType = '';

    public string $flashTargetMac = '';

    public string $flashExpectedMac = '';

    public string $flashBoard = '';

    public string $wifiSsid = '';

    public string $wifiPassword = '';

    public bool $wifiPasswordSet = false;

    public bool $editingCamera = false;

    public ?int $cameraTestId = null;

    public string $cameraTestLabel = '';

    public ?int $cameraCardId = null;

    public string $cameraCardLabel = '';

    /** Box-camera aan een scherm koppelen: 'camera' = geopend vanaf een camera, 'screen' = vanaf een scherm. */
    public string $assignFrom = '';

    public string $assignCameraId = '';

    public string $assignScreenId = '';

    public ?int $unlinkDeviceId = null;

    public function mount(): void
    {
        $this->authorize('viewAny', HardwareDevice::class);
    }

    public function saveWifi(SetHardwareDeviceCameraWifiAction $set): void
    {
        if ($this->editDeviceId === null) {
            return;
        }

        $device = HardwareDevice::query()->findOrFail($this->editDeviceId);
        $this->authorize('setCameraWifi', $device);
        $this->validate([
            'wifiSsid' => ['required', 'string', 'max:32'],
            'wifiPassword' => $this->wifiPasswordSet
                ? ['nullable', 'string', 'max:63']
                : ['required', 'string', 'min:8', 'max:63'],
        ], [], [
            'wifiSsid' => __('ops.devices.wifi_ssid'),
            'wifiPassword' => __('ops.devices.wifi_password'),
        ]);
        if ($this->wifiPassword !== '' && strlen($this->wifiPassword) < 8) {
            $this->addError('wifiPassword', __('ops.devices.wifi_password_invalid'));

            return;
        }

        $set->handle($device, $this->wifiSsid, $this->wifiPassword, (int) auth()->id());
        $this->wifiPassword = '';
        $this->wifiPasswordSet = true;
        $this->flashMessage = __('ops.devices.wifi_saved');
        $this->flashType = 'success';
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function updatedType(): void
    {
        $this->resetPage();
    }

    public function updatedTenantFilter(): void
    {
        $this->resetPage();
    }

    public function updatedWithoutMac(): void
    {
        $this->resetPage();
    }

    public function openRegister(): void
    {
        $this->authorize('create', HardwareDevice::class);
        $this->resetRegisterForm();
        $this->showRegister = true;
    }

    public function closeRegister(): void
    {
        $this->showRegister = false;
        $this->resetRegisterForm();
    }

    public function register(RegisterHardwareDeviceAction $action): void
    {
        $this->authorize('create', HardwareDevice::class);
        $user = auth()->user();
        if ($user === null) {
            return;
        }

        $rules = RegisterHardwareDeviceRequest::ruleSet();
        $this->validate([
            'serial_number' => $rules['serial_number'],
            'brand' => $rules['brand'],
            'registerType' => $rules['type'],
            'model' => $rules['model'],
            'sku' => $rules['sku'],
            'condition' => $rules['condition'],
            'purchase_ref' => $rules['purchase_ref'],
            'notes' => $rules['notes'],
        ]);

        try {
            $device = $action->handle(
                RegisterHardwareDeviceData::fromValidated([
                    'serial_number' => $this->serial_number,
                    'brand' => $this->brand,
                    'type' => $this->registerType,
                    'model' => $this->model,
                    'sku' => $this->sku,
                    'condition' => $this->condition,
                    'purchase_ref' => $this->purchase_ref,
                    'notes' => $this->notes,
                ]),
                (int) $user->id,
            );
        } catch (InvalidArgumentException $e) {
            $this->addError('serial_number', __('ops.errors.'.$e->getMessage()));

            return;
        }

        $this->closeRegister();
        $this->flashMessage = __('ops.flash.registered', ['serial' => $device->serial_number]);
        $this->flashType = 'success';
        $this->resetPage();
    }

    public function detectFlash(string $board, DetectUsbFlashTargetAction $detect): void
    {
        $this->authorize('flash', HardwareDevice::class);
        $checked = validator(['board' => $board], FlashUsbClockRequest::boardRules())->validate();
        $this->flashBoard = $checked['board'];
        $seen = $detect->handle($this->flashBoard);
        if ($seen->status !== 'found') {
            $this->showFlashConfirm = false;
            $this->flashMessage = __('ops.devices.flash_'.$seen->status);
            $this->flashType = 'error';

            return;
        }

        $this->flashTargetType = $seen->typeLabel;
        $this->flashTargetMac = $seen->macDisplay;
        $this->flashExpectedMac = $seen->mac;
        $this->showFlashConfirm = true;
        $this->flashMessage = null;
    }

    /**
     * De pagina flashte via de lokale USB-brug (127.0.0.1): die schrijft in de lokale
     * databank. Hier zetten we de flash op het inventarisitem van deze omgeving.
     */
    public function recordLocalFlash(string $mac, string $board, RecordHardwareDeviceFlashAction $record): void
    {
        $this->authorize('flash', HardwareDevice::class);
        $normalized = HardwareMac::normalize($mac);
        if (! in_array($board, UsbClockBridge::BOARDS, true) || ! HardwareMac::isValid($normalized)) {
            return;
        }

        $device = $record->handle((string) $normalized, $board, true, (int) auth()->id());
        $this->warnIfNotInInventory($device !== null, (string) HardwareMac::formatForDisplay($normalized));
    }

    /** Geen toestel met de MAC die esptool las: dan klopt de MAC in de inventaris niet. */
    private function warnIfNotInInventory(bool $found, string $macDisplay): void
    {
        if ($found) {
            return;
        }

        $this->flashMessage = trim((string) $this->flashMessage.' '.__('ops.devices.flash_not_in_inventory', ['mac' => $macDisplay]));
        $this->flashType = 'error';
    }

    public function cancelFlash(): void
    {
        $this->showFlashConfirm = false;
        $this->flashExpectedMac = '';
        $this->flashBoard = '';
    }

    public function confirmFlash(FlashUsbClockAction $flash, ResolveHardwareDeviceByMacAction $byMac): void
    {
        $this->authorize('flash', HardwareDevice::class);
        if (! $this->showFlashConfirm || $this->flashExpectedMac === '' || $this->flashBoard === '') {
            return;
        }

        $user = auth()->user();
        if ($user === null) {
            return;
        }

        $result = $flash->handle($this->flashExpectedMac, $this->flashBoard, (int) $user->id);
        $type = $result->typeLabel !== '' ? $result->typeLabel : $this->flashTargetType;
        $mac = $result->macDisplay !== '' ? $result->macDisplay : $this->flashTargetMac;
        $this->showFlashConfirm = false;
        $this->flashExpectedMac = '';

        if ($result->status === 'ok') {
            $this->flashMessage = __('ops.devices.flash_ok', ['type' => $type, 'mac' => $mac]);
            $this->flashType = 'success';
            $this->warnIfNotInInventory($byMac->handle($result->mac) !== null, $mac);

            return;
        }

        if ($result->status === 'failed') {
            $this->flashMessage = __('ops.devices.flash_failed', ['type' => $type, 'mac' => $mac]);
            $this->flashType = 'error';

            return;
        }

        $this->flashMessage = __('ops.devices.flash_'.$result->status);
        $this->flashType = 'error';
    }

    public function openCameraTest(int $deviceId): void
    {
        $device = HardwareDevice::query()->findOrFail($deviceId);
        $this->authorize('testCamera', $device);
        $this->closeCameraCard();

        $label = $device->serial_number;
        if ($device->model !== null && $device->model !== '') {
            $label .= ' · '.$device->model;
        }

        $this->cameraTestId = $device->id;
        $this->cameraTestLabel = $label;
    }

    public function closeCameraTest(): void
    {
        $this->cameraTestId = null;
        $this->cameraTestLabel = '';
    }

    public function openCameraCard(int $deviceId): void
    {
        $device = HardwareDevice::query()->findOrFail($deviceId);
        $this->authorize('testCamera', $device);
        $this->closeCameraTest();

        $label = $device->serial_number;
        if ($device->model !== null && $device->model !== '') {
            $label .= ' · '.$device->model;
        }

        $this->cameraCardId = $device->id;
        $this->cameraCardLabel = $label;
    }

    public function closeCameraCard(): void
    {
        $this->cameraCardId = null;
        $this->cameraCardLabel = '';
    }

    public function armBluetooth(int $deviceId, ArmHardwareBluetoothAction $arm): void
    {
        $device = HardwareDevice::query()->findOrFail($deviceId);
        $this->authorize('armBluetooth', $device);
        $arm->handle($device, (int) auth()->id());
    }

    public function retryCameraEnroll(int $deviceId, RetryCameraEnrollAction $retry): void
    {
        $device = HardwareDevice::query()->findOrFail($deviceId);
        $this->authorize('retryCameraEnroll', $device);

        try {
            $screen = $retry->handle($device, (int) auth()->id());
        } catch (InvalidArgumentException $e) {
            $this->flashMessage = __('ops.devices.'.$e->getMessage());
            $this->flashType = 'error';

            return;
        }

        $this->flashMessage = __('ops.devices.retry_done', ['screen' => $screen->serial_number]);
        $this->flashType = 'success';
    }

    public function openAssignCamera(int $deviceId): void
    {
        $device = HardwareDevice::query()->findOrFail($deviceId);
        $this->authorize('assignCamera', $device);
        $this->resetErrorBag();
        if ($device->type === HardwareDeviceType::Camera) {
            $this->assignFrom = 'camera';
            $this->assignCameraId = (string) $device->id;
            $this->assignScreenId = '';
        } else {
            $this->assignFrom = 'screen';
            $this->assignScreenId = (string) $device->id;
            $this->assignCameraId = '';
        }
    }

    public function closeAssign(): void
    {
        $this->assignFrom = '';
        $this->assignCameraId = '';
        $this->assignScreenId = '';
        $this->resetErrorBag();
    }

    public function saveAssign(AssignBoxCameraToScreenAction $assign): void
    {
        $rules = AssignBoxCameraRequest::ruleSet();
        $this->validate([
            'assignCameraId' => $rules['camera_device_id'],
            'assignScreenId' => $rules['screen_device_id'],
        ], [], [
            'assignCameraId' => __('ops.devices.assign_camera'),
            'assignScreenId' => __('ops.devices.assign_screen'),
        ]);

        $camera = HardwareDevice::query()->findOrFail((int) $this->assignCameraId);
        $screen = HardwareDevice::query()->findOrFail((int) $this->assignScreenId);
        $this->authorize('assignCamera', $camera);
        $this->authorize('assignCamera', $screen);

        try {
            $result = $assign->handle($camera, $screen, (int) auth()->id());
        } catch (InvalidArgumentException $e) {
            $code = $e->getMessage();
            $this->addError('assignCameraId', __(str_starts_with($code, 'assign_') ? 'ops.devices.'.$code : 'ops.devices.assign_failed'));

            return;
        }

        $this->closeAssign();
        $this->unlinkDeviceId = null;
        $this->flashMessage = __('ops.devices.assign_done', [
            'camera' => ListBoxCameraAssignOptionsAction::cameraName($camera->serial_number, $camera->mac),
            'place' => $result['label'],
        ]);
        $this->flashType = 'success';
    }

    public function openUnlinkCamera(int $deviceId): void
    {
        $device = HardwareDevice::query()->findOrFail($deviceId);
        $this->authorize('assignCamera', $device);
        $this->unlinkDeviceId = $device->id;
    }

    public function closeUnlinkCamera(): void
    {
        $this->unlinkDeviceId = null;
    }

    public function unlinkCamera(UnlinkHardwareCameraAction $unlink): void
    {
        if ($this->unlinkDeviceId === null) {
            return;
        }

        $device = HardwareDevice::query()->findOrFail($this->unlinkDeviceId);
        $this->authorize('assignCamera', $device);

        try {
            $unlink->handle($device, (int) auth()->id());
        } catch (InvalidArgumentException $e) {
            $this->unlinkDeviceId = null;
            $code = $e->getMessage();
            $this->flashMessage = __(str_starts_with($code, 'unlink_camera_') ? 'ops.devices.'.$code : 'ops.devices.unlink_camera_none');
            $this->flashType = 'error';

            return;
        }

        $this->unlinkDeviceId = null;
        $this->flashMessage = __('ops.devices.unlink_camera_done');
        $this->flashType = 'success';
    }

    public function requestEditCameraSnap(RequestCameraTestAction $request): void
    {
        $device = HardwareDevice::query()->findOrFail((int) $this->editDeviceId);
        $this->authorize('testCamera', $device);
        $request->handle($device, (int) auth()->id(), 'snap');
    }

    public function requestCameraTest(string $mode, RequestCameraTestAction $request): void
    {
        $device = HardwareDevice::query()->findOrFail((int) $this->cameraTestId);
        $this->authorize('testCamera', $device);
        $request->handle($device, (int) auth()->id(), $mode);
    }

    public function pullCameraCard(RequestCameraCardAction $request): void
    {
        $device = HardwareDevice::query()->findOrFail((int) $this->cameraCardId);
        $this->authorize('testCamera', $device);
        $request->handle($device, (int) auth()->id());
    }

    public function openEdit(int $deviceId): void
    {
        $device = HardwareDevice::query()->findOrFail($deviceId);
        $this->authorize('update', $device);

        $this->editDeviceId = $device->id;
        $this->editBrand = $device->brand;
        $this->editType = $device->type->value;
        $this->editModel = (string) ($device->model ?? '');
        $this->editSku = (string) ($device->sku ?? '');
        $this->editStatus = $device->status->value;
        $this->editCondition = $device->condition->value;
        $this->editPurchaseRef = (string) ($device->purchase_ref ?? '');
        $this->editNotes = (string) ($device->notes ?? '');
        $this->editMac = $device->mac !== null
            ? (string) (HardwareMac::formatForDisplay($device->mac) ?? $device->mac)
            : '';
        $this->editMacLocked = $device->mac !== null;
        $this->editMacCorrecting = false;
        $this->editTenantId = $device->tenant_id !== null ? (string) $device->tenant_id : '';
        $this->wifiSsid = (string) ($device->wifi_ssid ?? '');
        $this->wifiPassword = '';
        $this->wifiPasswordSet = $device->wifi_password !== null && $device->wifi_password !== '';
        $this->editingCamera = $device->type === HardwareDeviceType::Camera;
        $this->editIsClock = $device->type === HardwareDeviceType::ClockDisplay;
        $this->editIsTestDevice = (bool) $device->is_test_device;
        $this->editWindowFrom = (string) ($device->ota_window_from ?? '');
        $this->editWindowUntil = (string) ($device->ota_window_until ?? '');
    }

    /** "Nu bijwerken naar <versie>": in de lijst en bij Bewerken. */
    public function updateFirmwareNow(int $deviceId, UpdateDeviceFirmwareNowAction $updateNow): void
    {
        validator(['device_id' => $deviceId], UpdateDeviceFirmwareNowRequest::ruleSet())->validate();
        $device = HardwareDevice::query()->findOrFail($deviceId);
        $this->authorize('otaUpdateNow', $device);

        try {
            $rollout = $updateNow->handle($device, (int) auth()->id());
        } catch (InvalidArgumentException $e) {
            $this->flashMessage = __('ops.ota.errors.'.$e->getMessage());
            $this->flashType = 'error';

            return;
        }

        $this->flashMessage = __('ops.ota.now_requested', [
            'serial' => $device->serial_number,
            'version' => $rollout->release?->version,
        ]);
        $this->flashType = 'success';
    }

    public function startMacCorrection(): void
    {
        $device = HardwareDevice::query()->findOrFail((int) $this->editDeviceId);
        $this->authorize('correctMac', $device);
        $this->editMacCorrecting = true;
    }

    public function closeEdit(): void
    {
        $this->editMacCorrecting = false;
        $this->editDeviceId = null;
        $this->editingCamera = false;
        $this->wifiPassword = '';
        $this->resetErrorBag();
    }

    public function saveEdit(
        UpdateHardwareDeviceAction $update,
        BindHardwareDeviceMacAction $bindMac,
        AssignHardwareDeviceTenantAction $assignTenant,
        CorrectHardwareDeviceMacAction $correctMac,
        UpdateDeviceOtaSettingsAction $otaSettings,
    ): void {
        if ($this->editDeviceId === null) {
            return;
        }

        $device = HardwareDevice::query()->findOrFail($this->editDeviceId);
        $this->authorize('update', $device);
        $user = auth()->user();
        if ($user === null) {
            return;
        }

        $base = UpdateHardwareDeviceRequest::ruleSet();
        $this->validate([
            'editBrand' => $base['brand'],
            'editType' => $base['type'],
            'editModel' => $base['model'],
            'editSku' => $base['sku'],
            'editStatus' => $base['status'],
            'editCondition' => $base['condition'],
            'editPurchaseRef' => $base['purchase_ref'],
            'editNotes' => $base['notes'],
            'editMac' => ['nullable', 'string', 'max:64'],
            'editTenantId' => ['nullable', 'integer', 'exists:tenants,id'],
        ]);
        $otaRules = UpdateDeviceOtaSettingsRequest::ruleSet();
        $otaInput = [
            'is_test_device' => $this->editIsTestDevice,
            'window_from' => $this->editWindowFrom !== '' ? $this->editWindowFrom : null,
            'window_until' => $this->editWindowUntil !== '' ? $this->editWindowUntil : null,
        ];
        $otaChanged = $device->type === HardwareDeviceType::ClockDisplay && (
            $otaInput['is_test_device'] !== (bool) $device->is_test_device
            || $otaInput['window_from'] !== $device->ota_window_from
            || $otaInput['window_until'] !== $device->ota_window_until);
        if ($otaChanged) {
            $this->authorize('otaSettings', $device);
            $this->validate([
                'editIsTestDevice' => $otaRules['is_test_device'],
                'editWindowFrom' => ['nullable', 'required_with:editWindowUntil', 'date_format:H:i'],
                'editWindowUntil' => ['nullable', 'required_with:editWindowFrom', 'date_format:H:i', 'different:editWindowFrom'],
            ], [], [
                'editWindowFrom' => __('ops.ota.window_from'),
                'editWindowUntil' => __('ops.ota.window_until'),
            ]);
        }

        try {
            $update->handle(
                $device,
                UpdateHardwareDeviceData::fromValidated([
                    'brand' => $this->editBrand,
                    'type' => $this->editType,
                    'model' => $this->editModel,
                    'sku' => $this->editSku,
                    'status' => $this->editStatus,
                    'condition' => $this->editCondition,
                    'purchase_ref' => $this->editPurchaseRef,
                    'notes' => $this->editNotes,
                ]),
                (int) $user->id,
            );

            $device->refresh();

            if ($this->editMacCorrecting && $device->mac !== null
                && HardwareMac::normalize($this->editMac) !== $device->mac) {
                $this->authorize('correctMac', $device);
                $correctMac->handle($device, $this->editMac, (int) $user->id);
                $device->refresh();
            } elseif (trim($this->editMac) !== '' && $device->mac === null) {
                $this->validate(['editMac' => BindHardwareDeviceMacRequest::ruleSet()['mac']]);
                $bindMac->handle(
                    $device,
                    BindHardwareDeviceMacData::fromValidated(['mac' => $this->editMac]),
                    (int) $user->id,
                );
                $device->refresh();
            }

            $assignTenant->handle(
                $device,
                AssignHardwareDeviceTenantData::fromValidated([
                    'tenant_id' => $this->editTenantId !== '' ? (int) $this->editTenantId : null,
                ]),
                (int) $user->id,
            );

            if ($otaChanged) {
                $otaSettings->handle($device, DeviceOtaSettingsData::fromValidated($otaInput), (int) $user->id);
            }
        } catch (InvalidArgumentException $e) {
            $key = str_starts_with($e->getMessage(), 'mac_') ? 'editMac' : 'editTenantId';
            $this->addError($key, __('ops.errors.'.$e->getMessage()));

            return;
        }

        $this->closeEdit();
        $this->flashMessage = __('ops.flash.updated');
        $this->flashType = 'success';
    }

    public function render(
        ListHardwareDevicesAction $list,
        EnsureOpsPortalAction $ensurePortal,
        ResolveHardwareDevicePlacementsAction $placements,
        ListCameraPhotoUsageAction $photoUsage,
        ResolveScreenCameraPlacesAction $screenPlaces,
        ListBoxCameraAssignOptionsAction $assignOptions,
        ResolveFirmwareNowAction $resolveNow,
        UnlinkHardwareCameraAction $unlinkCameras,
        ResolveCameraStatusesAction $cameraStatuses,
    ) {
        $statusEnum = $this->status !== '' ? HardwareDeviceStatus::tryFrom($this->status) : null;
        $typeEnum = $this->type !== '' ? HardwareDeviceType::tryFrom($this->type) : null;
        $withoutTenant = $this->tenantFilter === 'none';
        $tenantId = is_numeric($this->tenantFilter) ? (int) $this->tenantFilter : null;

        $devices = $list->handle(
            search: trim($this->search),
            status: $statusEnum,
            type: $typeEnum,
            tenantId: $withoutTenant ? null : $tenantId,
            withoutTenant: $withoutTenant,
            withoutMac: $this->withoutMac,
        );

        /** @var OpsPortal $portal */
        $portal = $ensurePortal->handle();
        $portalUrl = $portal->portalUrl();

        $editDevice = $this->editDeviceId !== null
            ? HardwareDevice::query()->find($this->editDeviceId)
            : null;
        $editCameraPhotos = $editDevice !== null && $editDevice->type === HardwareDeviceType::Camera
            ? CameraCardFile::query()
                ->where('hardware_device_id', $editDevice->id)
                ->where('name', 'like', 'p____.jpg')
                ->whereNotNull('path')
                ->orderBy('name')
                ->get()
            : collect();
        $testDevice = $this->cameraTestId !== null
            ? HardwareDevice::query()->find($this->cameraTestId)
            : null;
        $testFiles = $testDevice === null
            ? collect()
            : CameraCardFile::query()
                ->where('hardware_device_id', $testDevice->id)
                ->whereIn('name', ['l0001.jpg', 's0001.jpg', 'b0001.jpg', 'b0002.jpg', 'b0003.jpg'])
                ->whereNotNull('path')
                ->orderBy('name')
                ->get();
        $cardDevice = $this->cameraCardId !== null
            ? HardwareDevice::query()->find($this->cameraCardId)
            : null;
        $cardFiles = $cardDevice === null
            ? collect()
            : CameraCardFile::query()
                ->where('hardware_device_id', $cardDevice->id)
                ->whereNotNull('path')
                ->orderBy('name')
                ->get();

        $assign = null;
        if ($this->assignFrom !== '') {
            $options = $assignOptions->handle();
            $fixed = HardwareDevice::query()->find((int) ($this->assignFrom === 'camera' ? $this->assignCameraId : $this->assignScreenId));
            $chosenScreen = $this->assignScreenId !== '' ? HardwareDevice::query()->find((int) $this->assignScreenId) : null;
            $assign = [
                'fixed' => $fixed,
                'cameras' => $options['cameras'],
                'screens' => $options['screens'],
                'places' => $options['places'],
                'cameraNames' => $options['cameraNames'],
                'screenPlace' => $chosenScreen !== null ? ($screenPlaces->handle([$chosenScreen])[$chosenScreen->id] ?? null) : null,
            ];
        }

        // "Nu bijwerken": vaste queries voor de hele pagina (geen N+1).
        $clocks = $devices->getCollection()->filter(fn (HardwareDevice $d): bool => $d->type === HardwareDeviceType::ClockDisplay);
        if ($editDevice !== null && $editDevice->type === HardwareDeviceType::ClockDisplay && ! $clocks->contains('id', $editDevice->id)) {
            $clocks->push($editDevice->load('otaRollout'));
        }
        $updateNow = $resolveNow->handle($clocks);

        return view('livewire.platform.devices', [
            'devices' => $devices,
            'updateNow' => $updateNow,
            'editSerial' => (string) ($editDevice?->serial_number ?? ''),
            'screenCameras' => $screenPlaces->handle($devices->getCollection()),
            'unlinkableCameras' => $unlinkCameras->deviceIds($devices->getCollection()),
            'cameraStatuses' => $cameraStatuses->handle($devices->getCollection()),
            'assign' => $assign,
            'placements' => $placements->handle($devices->getCollection()),
            'editCameraPull' => (string) ($editDevice?->card_pull ?? ''),
            'editCameraPhotos' => $editCameraPhotos,
            'cameraTestFiles' => $testFiles,
            'cameraTestPull' => (string) ($testDevice?->card_pull ?? ''),
            // Ingeschreven camera in de doos: Foto (grote beeld), niet het oude wachten op een gezicht.
            'cameraTestBox' => $testDevice !== null && RequestCameraTestAction::isBoxCamera($testDevice),
            'cameraTestLastSeen' => $testDevice?->last_seen_at?->diffForHumans(),
            // De camera vraagt elke 2 s op; 20 s stil met een open opdracht = ze reageert niet.
            'cameraTestSilent' => $testDevice !== null
                && in_array($testDevice->card_pull, ['snap', 'look', 'arm'], true)
                && ($testDevice->last_seen_at === null || $testDevice->last_seen_at->lt(now()->subSeconds(20))),
            'cameraCardFiles' => $cardFiles,
            'cameraCardPulling' => $cardDevice?->card_pull === 'files',
            'cameraCardMacMissing' => $cardDevice !== null && ! HardwareMac::isValid(HardwareMac::normalize($cardDevice->mac)),
            'tenants' => Tenant::query()->orderBy('name')->get(['id', 'name']),
            'statuses' => HardwareDeviceStatus::cases(),
            'types' => HardwareDeviceType::cases(),
            'conditions' => HardwareDeviceCondition::cases(),
            'opsPortalUrl' => $portalUrl,
            'opsQrSvg' => QrSvg::svg($portalUrl, 240),
            'photoUsage' => $photoUsage->handle(),
        ]);
    }

    private function resetRegisterForm(): void
    {
        $this->serial_number = '';
        $this->brand = 'Seeed';
        $this->registerType = HardwareDeviceType::ClockDisplay->value;
        $this->model = 'Indicator D1';
        $this->sku = '';
        $this->condition = HardwareDeviceCondition::New->value;
        $this->purchase_ref = '';
        $this->notes = '';
        $this->resetErrorBag();
    }
}
