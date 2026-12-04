<?php

declare(strict_types=1);

namespace App\Models;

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
        'size',
        'sha256',
        'signature',
        'path',
        'test_evidence',
        'created_by',
    ];

    protected $hidden = [
        'path',
    ];

    protected function casts(): array
    {
        return [
            'variant' => FirmwareVariant::class,
            'size' => 'integer',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function rollouts(): HasMany
    {
        return $this->hasMany(FirmwareRollout::class);
    }
}
