<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\FirmwareReleaseStatus;
use App\Enums\FirmwareVariant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Ondertekende prikklok-firmware (scripts/sign_release.py), bestand op de private disk. */
class FirmwareRelease extends Model
{
    protected $fillable = [
        'variant',
        'version',
        'status',
        'size',
        'sha256',
        'signature',
        'path',
        'test_evidence',
        'description',
        'created_by',
        'reviewed_by',
        'reviewed_at',
        'rejected_reason',
    ];

    protected $hidden = [
        'path',
    ];

    protected function casts(): array
    {
        return [
            'variant' => FirmwareVariant::class,
            'size' => 'integer',
            'status' => FirmwareReleaseStatus::class,
            'reviewed_at' => 'datetime',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function isPending(): bool
    {
        return $this->status === FirmwareReleaseStatus::Pending;
    }

    public function rollouts(): HasMany
    {
        return $this->hasMany(FirmwareRollout::class);
    }
}
