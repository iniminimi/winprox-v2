<?php

declare(strict_types=1);

namespace App\Actions\Ota;

use App\Actions\Audit\LogAuditAction;
use App\Actions\Ops\RecordHardwareDeviceEventAction;
use App\Enums\HardwareDeviceEventType;
use App\Enums\OtaDeviceState;
use App\Models\HardwareDevice;
use InvalidArgumentException;

/**
 * "Terug naar vorige versie": de volgende ping vraagt de prikklok om naar de
 * andere plaats te wisselen. Alleen voor de versie die nu draait (geen heen-en-weer).
 * Het toestel verlaat ook zijn uitrol, anders kreeg het die versie 's nachts opnieuw.
 */
final class RequestDeviceOtaRollbackAction
{
    public function __construct(
        private LogAuditAction $audit,
        private RecordHardwareDeviceEventAction $events,
    ) {}

    public function handle(HardwareDevice $device, int $actorUserId): HardwareDevice
    {
        if (! $device->otaCapable() || $device->firmware_version === null) {
            throw new InvalidArgumentException('ota_rollback_unavailable');
        }

        $device->forceFill([
            'ota_rollback_requested_at' => now(),
            'ota_rollback_from' => $device->firmware_version,
            'ota_state' => OtaDeviceState::RollbackRequested->value,
            'ota_rollout_id' => null,
        ])->save();

        $this->events->handle($device, HardwareDeviceEventType::OtaRollbackRequested, $actorUserId, payload: [
            'from' => $device->firmware_version,
            'to' => $device->ota_previous_version,
        ]);

        $this->audit->handle(
            userId: $actorUserId,
            tenantId: null,
            action: 'hardware_device.ota_rollback_requested',
            modelType: HardwareDevice::class,
            modelId: (int) $device->id,
            payload: [
                'name' => $device->serial_number,
                'from' => $device->firmware_version,
                'to' => $device->ota_previous_version,
            ],
        );

        return $device;
    }
}
