<?php

namespace App\Events\Time;

use App\Contracts\WebhookEvent;
use Illuminate\Foundation\Events\Dispatchable;

class BalanceCheckpointDeleted implements WebhookEvent
{
    use Dispatchable;

    /**
     * @param  array<string, mixed>  $payload  momentopname van het gewiste ijkpunt
     */
    public function __construct(public int $tenantId, public array $payload) {}

    public function webhookEventName(): string
    {
        return 'time.balance_checkpoint.deleted';
    }

    public function webhookPayload(): array
    {
        return $this->payload;
    }

    public function webhookTenantId(): int
    {
        return $this->tenantId;
    }
}
