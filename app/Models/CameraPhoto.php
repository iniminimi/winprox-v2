<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

class CameraPhoto extends Model
{
    use BelongsToTenant;

    public const DISK = 'local';

    protected $fillable = [
        'tenant_id',
        'camera_id',
        'path',
        'mime',
        'encrypted',
        'name',
        'bytes',
    ];

    protected function casts(): array
    {
        return [
            'encrypted' => 'boolean',
        ];
    }

    /** Opnametijd uit de naam op de kaart (8 hex-cijfers Unix-tijd, bv. 6B0D4C5F.WPX). */
    public function takenAt(): ?Carbon
    {
        $name = (string) $this->name;
        if (! preg_match('/^([0-9A-Fa-f]{8})\.WPX$/i', $name, $m)) {
            return null;
        }

        return Carbon::createFromTimestampUTC(hexdec($m[1]));
    }

    public function camera(): BelongsTo
    {
        return $this->belongsTo(Camera::class);
    }
}
