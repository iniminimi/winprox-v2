<?php

namespace App\Actions\Time;

use App\Models\Tenant;
use App\Models\Worker;
use App\Support\Audit\AuditRecorder;
use InvalidArgumentException;

/**
 * De uitvoerder zet de herinnering bij vergeten in- of uitklokken zelf aan of uit
 * (Clock Point). De organisatie-instelling blijft de bovengrens.
 */
class SetWorkerClockRemindersAction
{
    public function __construct(private AuditRecorder $audit) {}

    public function handle(Worker $worker, int $tenantId, bool $enabled): Worker
    {
        if ((int) $worker->tenant_id !== $tenantId || ! $worker->is_active) {
            throw new InvalidArgumentException('worker_tenant_mismatch');
        }

        $tenant = Tenant::query()->find($tenantId);
        if (! $tenant instanceof Tenant || ! $tenant->clockRemindersEnabled()) {
            throw new InvalidArgumentException('clock_reminders_disabled');
        }

        $worker->forceFill(['clock_reminders' => $enabled])->save();

        $this->audit->record(
            userId: null,
            tenantId: $tenantId,
            action: 'worker.clock_reminders_updated',
            modelType: Worker::class,
            modelId: (int) $worker->id,
            payload: ['clock_reminders' => $enabled],
        );

        return $worker;
    }
}
