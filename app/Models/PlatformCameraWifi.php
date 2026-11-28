<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PlatformCameraWifi extends Model
{
    protected $table = 'platform_camera_wifi';

    protected $fillable = [
        'ssid',
        'password',
    ];

    protected $hidden = [
        'password',
    ];

    protected function casts(): array
    {
        return [
            'password' => 'encrypted',
        ];
    }

    public static function current(): ?self
    {
        return static::query()->orderBy('id')->first();
    }
}
