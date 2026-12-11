<?php

namespace App\Events\Time;

use App\Models\WorkerBalanceCheckpoint;

final class BalanceCheckpointPayload
{
    /**
     * Zelfde velden voor webhook, audit en API.
     *
     * @return array<string, mixed>
     */
    public static function from(WorkerBalanceCheckpoint $checkpoint, ?int $actorUserId = null): array
    {
        return [
            'id' => (int) $checkpoint->id,
            'worker_id' => (int) $checkpoint->worker_id,
            'counter' => $checkpoint->counter->value,
            'reason' => $checkpoint->reason->value,
            'date' => $checkpoint->effective_date->toDateString(),
            'balance_minutes' => (int) $checkpoint->balance_minutes,
            'calculated_minutes' => $checkpoint->calculated_minutes === null ? null : (int) $checkpoint->calculated_minutes,
            'description' => $checkpoint->description,
            'batch_id' => $checkpoint->batch_id,
            'actor_user_id' => $actorUserId,
        ];
    }
}
