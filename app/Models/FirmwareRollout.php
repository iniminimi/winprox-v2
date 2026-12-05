<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\FirmwareRolloutMode;
use App\Enums\FirmwareRolloutStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Uitrol van één release naar een gekozen groepje prikklokken. */
class FirmwareRollout extends Model
{
    protected $fillable = [
        'firmware_release_id',
        'status',
        'mode',
        'starts_at',
        'window_from',
        'window_until',
        'phase',
        'test_phase_done_at',
        'next_batch_at',
        'batches_released',
        'batch_size',
        'stopped_reason',
        'stopped_at',
        'started_by',
        'stopped_by',
    ];

    protected function casts(): array
    {
        return [
            'status' => FirmwareRolloutStatus::class,
            'stopped_at' => 'datetime',
            'mode' => FirmwareRolloutMode::class,
            'starts_at' => 'datetime',
            'test_phase_done_at' => 'datetime',
            'next_batch_at' => 'datetime',
            'phase' => 'integer',
            'batches_released' => 'integer',
            'batch_size' => 'integer',
        ];
    }

    public function release(): BelongsTo
    {
        return $this->belongsTo(FirmwareRelease::class, 'firmware_release_id');
    }

    public function devices(): HasMany
    {
        return $this->hasMany(HardwareDevice::class, 'ota_rollout_id');
    }

    public function isActive(): bool
    {
        return $this->status === FirmwareRolloutStatus::Active;
    }

    /** Goedgekeurd met een starttijd: pas vanaf dat moment krijgt een prikklok de update. */
    public function started(): bool
    {
        return $this->starts_at === null || ! $this->starts_at->isFuture();
    }
}
