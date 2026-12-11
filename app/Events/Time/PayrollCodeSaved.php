<?php

namespace App\Events\Time;

use App\Contracts\WebhookEvent;
use App\Models\PayrollCode;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class PayrollCodeSaved implements WebhookEvent
{
    use Dispatchable, SerializesModels;

    public function __construct(public PayrollCode $payrollCode, public ?int $actorUserId = null) {}

    public function webhookEventName(): string
    {
        return 'time.payroll_code.saved';
    }

    public function webhookPayload(): array
    {
        return [
            'id' => (int) $this->payrollCode->id,
            'code' => $this->payrollCode->code,
            'label' => $this->payrollCode->label,
            'kind' => $this->payrollCode->kind->value,
            'is_active' => (bool) $this->payrollCode->is_active,
            'sort_order' => (int) $this->payrollCode->sort_order,
            'description' => $this->payrollCode->description,
            'actor_user_id' => $this->actorUserId,
        ];
    }

    public function webhookTenantId(): int
    {
        return (int) $this->payrollCode->tenant_id;
    }
}
