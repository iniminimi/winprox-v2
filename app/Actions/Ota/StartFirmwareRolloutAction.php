<?php

declare(strict_types=1);

namespace App\Actions\Ota;

use App\Actions\Audit\LogAuditAction;
use App\Enums\FirmwareRolloutStatus;
use App\Enums\HardwareDeviceType;
use App\Enums\OtaDeviceState;
use App\Models\FirmwareRelease;
use App\Models\FirmwareRollout;
use App\Models\HardwareDevice;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Start een uitrol van één release naar een gekozen groepje prikklokken.
 * Alleen prikklokken die al OTA-firmware draaien (ota_0/ota_1) met dezelfde variant.
 */
final class StartFirmwareRolloutAction
{
    public function __construct(private LogAuditAction $audit) {}

    /**
     * @param  list<int>  $deviceIds
     */
    public function handle(FirmwareRelease $release, array $deviceIds, int $actorUserId): FirmwareRollout
    {
        $deviceIds = array_values(array_unique(array_map('intval', $deviceIds)));
        if ($deviceIds === []) {
            throw new InvalidArgumentException('ota_no_devices');
        }

        $devices = HardwareDevice::query()
            ->whereIn('id', $deviceIds)
            ->where('type', HardwareDeviceType::ClockDisplay->value)
            ->get();
        if ($devices->count() !== count($deviceIds)) {
            throw new InvalidArgumentException('ota_device_invalid');
        }
        foreach ($devices as $device) {
            if (! $device->otaCapable() || $device->ota_variant !== $release->variant->value) {
                throw new InvalidArgumentException('ota_device_variant');
            }
        }

        return DB::transaction(function () use ($release, $devices, $actorUserId): FirmwareRollout {
            $rollout = FirmwareRollout::query()->create([
                'firmware_release_id' => $release->id,
                'status' => FirmwareRolloutStatus::Active->value,
                'started_by' => $actorUserId,
            ]);

            HardwareDevice::query()->whereIn('id', $devices->pluck('id'))->update([
                'ota_rollout_id' => $rollout->id,
                'ota_state' => OtaDeviceState::Waiting->value,
                'ota_rollback_requested_at' => null,
                'ota_rollback_from' => null,
            ]);

            $this->audit->handle(
                userId: $actorUserId,
                tenantId: null,
                action: 'firmware.rollout_started',
                modelType: FirmwareRollout::class,
                modelId: (int) $rollout->id,
                payload: [
                    'name' => $release->variant->label().' '.$release->version,
                    'release_id' => $release->id,
                    'devices' => $devices->pluck('serial_number')->values()->all(),
                ],
            );

            return $rollout;
        });
    }
}
