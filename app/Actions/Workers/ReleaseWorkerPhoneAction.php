<?php

declare(strict_types=1);

namespace App\Actions\Workers;

use App\Actions\Portal\RevokeWorkerPasskeysAction;
use App\Actions\Time\ClearWorkerClockDeviceAction;
use App\Actions\Time\ClearWorkerClockPinAction;
use App\Models\Worker;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Beginscherm "GSM vrijgeven": alles in één keer, zodat de uitvoerder op een
 * nieuwe gsm opnieuw kan beginnen. Hergebruikt de losse acties van het
 * uitvoerdersvenster (elk met eigen auditregel). Een nieuwe stap hoort hier.
 */
class ReleaseWorkerPhoneAction
{
    public function __construct(
        private ClearWorkerClockDeviceAction $clearDevice,
        private ClearWorkerClockPinAction $clearPin,
        private RevokeWorkerPasskeysAction $revokePasskeys,
    ) {}

    public function handle(Worker $worker, int $tenantId, ?int $actorUserId = null): Worker
    {
        if ((int) $worker->tenant_id !== $tenantId) {
            throw new InvalidArgumentException('tenant_mismatch');
        }

        return DB::transaction(function () use ($worker, $tenantId, $actorUserId): Worker {
            if ($worker->clock_device_id !== null) {
                $worker = $this->clearDevice->handle($worker, $tenantId, $actorUserId);
            }

            if ($worker->hasClockPin() || $worker->field_icon_locked_at !== null) {
                $worker = $this->clearPin->handle($worker, $tenantId, $actorUserId);
            }

            $this->revokePasskeys->handle($worker, $tenantId, $actorUserId);

            return $worker->fresh();
        });
    }
}
