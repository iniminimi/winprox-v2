<?php

namespace App\Models;

use App\Enums\ShiftTypeKind;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Looncode van de klant (bv. 001 · verlof · Opleidingsverlof). De soort
 * volgt de shifttypes: een afwezigheidsdag krijgt alleen een code van
 * dezelfde soort.
 */
class PayrollCode extends Model
{
    use BelongsToTenant, HasFactory;

    public const CODE_MAX = 16;

    public const LABEL_MAX = 80;

    protected $fillable = [
        'tenant_id',
        'code',
        'label',
        'kind',
        'is_active',
        'sort_order',
        'description',
    ];

    protected $casts = [
        'kind' => ShiftTypeKind::class,
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function plannedShifts(): HasMany
    {
        return $this->hasMany(PlannedShift::class);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('code');
    }

    public function displayLabel(): string
    {
        return $this->code.' — '.$this->label;
    }
}
