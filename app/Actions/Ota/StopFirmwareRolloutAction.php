<?php

declare(strict_types=1);

namespace App\Actions\Ota;

use App\Actions\Audit\LogAuditAction;
use App\Enums\FirmwareRolloutStatus;
use App\Models\FirmwareRollout;

/**
 * Stopt een uitrol: toestellen krijgen deze versie niet meer aangeboden.
 * Met een gebruiker = handmatig; zonder gebruiker = automatisch (slecht resultaat).
 */
final class StopFirmwareRolloutAction
{
    public function __construct(private LogAuditAction $audit) {}

    public function handle(FirmwareRollout $rollout, ?int $actorUserId, string $reason): FirmwareRollout
    {
        if (! $rollout->isActive()) {
            return $rollout;
        }

        $rollout->forceFill([
            'status' => FirmwareRolloutStatus::Stopped->value,
            'stopped_reason' => mb_substr($reason, 0, 120),
            'stopped_at' => now(),
            'stopped_by' => $actorUserId,
        ])->save();

        $rollout->loadMissing('release');
        $this->audit->handle(
            userId: $actorUserId,
            tenantId: null,
            action: $actorUserId === null ? 'firmware.rollout_auto_stopped' : 'firmware.rollout_stopped',
            modelType: FirmwareRollout::class,
            modelId: (int) $rollout->id,
            payload: [
                'name' => $rollout->release?->variant->label().' '.$rollout->release?->version,
                'reason' => $reason,
            ],
        );

        return $rollout;
    }
}
