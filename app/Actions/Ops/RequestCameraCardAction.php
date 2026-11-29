<?php

declare(strict_types=1);

namespace App\Actions\Ops;

use App\Actions\Audit\LogAuditAction;
use App\Enums\HardwareDeviceType;
use App\Models\CameraCardFile;
use App\Models\HardwareDevice;
use App\Support\Ops\HardwareMac;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

final class RequestCameraCardAction
{
    public function __construct(private LogAuditAction $audit) {}

    public function handle(HardwareDevice $device, int $actorUserId): HardwareDevice
    {
        if ($device->type !== HardwareDeviceType::Camera) {
            throw ValidationException::withMessages([
                'cameraCard' => [__('ops.devices.camera_card_no_mac')],
            ]);
        }

        $mac = HardwareMac::normalize($device->mac);
        if (! HardwareMac::isValid($mac)) {
            throw ValidationException::withMessages([
                'cameraCard' => [__('ops.devices.camera_card_no_mac')],
            ]);
        }

        $device->card_pull = 'files';
        $device->save();

        CameraCardFile::query()
            ->where('hardware_device_id', $device->id)
            ->get()
            ->each(function (CameraCardFile $file): void {
                if ($file->path !== null && $file->path !== '') {
                    Storage::disk('local')->delete($file->path);
                }
                $file->path = null;
                $file->save();
            });

        $this->audit->handle(
            userId: $actorUserId,
            tenantId: null,
            action: 'hardware_device.camera_card_requested',
            modelType: HardwareDevice::class,
            modelId: (int) $device->id,
            payload: [
                'serial_number' => $device->serial_number,
                'mac' => $mac,
            ],
        );

        return $device;
    }
}
