<?php

declare(strict_types=1);

namespace App\Livewire\Platform;

use App\Actions\Ops\ResolveCameraStatusesAction;
use App\Models\HardwareDevice;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Wifi-status van één camera in Platform > Toestellen. Pollt apart, zodat
 * alleen deze regel ververst en je live ziet dat de camera op wifi komt.
 */
class CameraWifiStatus extends Component
{
    use AuthorizesRequests;

    #[Locked]
    public int $deviceId;

    public function mount(int $deviceId): void
    {
        $this->authorize('viewAny', HardwareDevice::class);
        $this->deviceId = $deviceId;
    }

    public function render(ResolveCameraStatusesAction $statuses)
    {
        $this->authorize('viewAny', HardwareDevice::class);
        $device = HardwareDevice::query()->find($this->deviceId);

        return view('livewire.platform.camera-wifi-status', [
            'state' => $device !== null ? ($statuses->handle([$device])[$device->id] ?? null) : null,
        ]);
    }
}
