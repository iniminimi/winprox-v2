<?php

declare(strict_types=1);

namespace App\Models;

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
}
