<?php

namespace App\Events\Time;

use App\Contracts\WebhookEvent;
use App\Models\ShiftType;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class ShiftTypeSaved implements WebhookEvent
{
    use Dispatchable, SerializesModels;

    public function __construct(public ShiftType $shiftType, public ?int $actorUserId = null) {}

    public function webhookEventName(): string
    {
        return 'time.shift_type.saved';
    }

    public function webhookPayload(): array
    {
        return [
            'id' => $this->shiftType->id,
            'code' => $this->shiftType->code,
            'label' => $this->shiftType->label,
            'kind' => $this->shiftType->kind->value,
            'start_time' => $this->shiftType->start_time,
            'end_time' => $this->shiftType->end_time,
            'break_minutes' => $this->shiftType->break_minutes,
            'glide_in_start' => $this->shiftType->glide_in_start,
            'glide_in_end' => $this->shiftType->glide_in_end,
            'glide_break_start' => $this->shiftType->glide_break_start,
            'glide_break_end' => $this->shiftType->glide_break_end,
            'glide_out_start' => $this->shiftType->glide_out_start,
            'glide_out_end' => $this->shiftType->glide_out_end,
            'planned_minutes' => $this->shiftType->planned_minutes,
            'color' => $this->shiftType->color->value,
            'is_active' => $this->shiftType->is_active,
            'is_replacement_pool' => $this->shiftType->is_replacement_pool,
            'all_locations' => (bool) $this->shiftType->all_locations,
            'location_ids' => $this->shiftType->locationIds(),
            'default_payroll_code_id' => $this->shiftType->default_payroll_code_id !== null ? (int) $this->shiftType->default_payroll_code_id : null,
            'actor_user_id' => $this->actorUserId,
        ];
    }

    public function webhookTenantId(): int
    {
        return (int) $this->shiftType->tenant_id;
    }
}
