<?php

declare(strict_types=1);

namespace App\Livewire\Platform;

use App\Actions\Ota\ApproveFirmwareReleaseAction;
use App\Actions\Ota\CreateFirmwareUploadKeyAction;
use App\Actions\Ota\ListOtaOverviewAction;
use App\Actions\Ota\RejectFirmwareReleaseAction;
use App\Actions\Ota\RequestDeviceOtaRollbackAction;
use App\Actions\Ota\RevokeFirmwareUploadKeysAction;
use App\Actions\Ota\SetFirmwareBatchSizeAction;
use App\Actions\Ota\SetFirmwareUpdatesStoppedAction;
use App\Actions\Ota\StopFirmwareRolloutAction;
use App\Actions\Ota\StoreFirmwareReleaseAction;
use App\Actions\Ota\UpdateDeviceOtaSettingsAction;
use App\Data\Ota\ApproveFirmwareReleaseData;
use App\Data\Ota\DeviceOtaSettingsData;
use App\Data\Ota\StoreFirmwareReleaseData;
use App\Enums\FirmwareRolloutMode;
use App\Http\Requests\Ota\ApproveFirmwareReleaseRequest;
use App\Http\Requests\Ota\RejectFirmwareReleaseRequest;
use App\Http\Requests\Ota\SetFirmwareBatchSizeRequest;
use App\Http\Requests\Ota\StoreFirmwareReleaseRequest;
use App\Http\Requests\Ota\UpdateDeviceOtaSettingsRequest;
use App\Models\FirmwareRelease;
use App\Models\FirmwareRollout;
use App\Models\HardwareDevice;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Arr;
use InvalidArgumentException;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Platform > Toestellen: updates op afstand (OTA) voor prikklokken.
 * Nieuwe versies komen via sign_release.py --upload (of dit formulier) binnen als
 * "wacht op goedkeuring"; alleen de superuser keurt goed (met tijdstip) of wijst af.
 * Dun: valideren (Form Requests) → één Action → tonen. Alleen superuser (policies).
 */
class FirmwareUpdates extends Component
{
    use AuthorizesRequests;
    use WithFileUploads;

    public ?TemporaryUploadedFile $firmware = null;

    public ?TemporaryUploadedFile $manifest = null;

    /** Versie waarvan het goedkeur- of afwijsvenster open staat. */
    public ?int $reviewId = null;

    public string $mode = FirmwareRolloutMode::Tonight->value;

    public ?string $date = null;

    public ?string $time = null;

    public string $reason = '';

    public ?int $batch_size = null;

    /** Prikklok waarvan het tijdvenster bewerkt wordt. */
    public ?int $windowDeviceId = null;

    public ?string $window_from = null;

    public ?string $window_until = null;

    /** Nieuwe uploadsleutel: alleen één keer zichtbaar. */
    public ?string $newUploadKey = null;

    public ?string $message = null;

    public string $messageType = 'success';

    public function mount(): void
    {
        $this->authorize('viewAny', FirmwareRelease::class);
    }

    /** Bewust niet `upload`: dat botst met Livewire's ingebouwde $wire.upload() voor bestanden. */
    public function storeRelease(StoreFirmwareReleaseAction $store): void
    {
        $this->authorize('create', FirmwareRelease::class);
        $this->validate(StoreFirmwareReleaseRequest::ruleSet());

        // Verkeerd bestand (bv. flash.json of een oude handtekening): één duidelijke melding.
        $manifest = StoreFirmwareReleaseRequest::decodeManifest((string) $this->manifest->get());
        if ($manifest === null) {
            $this->addError('manifest', __('ops.ota.errors.ota_manifest_invalid'));

            return;
        }

        try {
            $release = $store->handle(
                StoreFirmwareReleaseData::fromManifest($manifest),
                (string) $this->firmware->get(),
                (int) auth()->id(),
            );
        } catch (InvalidArgumentException $e) {
            $this->addError('firmware', __('ops.ota.errors.'.$e->getMessage()));

            return;
        }

        $this->reset(['firmware', 'manifest']);
        $this->say(__('ops.ota.uploaded', ['release' => $release->variant->label().' '.$release->version]));
    }

    public function openReview(int $releaseId): void
    {
        $this->authorize('approve', FirmwareRelease::query()->findOrFail($releaseId));
        $this->resetErrorBag();
        $this->reviewId = $releaseId;
        $this->mode = FirmwareRolloutMode::Tonight->value;
        $this->date = now()->timezone('Europe/Brussels')->format('Y-m-d');
        $this->time = '02:00';
        $this->reason = '';
    }

    public function closeReview(): void
    {
        $this->reset(['reviewId', 'reason']);
        $this->resetErrorBag();
    }

    public function approve(ApproveFirmwareReleaseAction $approve): void
    {
        $release = FirmwareRelease::query()->findOrFail((int) $this->reviewId);
        $this->authorize('approve', $release);
        $validated = $this->validate(ApproveFirmwareReleaseRequest::ruleSet());

        try {
            $rollout = $approve->handle($release, ApproveFirmwareReleaseData::fromValidated($validated), (int) auth()->id());
        } catch (InvalidArgumentException $e) {
            $this->addError('mode', __('ops.ota.errors.'.$e->getMessage()));

            return;
        }

        $this->closeReview();
        $this->say(__('ops.ota.approved', [
            'release' => $release->variant->label().' '.$release->version,
            'when' => $rollout->starts_at?->timezone('Europe/Brussels')->format('d/m/Y H:i'),
        ]));
    }

    public function reject(RejectFirmwareReleaseAction $reject): void
    {
        $release = FirmwareRelease::query()->findOrFail((int) $this->reviewId);
        $this->authorize('approve', $release);
        $validated = $this->validate(RejectFirmwareReleaseRequest::ruleSet());

        try {
            $reject->handle($release, (string) $validated['reason'], (int) auth()->id());
        } catch (InvalidArgumentException $e) {
            $this->addError('reason', __('ops.ota.errors.'.$e->getMessage()));

            return;
        }

        $this->closeReview();
        $this->say(__('ops.ota.rejected', ['release' => $release->variant->label().' '.$release->version]), 'error');
    }

    public function stopRollout(int $rolloutId, StopFirmwareRolloutAction $stop): void
    {
        $rollout = FirmwareRollout::query()->with('release')->findOrFail($rolloutId);
        $this->authorize('rollout', $rollout->release);

        $stop->handle($rollout, (int) auth()->id(), __('ops.ota.stopped_by_hand'));
        $this->say(__('ops.ota.rollout_stopped'));
    }

    public function setStopped(bool $stopped, SetFirmwareUpdatesStoppedAction $set): void
    {
        $this->authorize('stopAll', FirmwareRelease::class);

        $set->handle($stopped, (int) auth()->id());
        $this->say($stopped ? __('ops.ota.all_stopped') : __('ops.ota.all_resumed'), $stopped ? 'error' : 'success');
    }

    public function saveBatchSize(SetFirmwareBatchSizeAction $set): void
    {
        $this->authorize('manageUploadKey', FirmwareRelease::class);
        $validated = $this->validate(SetFirmwareBatchSizeRequest::ruleSet());

        $set->handle((int) $validated['batch_size'], (int) auth()->id());
        $this->batch_size = null;
        $this->say(__('ops.ota.batch_size_saved'));
    }

    public function createUploadKey(CreateFirmwareUploadKeyAction $create): void
    {
        $this->authorize('manageUploadKey', FirmwareRelease::class);

        $this->newUploadKey = $create->handle(auth()->user());
        $this->say(__('ops.ota.upload_key_created'));
    }

    public function revokeUploadKeys(RevokeFirmwareUploadKeysAction $revoke): void
    {
        $this->authorize('manageUploadKey', FirmwareRelease::class);

        $revoke->handle((int) auth()->id());
        $this->newUploadKey = null;
        $this->say(__('ops.ota.upload_key_revoked'), 'error');
    }

    public function toggleTestDevice(int $deviceId, UpdateDeviceOtaSettingsAction $update): void
    {
        $device = HardwareDevice::query()->findOrFail($deviceId);
        $this->authorize('otaSettings', $device);

        $update->handle($device, new DeviceOtaSettingsData(
            isTestDevice: ! $device->is_test_device,
            windowFrom: $device->ota_window_from,
            windowUntil: $device->ota_window_until,
        ), (int) auth()->id());
    }

    public function editWindow(int $deviceId): void
    {
        $device = HardwareDevice::query()->findOrFail($deviceId);
        $this->authorize('otaSettings', $device);
        $this->resetErrorBag();
        $this->windowDeviceId = $deviceId;
        $this->window_from = $device->ota_window_from;
        $this->window_until = $device->ota_window_until;
    }

    public function saveWindow(UpdateDeviceOtaSettingsAction $update): void
    {
        $device = HardwareDevice::query()->findOrFail((int) $this->windowDeviceId);
        $this->authorize('otaSettings', $device);
        // Het vinkje testtoestel staat apart (toggleTestDevice); hier alleen het venster.
        $validated = $this->validate(Arr::except(UpdateDeviceOtaSettingsRequest::ruleSet(), ['is_test_device']));

        $update->handle($device, DeviceOtaSettingsData::fromValidated([
            ...$validated,
            'is_test_device' => $device->is_test_device,
        ]), (int) auth()->id());

        $this->reset(['windowDeviceId', 'window_from', 'window_until']);
        $this->say(__('ops.ota.window_saved', ['serial' => $device->serial_number]));
    }

    public function cancelWindow(): void
    {
        $this->reset(['windowDeviceId', 'window_from', 'window_until']);
        $this->resetErrorBag();
    }

    public function rollback(int $deviceId, RequestDeviceOtaRollbackAction $rollback): void
    {
        $device = HardwareDevice::query()->findOrFail($deviceId);
        $this->authorize('otaRollback', $device);

        try {
            $rollback->handle($device, (int) auth()->id());
        } catch (InvalidArgumentException $e) {
            $this->say(__('ops.ota.errors.'.$e->getMessage()), 'error');

            return;
        }

        $this->say(__('ops.ota.rollback_requested', ['serial' => $device->serial_number]));
    }

    public function render(ListOtaOverviewAction $overview): View
    {
        return view('livewire.platform.firmware-updates', $overview->handle());
    }

    private function say(string $message, string $type = 'success'): void
    {
        $this->message = $message;
        $this->messageType = $type;
    }
}
