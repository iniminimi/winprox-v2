<?php

declare(strict_types=1);

namespace App\Actions\Workers;

use App\Enums\WorkerLockoutRelease;
use App\Models\Worker;
use App\Support\Audit\AuditRecorder;
use Carbon\CarbonInterface;

/**
 * Geeft één geblokkeerde uitvoerder vanzelf vrij zodra de wachttijd van de
 * organisatie voorbij is (instelling "automatisch vrijgeven na"). Gsm,
 * pincode en icoon blijven staan. Geeft true terug als er vrijgegeven werd.
 */
class ReleaseExpiredWorkerLockoutAction
{
    public function __construct(private AuditRecorder $audit) {}

    public function handle(Worker $worker, ?CarbonInterface $now = null): bool
    {
        if ($worker->field_icon_locked_at === null) {
            return false;
        }

        $release = $worker->tenant?->workerLockoutRelease() ?? WorkerLockoutRelease::DEFAULT;
        if ($release === WorkerLockoutRelease::Never) {
            return false;
        }

        $now ??= now();
        if ($worker->field_icon_locked_at->copy()->addMinutes($release->value)->greaterThan($now)) {
            return false;
        }

        $worker->forceFill([
            'field_icon_failed_attempts' => 0,
            'field_icon_locked_at' => null,
        ])->save();

        $this->audit->record(
            userId: null,
            tenantId: (int) $worker->tenant_id,
            action: 'worker.lockout_expired',
            modelType: Worker::class,
            modelId: (int) $worker->id,
            payload: ['worker_id' => (int) $worker->id, 'after_minutes' => $release->value],
        );

        return true;
    }
}
