<?php

declare(strict_types=1);

namespace App\Actions\Ops;

use App\Actions\Audit\LogAuditAction;
use App\Enums\HardwareDeviceEventType;
use App\Models\HardwareDevice;
use App\Support\Ops\HardwareMac;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Superuser: een verkeerd ingevulde MAC vervangen door de echte wifi-MAC.
 * Een toestel vindt WinProx alleen met die MAC (inschrijven, polls, cameratest).
 */
final class CorrectHardwareDeviceMacAction
{
    public function __construct(
        private RecordHardwareDeviceEventAction $recordEvent,
        private LogAuditAction $audit,
    ) {}

    public function handle(HardwareDevice $device, string $mac, int $actorUserId): HardwareDevice
    {
        $new = HardwareMac::normalize($mac);
        if (! HardwareMac::isValid($new)) {
            throw new InvalidArgumentException('mac_invalid');
        }
        // Bit 0 van de eerste byte = multicast: nooit de wifi-MAC van een toestel.
        if ((hexdec(substr((string) $new, 0, 2)) & 1) === 1) {
            throw new InvalidArgumentException('mac_not_unicast');
        }

        return DB::transaction(function () use ($device, $new, $actorUserId) {
            $locked = HardwareDevice::query()->whereKey($device->id)->lockForUpdate()->first();
            if ($locked === null) {
                throw new InvalidArgumentException('device_not_found');
            }

            $old = $locked->mac;
            if ($old === $new) {
                return $locked;
            }

            $taken = HardwareDevice::query()
                ->where('mac', $new)
                ->where('id', '!=', $locked->id)
                ->lockForUpdate()
                ->exists();
            if ($taken) {
                throw new InvalidArgumentException('mac_already_linked');
            }

            $locked->update([
                'mac' => $new,
                'mac_set_at' => now(),
            ]);

            $this->recordEvent->handle(
                device: $locked,
                type: HardwareDeviceEventType::MacCorrected,
                actorUserId: $actorUserId,
                payload: ['old_mac' => $old, 'mac' => $new],
            );

            $this->audit->handle(
                userId: $actorUserId,
                tenantId: $locked->tenant_id !== null ? (int) $locked->tenant_id : null,
                action: 'hardware_device.mac_corrected',
                modelType: HardwareDevice::class,
                modelId: (int) $locked->id,
                payload: [
                    'serial_number' => $locked->serial_number,
                    'old_mac' => $old,
                    'mac' => $new,
                ],
            );

            return $locked->fresh();
        });
    }
}
