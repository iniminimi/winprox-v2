<?php

namespace App\Models;

use App\Enums\PlannedShiftStatus;
use App\Enums\ShiftTypeKind;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlannedShift extends Model
{
    use BelongsToTenant, HasFactory;

    protected $fillable = [
        'tenant_id',
        'worker_id',
        'work_date',
        'shift_type_id',
        'payroll_code_id',
        'kind',
        'unit_id',
        'unit_code',
        'unit_name',
        'location_id',
        'start_time',
        'end_time',
        'day_portion',
        'break_minutes',
        'glide_in_start',
        'glide_in_end',
        'glide_break_start',
        'glide_break_end',
        'glide_out_start',
        'glide_out_end',
        'planned_minutes',
        'description',
        'status',
    ];

    protected $casts = [
        'work_date' => 'date',
        'kind' => ShiftTypeKind::class,
        'break_minutes' => 'integer',
        'planned_minutes' => 'integer',
        'status' => PlannedShiftStatus::class,
    ];

    /**
     * Teamrooster van een locatie: gepubliceerde diensten van de aan die
     * locatie toegewezen uitvoerders, plus elke dienst op die locatie
     * (invallers).
     */
    public function scopePublishedForLocationRoster(Builder $query, int $tenantId, int $locationId): Builder
    {
        return $query
            ->where('planned_shifts.tenant_id', $tenantId)
            ->where('planned_shifts.status', PlannedShiftStatus::Published->value)
            ->where(function (Builder $q) use ($tenantId, $locationId): void {
                $q->where('planned_shifts.location_id', $locationId)
                    ->orWhereIn('planned_shifts.worker_id', Worker::query()
                        ->select('workers.id')
                        ->where('workers.tenant_id', $tenantId)
                        ->whereHas('locations', fn (Builder $l) => $l->where('locations.id', $locationId)));
            });
    }

    public function worker(): BelongsTo
    {
        return $this->belongsTo(Worker::class);
    }

    public function shiftType(): BelongsTo
    {
        return $this->belongsTo(ShiftType::class);
    }

    public function payrollCode(): BelongsTo
    {
        return $this->belongsTo(PayrollCode::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    /**
     * Halve dag verlof: een verlofblok met day_portion 0,5. De werkdienst van
     * die dag blijft staan en telt voor de helft (ResolvePlannedShiftMinutesAction).
     */
    public function isHalfDayLeave(): bool
    {
        return $this->kind === ShiftTypeKind::Leave && self::isHalfPortion($this->day_portion);
    }

    public static function isHalfPortion(mixed $portion): bool
    {
        return $portion !== null && $portion !== '' && (int) round(((float) $portion) * 2) === 1;
    }

    public function isReplacementPool(): bool
    {
        return $this->shiftType !== null
            && $this->shiftType->is_replacement_pool
            && $this->kind !== ShiftTypeKind::Sick;
    }

    public function overlapsMinutes(int $start, int $end): bool
    {
        if ($this->start_time === null || $this->end_time === null || $this->kind->isAbsence()) {
            return false;
        }

        $blockStart = ShiftType::timeToMinutes((string) $this->start_time);
        $blockEnd = ShiftType::timeToMinutes((string) $this->end_time);

        return $blockStart < $end && $start < $blockEnd;
    }

    public function startMinutes(): int
    {
        return ShiftType::timeToMinutes($this->start_time);
    }

    public function endMinutes(): int
    {
        return ShiftType::timeToMinutes($this->end_time);
    }

    public function hasGlide(): bool
    {
        if (! $this->kind->isWork()) {
            return false;
        }

        foreach (ShiftType::GLIDE_FIELDS as $field) {
            if ($this->{$field} === null || $this->{$field} === '') {
                return false;
            }
        }

        return true;
    }

    /**
     * Glijvensters en te presteren netto minuten, om een blok te kopiëren.
     *
     * @return array<string, string|int|null>
     */
    public function glideAttributes(): array
    {
        $attributes = [];
        foreach (ShiftType::GLIDE_FIELDS as $field) {
            $value = $this->{$field};
            $attributes[$field] = is_string($value) && $value !== ''
                ? ShiftType::formatTime($value)
                : null;
        }
        $attributes['planned_minutes'] = $this->planned_minutes !== null ? (int) $this->planned_minutes : null;

        return $attributes;
    }

    public function glideLabel(): string
    {
        if (! $this->hasGlide()) {
            return '';
        }

        return ShiftType::glideLabelFrom(
            $this->glide_in_start,
            $this->glide_in_end,
            $this->glide_break_start,
            $this->glide_break_end,
            $this->glide_out_start,
            $this->glide_out_end,
        );
    }

    public function displayValue(): string
    {
        $duty = $this->dutyDisplay();
        if (is_string($this->unit_code) && $this->unit_code !== '') {
            return $duty === '' ? $this->unit_code : $duty.'/'.$this->unit_code;
        }

        return $duty;
    }

    private function dutyDisplay(): string
    {
        if ($this->kind->isAbsence()) {
            if ($this->shiftType !== null && $this->shiftType->is_active) {
                return $this->shiftType->code;
            }

            return strtoupper($this->kind->value);
        }

        if ($this->shiftType !== null && $this->shiftType->is_active) {
            return $this->shiftType->code;
        }

        return ShiftType::formatTime($this->start_time).'-'.ShiftType::formatTime($this->end_time);
    }
}
