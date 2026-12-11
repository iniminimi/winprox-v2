<?php

namespace App\Models;

use App\Enums\ShiftTypeColor;
use App\Enums\ShiftTypeKind;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ShiftType extends Model
{
    use BelongsToTenant, HasFactory;

    /** @var list<string> */
    public const GLIDE_FIELDS = [
        'glide_in_start',
        'glide_in_end',
        'glide_break_start',
        'glide_break_end',
        'glide_out_start',
        'glide_out_end',
    ];

    protected $fillable = [
        'tenant_id',
        'code',
        'label',
        'kind',
        'start_time',
        'end_time',
        'break_minutes',
        'color',
        'is_active',
        'is_replacement_pool',
        'all_locations',
        'default_payroll_code_id',
        'glide_in_start',
        'glide_in_end',
        'glide_break_start',
        'glide_break_end',
        'glide_out_start',
        'glide_out_end',
    ];

    protected $casts = [
        'break_minutes' => 'integer',
        'is_active' => 'boolean',
        'is_replacement_pool' => 'boolean',
        'all_locations' => 'boolean',
        'color' => ShiftTypeColor::class,
        'kind' => ShiftTypeKind::class,
    ];

    public function defaultPayrollCode(): BelongsTo
    {
        return $this->belongsTo(PayrollCode::class, 'default_payroll_code_id');
    }

    public function plannedShifts(): HasMany
    {
        return $this->hasMany(PlannedShift::class);
    }

    public function locations(): BelongsToMany
    {
        return $this->belongsToMany(Location::class, 'location_shift_type')->withTimestamps();
    }

    /**
     * Types die op minstens één van deze locaties gelden. null = geen filter.
     *
     * @param  list<int>|null  $locationIds
     */
    public function scopeAvailableAtAny(Builder $query, ?array $locationIds): Builder
    {
        if ($locationIds === null) {
            return $query;
        }

        return $query->where(function (Builder $inner) use ($locationIds) {
            $inner->where('shift_types.all_locations', true)
                ->orWhereHas('locations', fn (Builder $locations) => $locations->whereIn('locations.id', $locationIds ?: [0]));
        });
    }

    /**
     * @return list<int>
     */
    public function locationIds(): array
    {
        if ($this->all_locations) {
            return [];
        }

        return $this->relationLoaded('locations')
            ? $this->locations->pluck('id')->map(fn ($id) => (int) $id)->values()->all()
            : $this->locations()->pluck('locations.id')->map(fn ($id) => (int) $id)->values()->all();
    }

    public function appliesAt(?int $locationId): bool
    {
        if ($this->all_locations || $locationId === null) {
            return true;
        }

        return in_array($locationId, $this->locationIds(), true);
    }

    /**
     * @param  list<int>  $locationIds
     */
    public function appliesAtAny(array $locationIds): bool
    {
        if ($this->all_locations) {
            return true;
        }

        return array_intersect($this->locationIds(), $locationIds) !== [];
    }

    public function startMinutes(): int
    {
        return self::timeToMinutes($this->start_time);
    }

    public function endMinutes(): int
    {
        return self::timeToMinutes($this->end_time);
    }

    public static function normalizeCode(string $code): string
    {
        return mb_strtoupper(trim($code), 'UTF-8');
    }

    public static function timeToMinutes(string $time): int
    {
        $parts = explode(':', substr($time, 0, 5));
        $hours = (int) ($parts[0] ?? 0);
        $minutes = (int) ($parts[1] ?? 0);

        return ($hours * 60) + $minutes;
    }

    public static function formatTime(?string $time): string
    {
        if ($time === null || $time === '') {
            return '';
        }

        return substr($time, 0, 5);
    }

    /**
     * @return array<string, null>
     */
    public static function emptyGlide(): array
    {
        return array_fill_keys(self::GLIDE_FIELDS, null);
    }

    public function hasGlide(): bool
    {
        foreach (self::GLIDE_FIELDS as $field) {
            if ($this->{$field} === null || $this->{$field} === '') {
                return false;
            }
        }

        return $this->kind->isWork();
    }

    /**
     * @return array<string, ?string>
     */
    public function glideSnapshot(): array
    {
        if (! $this->hasGlide()) {
            return self::emptyGlide();
        }

        $snapshot = [];
        foreach (self::GLIDE_FIELDS as $field) {
            $snapshot[$field] = self::formatTime($this->{$field});
        }

        return $snapshot;
    }

    public function glideLabel(): string
    {
        if (! $this->hasGlide()) {
            return '';
        }

        return self::glideLabelFrom(
            $this->glide_in_start,
            $this->glide_in_end,
            $this->glide_break_start,
            $this->glide_break_end,
            $this->glide_out_start,
            $this->glide_out_end,
        );
    }

    public static function glideLabelFrom(
        ?string $inStart,
        ?string $inEnd,
        ?string $breakStart,
        ?string $breakEnd,
        ?string $outStart,
        ?string $outEnd,
    ): string {
        return __('time.schedule.types.glide_line', [
            'in' => self::formatTime($inStart).'–'.self::formatTime($inEnd),
            'break' => self::formatTime($breakStart).'–'.self::formatTime($breakEnd),
            'out' => self::formatTime($outStart).'–'.self::formatTime($outEnd),
        ]);
    }
}
