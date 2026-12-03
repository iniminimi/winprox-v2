<?php

declare(strict_types=1);

namespace App\Actions\Ops;

use App\Actions\Audit\LogAuditAction;
use App\Enums\HardwareDeviceEventType;
use App\Models\HardwareDevice;
use App\Support\Ops\HardwareMac;

/**
 * Een USB-flash vastleggen op het inventarisitem met die MAC (de wifi-MAC die
 * esptool leest). Geslaagd: flashed_at = nu. Geen toestel met die MAC: null,
 * zodat de pagina kan zeggen dat de MAC in de inventaris niet klopt.
 */
final class RecordHardwareDeviceFlashAction
{
    public function __construct(
        private ResolveHardwareDeviceByMacAction $byMac,
        private RecordHardwareDeviceEventAction $events,
        private LogAuditAction $audit,
    ) {}

    public function handle(string $mac, string $board, bool $ok, ?int $actorUserId): ?HardwareDevice
    {
        $normalized = HardwareMac::normalize($mac);
        $device = HardwareMac::isValid($normalized) ? $this->byMac->handle($normalized) : null;

        if ($device !== null) {
            if ($ok) {
                $device->flashed_at = now();
                $device->save();
            }

            $this->events->handle(
                device: $device,
                type: HardwareDeviceEventType::Flashed,
                actorUserId: $actorUserId,
                payload: ['mac' => $normalized, 'board' => $board, 'ok' => $ok],
            );
        }

        $this->audit->handle(
            userId: $actorUserId,
            tenantId: $device?->tenant_id !== null ? (int) $device->tenant_id : null,
            action: $ok ? 'hardware_device.flashed' : 'hardware_device.flash_failed',
            modelType: $device !== null ? $device::class : null,
            modelId: $device !== null ? (int) $device->id : null,
            payload: ['mac' => $normalized, 'board' => $board],
        );

        return $device;
    }
}
