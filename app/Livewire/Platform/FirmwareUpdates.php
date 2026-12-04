<?php

declare(strict_types=1);

namespace App\Livewire\Platform;

use App\Actions\Ota\ListOtaOverviewAction;
use App\Actions\Ota\RequestDeviceOtaRollbackAction;
use App\Actions\Ota\SetFirmwareUpdatesStoppedAction;
use App\Actions\Ota\StartFirmwareRolloutAction;
use App\Actions\Ota\StopFirmwareRolloutAction;
use App\Actions\Ota\StoreFirmwareReleaseAction;
use App\Data\Ota\StoreFirmwareReleaseData;
use App\Http\Requests\Ota\StartFirmwareRolloutRequest;
use App\Http\Requests\Ota\StoreFirmwareReleaseRequest;
use App\Models\FirmwareRelease;
use App\Models\FirmwareRollout;
use App\Models\HardwareDevice;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Platform > Toestellen: updates op afstand (OTA) voor prikklokken.
 * Dun: valideren (Form Requests) → één Action → tonen. Alleen superuser (policies).
 */
class FirmwareUpdates extends Component
{
    use AuthorizesRequests;
    use WithFileUploads;

    public ?TemporaryUploadedFile $firmware = null;

    public ?TemporaryUploadedFile $manifest = null;

    public ?int $release_id = null;

    /** @var list<int> */
    public array $device_ids = [];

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
        $raw = (string) $this->manifest->get();
        // BOM of Windows-regeleinden mogen een geldig manifest niet doen falen.
        $manifest = json_decode(trim(preg_replace('/^\xEF\xBB\xBF/', '', $raw) ?? ''), true);
        $check = Validator::make(is_array($manifest) ? $manifest : [], StoreFirmwareReleaseRequest::manifestRules());
        if ($check->fails()) {
            Log::warning('ota.manifest_invalid', [
                'bytes' => strlen($raw),
                // Geen inhoud loggen (§16): alleen vorm en welke velden faalden.
                'bom' => str_starts_with($raw, "\xEF\xBB\xBF"),
                'json_error' => json_last_error_msg(),
                'failed_fields' => $check->errors()->keys(),
            ]);
            $this->addError('manifest', __('ops.ota.errors.ota_manifest_invalid'));

            return;
        }

        try {
            $release = $store->handle(
                StoreFirmwareReleaseData::fromManifest($check->validated()),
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

    public function startRollout(StartFirmwareRolloutAction $start): void
    {
        $validated = $this->validate(StartFirmwareRolloutRequest::ruleSet());
        $release = FirmwareRelease::query()->findOrFail((int) $validated['release_id']);
        $this->authorize('rollout', $release);

        try {
            $start->handle($release, array_map('intval', $validated['device_ids']), (int) auth()->id());
        } catch (InvalidArgumentException $e) {
            $this->addError('device_ids', __('ops.ota.errors.'.$e->getMessage()));

            return;
        }

        $this->reset(['release_id', 'device_ids']);
        $this->say(__('ops.ota.rollout_started', ['release' => $release->variant->label().' '.$release->version]));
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
