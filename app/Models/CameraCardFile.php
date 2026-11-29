<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CameraCardFile extends Model
{
    protected $fillable = [
        'hardware_device_id',
        'name',
        'byte_size',
        'path',
    ];

    public function device(): BelongsTo
    {
        return $this->belongsTo(HardwareDevice::class, 'hardware_device_id');
    }
}
