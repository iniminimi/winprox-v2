<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CameraBoxArrival extends Model
{
    protected $fillable = [
        'screen_mac',
        'camera_mac',
        'camera_key',
    ];

    protected function casts(): array
    {
        return [
            'camera_key' => 'encrypted',
        ];
    }
}
