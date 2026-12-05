<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Eén rij: de noodrem "Alle updates stoppen" (in de database, niet in .env). */
class PlatformOtaSetting extends Model
{
    protected $fillable = [
        'updates_stopped',
        'batch_size',
        'changed_by',
    ];

    protected function casts(): array
    {
        return [
            'updates_stopped' => 'boolean',
            'batch_size' => 'integer',
        ];
    }

    /** Groepsgrootte voor fase 2 (klanten); standaard 5. */
    public static function batchSize(): int
    {
        $size = (int) static::query()->orderBy('id')->value('batch_size');

        return $size > 0 ? $size : 5;
    }

    public static function updatesStopped(): bool
    {
        return (bool) static::query()->orderBy('id')->value('updates_stopped');
    }
}
