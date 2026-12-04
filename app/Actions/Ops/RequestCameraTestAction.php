<?php

declare(strict_types=1);

namespace App\Actions\Ops;

use App\Actions\Audit\LogAuditAction;
use App\Enums\HardwareDeviceType;
use App\Models\Camera;
use App\Models\CameraCardFile;
use App\Models\HardwareDevice;
use App\Support\Ops\HardwareMac;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

final class RequestCameraTestAction
{
    public function __construct(private LogAuditAction $audit) {}

    public function handle(HardwareDevice $device, int $actorUserId, string $mode): HardwareDevice
    {
        if ($device->type !== HardwareDeviceType::Camera || ! in_array($mode, ['snap', 'look', 'arm'], true)) {
            throw ValidationException::withMessages([
                'cameraTest' => [__('ops.devices.wifi_snap_failed')],
            ]);
        }

        $mac = HardwareMac::normalize($device->mac);
        if (! HardwareMac::isValid($mac)) {
            throw ValidationException::withMessages([
                'cameraTest' => [__('ops.devices.camera_card_no_mac')],
            ]);
        }

        // Camera in de doos (ingeschreven): 'arm' schakelt naar het kleine beeld en wacht op
        // een gezicht voor de SD-kaart. Dat vindt naast het personenmodel geen intern
        // geheugen en geeft nooit een foto. Zij krijgt 'snap': het grote beeld meteen.
        if ($mode === 'arm' && self::isBoxCamera($device)) {
            $mode = 'snap';
        }

        $names = match ($mode) {
            'snap' => ['s0001.jpg'],
            'look' => ['l0001.jpg'],
            default => ['b0001.jpg', 'b0002.jpg', 'b0003.jpg'],
        };

        CameraCardFile::query()
            ->where('hardware_device_id', $device->id)
            ->whereIn('name', $names)
            ->get()
            ->each(function (CameraCardFile $file): void {
                if ($file->path !== null && $file->path !== '') {
                    Storage::disk('local')->delete($file->path);
                }
                $file->delete();
            });

        $device->card_pull = $mode;
        $device->save();

        $this->audit->handle(
            userId: $actorUserId,
            tenantId: null,
            action: 'hardware_device.camera_test_requested',
            modelType: HardwareDevice::class,
            modelId: (int) $device->id,
            payload: [
                'serial_number' => $device->serial_number,
                'mac' => $mac,
                'mode' => $mode,
            ],
        );

        return $device;
    }

    /** Ingeschreven camera in de doos: een Camera-rij met deze MAC, sleutel en token. */
    public static function isBoxCamera(HardwareDevice $device): bool
    {
        $mac = HardwareMac::normalize($device->mac);
        if (! HardwareMac::isValid($mac)) {
            return false;
        }

        return Camera::query()
            ->withoutGlobalScopes()
            ->where('device_hint', $mac)
            ->whereNotNull('key_fingerprint')
            ->whereNotNull('token_hash')
            ->exists();
    }
}
