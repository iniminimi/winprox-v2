<?php

declare(strict_types=1);

namespace App\Actions\Ota;

use App\Actions\Audit\LogAuditAction;
use App\Data\Ota\DeviceOtaSettingsData;
use App\Enums\HardwareDeviceType;
use App\Models\HardwareDevice;
use InvalidArgumentException;

/**
 * Per prikklok: vinkje testtoestel (fase 1 van elke uitrol) en een eigen tijdvenster
 * voor prikklokken die 's nachts geen stroom hebben. Leeg venster = het gewone nachtvenster.
 */
final class UpdateDeviceOtaSettingsAction
{
    public function __construct(private LogAuditAction $audit) {}

    public function handle(HardwareDevice $device, DeviceOtaSettingsData $data, int $actorUserId): HardwareDevice
    {
        if ($device->type !== HardwareDeviceType::ClockDisplay) {
            throw new InvalidArgumentException('ota_device_invalid');
        }

        $device->forceFill([
            'is_test_device' => $data->isTestDevice,
            'ota_window_from' => $data->windowFrom,
            'ota_window_until' => $data->windowUntil,
        ])->save();

        $this->audit->handle(
            userId: $actorUserId,
            tenantId: null,
            action: 'hardware_device.ota_settings_updated',
            modelType: HardwareDevice::class,
            modelId: (int) $device->id,
            payload: [
                'name' => $device->serial_number,
                'is_test_device' => $data->isTestDevice,
                'window' => $data->windowFrom !== null ? $data->windowFrom.'-'.$data->windowUntil : null,
            ],
        );

        return $device;
    }
}
