<?php

namespace App\Events\Time;

use App\Contracts\WebhookEvent;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Looncodes op bestaande roosterdagen gezet (zonder andere roosterwijziging).
 */
class PlannedShiftPayrollCodesSet implements WebhookEvent
{
    use Dispatchable, SerializesModels;

    /**
     * @param  list<array{planned_shift_id: int, worker_id: int, work_date: string, payroll_code_id: ?int, previous_payroll_code_id: ?int}>  $changes
     */
    public function __construct(
        public int $tenantId,
        public ?int $actorUserId,
        public array $changes,
    ) {}

    public function webhookEventName(): string
    {
        return 'time.schedule.payroll_codes_set';
    }

    public function webhookPayload(): array
    {
        return [
            'count' => count($this->changes),
            'changes' => $this->changes,
            'actor_user_id' => $this->actorUserId,
        ];
    }

    public function webhookTenantId(): int
    {
        return $this->tenantId;
    }
}
