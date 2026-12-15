<?php

namespace App\Models;

use App\Enums\TenantTimeArchiveKind;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/**
 * Zipbestand met een afgesloten jaar, met foto's die 6 maanden oud zijn,
 * of met een blok van 6 maanden metingen dat een jaar oud is.
 * Privé-disk. Download alleen via Abonnement.
 */
class TenantTimeArchive extends Model
{
    use BelongsToTenant;

    public const DISK = 'local';

    public const DIRECTORY = 'time-archives';

    protected $fillable = [
        'tenant_id',
        'kind',
        'period_key',
        'path',
        'bytes',
        'available_until',
    ];

    protected $casts = [
        'kind' => TenantTimeArchiveKind::class,
        'bytes' => 'integer',
        'available_until' => 'datetime',
        'ready_mailed_at' => 'datetime',
        'warning_mailed_at' => 'datetime',
    ];

    public function storagePath(): string
    {
        return self::DIRECTORY.'/'.$this->tenant_id.'/'.match ($this->kind) {
            TenantTimeArchiveKind::Year => 'jaar-'.$this->period_key.'.zip',
            TenantTimeArchiveKind::Measurements => 'metingen-'.$this->period_key.'.zip',
            TenantTimeArchiveKind::Photos => 'fotos-'.$this->period_key.'.zip',
        };
    }
}
