<?php

declare(strict_types=1);

namespace App\Actions\Workers;

use App\Models\Worker;
use App\Support\Audit\AuditRecorder;
use InvalidArgumentException;

/**
 * Heft alleen de blokkade na foute aanmeldpogingen (icoon of pincode) op.
 * Gsm, pincode, icoon en passkey blijven staan: de uitvoerder meldt zich
 * meteen weer aan zoals voorheen. Voor een nieuwe start: ReleaseWorkerPhoneAction.
 */
class UnlockWorkerAction
{
    public function __construct(private AuditRecorder $audit) {}

    public function handle(Worker $worker, int $tenantId, ?int $actorUserId = null, ?int $actorWorkerId = null): Worker
    {
        if ((int) $worker->tenant_id !== $tenantId) {
            throw new InvalidArgumentException('tenant_mismatch');
        }

        $worker->forceFill([
            'field_icon_failed_attempts' => 0,
            'field_icon_locked_at' => null,
        ])->save();

        $fresh = $worker->fresh();

        $this->audit->record(
            userId: $actorUserId,
            tenantId: (int) $fresh->tenant_id,
            action: 'worker.unlocked',
            modelType: Worker::class,
            modelId: (int) $fresh->id,
            payload: array_filter([
                'worker_id' => (int) $fresh->id,
                'by_worker_id' => $actorWorkerId,
            ], fn ($value) => $value !== null),
        );

        return $fresh;
    }
}
