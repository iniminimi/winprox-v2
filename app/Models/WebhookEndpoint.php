<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class WebhookEndpoint extends Model
{
    use BelongsToTenant, HasFactory;

    /** @var list<string> */
    public const AVAILABLE_EVENTS = [
        'issue.created',
        'issue.approved',
        'issue.status_changed',
        'issue.translation_imported',
        'announcement.translation_imported',
        'location.translation_imported',
        'unit.translation_imported',
        'task.translation_imported',
        'document.translation_imported',
        'task.created',
        'task.started',
        'task.completed',
        'time.shift.started',
        'time.shift.ended',
        'time.visit.started',
        'time.visit.ended',
        'time.presence.submitted',
        'time.presence.failed',
        'time.presence.skipped',
        'time.schedule.saved',
        'time.schedule.copied',
        'time.schedule.published',
        'time.schedule.payroll_codes_set',
        'time.shift_type.saved',
        'time.shift_type.hours_applied',
        'time.balance_checkpoint.saved',
        'time.balance_checkpoint.deleted',
        'time.payroll_code.saved',
        'time.absence.requested',
        'time.absence.cancelled',
        'time.absence.approved',
        'time.absence.rejected',
        'unit.gps_reported',
        'unit.check.recorded',
        'unit.measurement.recorded',
        'esg.measurement.recorded',
        'esg.threshold.follow_up_created',
        'reservation.created',
        'reservation.confirmed',
        'reservation.updated',
        'reservation.cancelled',
    ];

    protected $fillable = [
        'tenant_id',
        'url',
        'secret',
        'events',
        'description',
        'is_active',
    ];

    protected $casts = [
        'events' => 'array',
        'is_active' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::creating(function (WebhookEndpoint $endpoint) {
            if (empty($endpoint->secret)) {
                $endpoint->secret = Str::random(40);
            }
        });
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(WebhookDelivery::class);
    }

    public function subscribesTo(string $event): bool
    {
        $events = $this->events ?? [];

        return in_array($event, $events, true);
    }
}
