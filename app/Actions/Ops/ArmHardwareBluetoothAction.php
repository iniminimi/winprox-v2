<?php

declare(strict_types=1);

namespace App\Actions\Ops;

use App\Actions\Audit\LogAuditAction;
use App\Enums\HardwareDeviceType;
use App\Models\HardwareDevice;
use App\Support\Ops\HardwareMac;
use Illuminate\Validation\ValidationException;

final class ArmHardwareBluetoothAction
{
    public function __construct(private LogAuditAction $audit) {}

    public function handle(HardwareDevice $device, int $actorUserId): HardwareDevice
    {
        if (! in_array($device->type, [HardwareDeviceType::ClockDisplay, HardwareDeviceType::Camera], true)) {
            throw ValidationException::withMessages([
                'bluetooth' => [__('ops.devices.bluetooth_only')],
            ]);
        }

        $device->ble_until = now()->addSeconds(60);
        $device->save();

        $this->audit->handle(
            userId: $actorUserId,
            tenantId: null,
            action: 'hardware_device.bluetooth_armed',
            modelType: HardwareDevice::class,
            modelId: (int) $device->id,
            payload: [
                'serial_number' => $device->serial_number,
                'type' => $device->type->value,
            ],
        );

        return $device;
    }

    public function armed(string $mac): bool
    {
        $normalized = HardwareMac::normalize($mac);
        if (! HardwareMac::isValid($normalized)) {
            return false;
        }

        return HardwareDevice::query()
            ->where('mac', $normalized)
            ->whereIn('type', [HardwareDeviceType::ClockDisplay->value, HardwareDeviceType::Camera->value])
            ->where('ble_until', '>', now())
            ->exists();
    }
}
