<?php

declare(strict_types=1);

namespace App\Actions\Ota;

use App\Actions\Audit\LogAuditAction;
use App\Enums\FirmwareRolloutMode;
use App\Enums\FirmwareRolloutStatus;
use App\Enums\OtaDeviceState;
use App\Models\FirmwareRollout;
use App\Models\HardwareDevice;
use App\Support\Ota\OtaSchedule;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * "Nu bijwerken naar <versie>" voor één prikklok (superuser, één klik).
 * De prikklok krijgt de nieuwste goedgekeurde versie van haar variant bij haar volgende
 * melding, de hele dag (niet wachten op de nacht). De prikklok zelf werkt nog altijd niet
 * bij tijdens het inklokken, toont de schermmelding en keert vanzelf terug als het misloopt.
 * Geen groepsuitrol: een eigen uitrol met mode device, zichtbaar in het overzicht en de audit-log.
 * Weigert met een code (ota_now_<reden>) als ResolveFirmwareNowAction geen knop toont.
 */
final class UpdateDeviceFirmwareNowAction
{
    public function __construct(
        private ResolveFirmwareNowAction $resolve,
        private LogAuditAction $audit,
    ) {}

    public function handle(HardwareDevice $device, int $actorUserId): FirmwareRollout
    {
        $device->loadMissing('otaRollout');
        $option = $this->resolve->handle([$device])[$device->id];
        if ($option['reason'] !== null || $option['release'] === null) {
            throw new InvalidArgumentException('ota_now_'.($option['reason'] ?? 'no_release'));
        }
        $release = $option['release'];
        $now = now();

        return DB::transaction(function () use ($device, $release, $actorUserId, $now): FirmwareRollout {
            $rollout = FirmwareRollout::query()->create([
                'firmware_release_id' => $release->id,
                'status' => FirmwareRolloutStatus::Active->value,
                'mode' => FirmwareRolloutMode::Device->value,
                'starts_at' => $now,
                'window_from' => OtaSchedule::ALL_DAY['from'],
                'window_until' => OtaSchedule::ALL_DAY['until'],
                'batches_released' => 0,
                'started_by' => $actorUserId,
            ]);

            $device->forceFill([
                'ota_rollout_id' => $rollout->id,
                'ota_state' => OtaDeviceState::Waiting->value,
                'ota_offered_at' => $now,
                'ota_rollback_requested_at' => null,
                'ota_rollback_from' => null,
            ])->save();

            $this->audit->handle(
                userId: $actorUserId,
                tenantId: null,
                action: 'firmware.device_update_now',
                modelType: HardwareDevice::class,
                modelId: (int) $device->id,
                payload: [
                    'name' => $device->serial_number,
                    'from' => $device->firmware_version,
                    'to' => $release->variant->label().' '.$release->version,
                    'rollout_id' => $rollout->id,
                ],
            );

            return $rollout;
        });
    }
}
