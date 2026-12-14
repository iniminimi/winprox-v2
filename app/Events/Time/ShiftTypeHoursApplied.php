<?php

namespace App\Events\Time;

use App\Contracts\WebhookEvent;
use App\Models\ShiftType;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Geplande diensten van een shifttype kregen in bulk de uren van dat type.
 */
class ShiftTypeHoursApplied implements WebhookEvent
{
    use Dispatchable, SerializesModels;

    /**
     * @param  list<int>  $plannedShiftIds
     * @param  list<int>  $workerIds
     * @param  list<string>  $dates
     */
    public function __construct(
        public ShiftType $shiftType,
        public ?int $actorUserId,
        public string $from,
        public array $plannedShiftIds,
        public array $workerIds,
        public array $dates,
        public int $skipped,
    ) {}

    public function webhookEventName(): string
    {
        return 'time.shift_type.hours_applied';
    }

    public function webhookPayload(): array
    {
        return [
            'id' => $this->shiftType->id,
            'code' => $this->shiftType->code,
            'from' => $this->from,
            'start_time' => $this->shiftType->start_time,
            'end_time' => $this->shiftType->end_time,
            'break_minutes' => $this->shiftType->break_minutes,
            'count' => count($this->plannedShiftIds),
            'planned_shift_ids' => $this->plannedShiftIds,
            'worker_ids' => $this->workerIds,
            'dates' => $this->dates,
            'skipped' => $this->skipped,
            'actor_user_id' => $this->actorUserId,
        ];
    }

    public function webhookTenantId(): int
    {
        return (int) $this->shiftType->tenant_id;
    }
}
