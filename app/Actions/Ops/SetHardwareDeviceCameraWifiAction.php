<?php

declare(strict_types=1);

namespace App\Actions\Ops;

use App\Actions\Audit\LogAuditAction;
use App\Enums\HardwareDeviceType;
use App\Models\HardwareDevice;
use Illuminate\Validation\ValidationException;

final class SetHardwareDeviceCameraWifiAction
{
    public function __construct(private LogAuditAction $audit) {}

    public function handle(HardwareDevice $device, string $ssid, string $password, int $actorUserId): HardwareDevice
    {
        if ($device->type !== HardwareDeviceType::Camera) {
            throw ValidationException::withMessages([
                'wifiSsid' => [__('ops.devices.wifi_camera_only')],
            ]);
        }

        $ssid = trim($ssid);
        if ($ssid === '' || strlen($ssid) > 32) {
            throw ValidationException::withMessages([
                'wifiSsid' => [__('ops.devices.wifi_ssid_invalid')],
            ]);
        }

        if ($password !== '') {
            if (strlen($password) < 8 || strlen($password) > 63) {
                throw ValidationException::withMessages([
                    'wifiPassword' => [__('ops.devices.wifi_password_invalid')],
                ]);
            }
        } elseif ($device->wifi_password === null || $device->wifi_password === '') {
            throw ValidationException::withMessages([
                'wifiPassword' => [__('ops.devices.wifi_password_invalid')],
            ]);
        }

        $device->wifi_ssid = $ssid;
        if ($password !== '') {
            $device->wifi_password = $password;
        }
        $device->save();

        $this->audit->handle(
            userId: $actorUserId,
            tenantId: null,
            action: 'hardware_device.camera_wifi_updated',
            modelType: HardwareDevice::class,
            modelId: (int) $device->id,
            payload: [
                'serial_number' => $device->serial_number,
                'ssid' => $ssid,
            ],
        );

        return $device;
    }
}
