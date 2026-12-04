<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Eén rij: de noodrem "Alle updates stoppen" (in de database, niet in .env). */
class PlatformOtaSetting extends Model
{
    protected $fillable = [
        'updates_stopped',
        'changed_by',
    ];

    protected function casts(): array
    {
        return [
            'updates_stopped' => 'boolean',
        ];
    }

    public static function updatesStopped(): bool
    {
        return (bool) static::query()->orderBy('id')->value('updates_stopped');
    }
}
