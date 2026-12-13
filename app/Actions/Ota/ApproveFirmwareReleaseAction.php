<?php

declare(strict_types=1);

namespace App\Actions\Ota;

use App\Actions\Audit\LogAuditAction;
use App\Data\Ota\ApproveFirmwareReleaseData;
use App\Enums\FirmwareReleaseStatus;
use App\Enums\FirmwareRolloutMode;
use App\Enums\FirmwareRolloutStatus;
use App\Enums\HardwareDeviceType;
use App\Enums\OtaDeviceState;
use App\Models\FirmwareRelease;
use App\Models\FirmwareRollout;
use App\Models\HardwareDevice;
use App\Models\PlatformOtaSetting;
use App\Support\Ota\OtaSchedule;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Superuser keurt een versie goed (één klik) en kiest wanneer: vannacht, op een tijdstip
 * (Europe/Brussels) of onmiddellijk. Er komt een uitrol in fase 1: alleen de prikklokken
 * met het vinkje testtoestel. Fase 2 (klanten in groepjes) start AdvanceFirmwareRolloutsAction
 * pas als die allemaal gezond terug zijn. Een oudere actieve uitrol van dezelfde variant stopt.
 * Is er al een nieuwere goedgekeurde versie van dezelfde variant, dan weigert ze
 * (ota_newer_approved): een uitrol zet een prikklok nooit terug naar een oudere versie.
 */
final class ApproveFirmwareReleaseAction
{
    public function __construct(
        private LogAuditAction $audit,
        private StopFirmwareRolloutAction $stop,
    ) {}

    public function handle(FirmwareRelease $release, ApproveFirmwareReleaseData $data, int $actorUserId): FirmwareRollout
    {
        if (! $release->isPending()) {
            throw new InvalidArgumentException('ota_not_pending');
        }
        // Een prikklok krijgt altijd de nieuwste versie: nooit een oudere goedkeuren na een nieuwere.
        $newer = FirmwareRelease::query()
            ->where('status', FirmwareReleaseStatus::Approved->value)
            ->where('variant', $release->variant->value)
            ->where('id', '>', $release->id)
            ->exists();
        if ($newer) {
            throw new InvalidArgumentException('ota_newer_approved');
        }

        $now = now()->toImmutable();
        $window = match ($data->mode) {
            FirmwareRolloutMode::Immediate => OtaSchedule::ALL_DAY,
            FirmwareRolloutMode::Scheduled => [
                'from' => (string) $data->time,
                'until' => OtaSchedule::plusHours((string) $data->time, OtaSchedule::SCHEDULED_HOURS),
            ],
            FirmwareRolloutMode::Tonight => OtaSchedule::nightWindow(),
        };
        $startsAt = match ($data->mode) {
            FirmwareRolloutMode::Immediate => $now,
            FirmwareRolloutMode::Scheduled => OtaSchedule::at((string) $data->date, (string) $data->time),
            FirmwareRolloutMode::Tonight => OtaSchedule::tonight($now),
        };
        if ($data->mode === FirmwareRolloutMode::Scheduled && $startsAt->lessThan($now->subMinute())) {
            throw new InvalidArgumentException('ota_time_past');
        }

        $testDevices = $this->testDevices($release);
        if ($testDevices->isEmpty()) {
            throw new InvalidArgumentException('ota_no_test_device');
        }

        $older = FirmwareRollout::query()
            ->where('status', FirmwareRolloutStatus::Active->value)
            ->whereHas('release', fn ($q) => $q->where('variant', $release->variant->value))
            ->get();

        return DB::transaction(function () use ($release, $data, $actorUserId, $startsAt, $window, $testDevices, $older): FirmwareRollout {
            foreach ($older as $old) {
                $this->stop->handle($old, $actorUserId, __('ops.ota.replaced_by', ['release' => $release->variant->label().' '.$release->version]));
            }

            $release->forceFill([
                'status' => FirmwareReleaseStatus::Approved->value,
                'reviewed_by' => $actorUserId,
                'reviewed_at' => now(),
                'rejected_reason' => null,
            ])->save();

            $rollout = FirmwareRollout::query()->create([
                'firmware_release_id' => $release->id,
                'status' => FirmwareRolloutStatus::Active->value,
                'mode' => $data->mode->value,
                'starts_at' => $startsAt,
                'window_from' => $window['from'],
                'window_until' => $window['until'],
                'phase' => 1,
                'batches_released' => 0,
                'batch_size' => PlatformOtaSetting::batchSize(),
                'started_by' => $actorUserId,
            ]);

            HardwareDevice::query()->whereIn('id', $testDevices->pluck('id'))->update([
                'ota_rollout_id' => $rollout->id,
                'ota_state' => OtaDeviceState::Waiting->value,
                'ota_offered_at' => $startsAt,
                'ota_rollback_requested_at' => null,
                'ota_rollback_from' => null,
            ]);

            $this->audit->handle(
                userId: $actorUserId,
                tenantId: null,
                action: 'firmware.release_approved',
                modelType: FirmwareRelease::class,
                modelId: (int) $release->id,
                payload: [
                    'name' => $release->variant->label().' '.$release->version,
                    'mode' => $data->mode->value,
                    'starts_at' => $startsAt->setTimezone(OtaSchedule::TZ)->format('d/m/Y H:i'),
                    'test_devices' => $testDevices->pluck('serial_number')->values()->all(),
                    'rollout_id' => $rollout->id,
                ],
            );

            return $rollout;
        });
    }

    /** @return Collection<int, HardwareDevice> */
    private function testDevices(FirmwareRelease $release): Collection
    {
        return HardwareDevice::query()
            ->where('type', HardwareDeviceType::ClockDisplay->value)
            ->where('is_test_device', true)
            ->where('ota_variant', $release->variant->value)
            ->where('ota_slot', 'like', 'ota%')
            ->get(['id', 'serial_number']);
    }
}
