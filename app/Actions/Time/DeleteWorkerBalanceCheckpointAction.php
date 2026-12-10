<?php

namespace App\Actions\Time;

use App\Events\Time\BalanceCheckpointDeleted;
use App\Events\Time\BalanceCheckpointPayload;
use App\Models\Tenant;
use App\Models\WorkerBalanceCheckpoint;
use App\Support\Time\TimeModuleAccess;
use InvalidArgumentException;

/**
 * Wist een ijkpunt (bv. een vergissing). Het saldo telt dan verder vanaf het
 * vorige ijkpunt. Webhook en audit krijgen een momentopname.
 */
class DeleteWorkerBalanceCheckpointAction
{
    public function handle(Tenant $tenant, WorkerBalanceCheckpoint $checkpoint, ?int $actorUserId): void
    {
        TimeModuleAccess::assertEnabledForTenantId((int) $tenant->id);

        if ((int) $checkpoint->tenant_id !== (int) $tenant->id) {
            throw new InvalidArgumentException('worker_tenant_mismatch');
        }

        $payload = BalanceCheckpointPayload::from($checkpoint, $actorUserId);
        $checkpoint->delete();

        event(new BalanceCheckpointDeleted((int) $tenant->id, $payload));
    }
}
