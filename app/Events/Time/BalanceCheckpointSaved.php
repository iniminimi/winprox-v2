<?php

namespace App\Events\Time;

use App\Contracts\WebhookEvent;
use App\Models\WorkerBalanceCheckpoint;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class BalanceCheckpointSaved implements WebhookEvent
{
    use Dispatchable, SerializesModels;

    public function __construct(public WorkerBalanceCheckpoint $checkpoint, public ?int $actorUserId = null) {}

    public function webhookEventName(): string
    {
        return 'time.balance_checkpoint.saved';
    }

    public function webhookPayload(): array
    {
        return BalanceCheckpointPayload::from($this->checkpoint, $this->actorUserId);
    }

    public function webhookTenantId(): int
    {
        return (int) $this->checkpoint->tenant_id;
    }
}
