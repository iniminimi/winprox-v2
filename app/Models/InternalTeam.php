<?php

namespace App\Models;

use App\Enums\InternalTeamTranslationStatus;
use App\Models\Concerns\BelongsToTenant;
use App\Support\Translation\LocaleSupport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InternalTeam extends Model
{
    use BelongsToTenant, HasFactory;

    protected $fillable = [
        'tenant_id',
        'name',
        'original_language',
        'sort_order',
        'is_active',
        'clocks_all_locations',
        'required_break_minutes',
        'stale_shift_hours',
        'long_shift_hours',
        'session_lifespan_hours',
    ];

    protected $casts = [
        'sort_order' => 'integer',
        'is_active' => 'boolean',
        'clocks_all_locations' => 'boolean',
        'required_break_minutes' => 'integer',
        'stale_shift_hours' => 'integer',
        'long_shift_hours' => 'integer',
    ];

    /**
     * Mag deze gebruiker het team zien en bewerken? Een medewerker met beperkte
     * vestigingen: alleen teams die overal inklokken, teams zonder uitvoerders
     * (nieuw, nog te vullen) of teams met minstens één uitvoerder die zij ziet.
     */
    public function isVisibleTo(User $user): bool
    {
        if ($user->accessibleLocationIds() === null || $this->clocks_all_locations) {
            return true;
        }

        return static::query()->whereKey($this->getKey())->visibleTo($user)->exists();
    }

    /**
     * @param  Builder<InternalTeam>  $query
     * @return Builder<InternalTeam>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->accessibleLocationIds() === null) {
            return $query;
        }

        return $query->where(function (Builder $inner) use ($user) {
            $inner->where('internal_teams.clocks_all_locations', true)
                ->orWhereDoesntHave('workers')
                ->orWhereHas('workers', fn (Builder $workers) => $workers->visibleTo($user));
        });
    }

    /** Kalenderuren sinds inklok waarna de dienst automatisch wordt gesloten (1–24). */
    public function staleShiftHours(): int
    {
        return self::clampShiftHours(
            $this->stale_shift_hours,
            (int) config('time.stale_shift_hours', 16),
        );
    }

    /** Kalenderuren sinds inklok voor het alarm “lange shift” (1–24). */
    public function longShiftHours(): int
    {
        return self::clampShiftHours(
            $this->long_shift_hours,
            (int) config('time.long_shift_hours', 10),
        );
    }

    public static function clampShiftHours(mixed $value, int $fallback): int
    {
        $hours = is_numeric($value) ? (int) $value : $fallback;

        return max(1, min(24, $hours > 0 ? $hours : $fallback));
    }

    public function workers(): HasMany
    {
        return $this->hasMany(Worker::class);
    }

    public function unitCheckLists(): HasMany
    {
        return $this->hasMany(UnitCheckList::class);
    }

    public function activeWorkerCount(): int
    {
        return (int) $this->workers()->where('is_active', true)->count();
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class, 'category_internal_team', 'internal_team_id', 'category_id')
            ->withTimestamps();
    }

    public function translations(): HasMany
    {
        return $this->hasMany(InternalTeamTranslation::class);
    }

    public function normalizedOriginalLanguage(): string
    {
        return LocaleSupport::normalize($this->original_language);
    }

    public function localizedName(?string $locale = null): string
    {
        $locale = LocaleSupport::normalize($locale ?? app()->getLocale());
        $name = (string) $this->name;

        if ($name === '' || $locale === $this->normalizedOriginalLanguage()) {
            return $name;
        }

        $row = $this->findCompletedTranslation($locale);

        if ($row instanceof InternalTeamTranslation && filled($row->name)) {
            return (string) $row->name;
        }

        return $name;
    }

    private function findCompletedTranslation(string $locale): ?InternalTeamTranslation
    {
        $locale = LocaleSupport::normalize($locale);

        if ($this->relationLoaded('translations')) {
            $row = $this->translations->first(
                fn (InternalTeamTranslation $translation) => $translation->locale === $locale
                    && $translation->status === InternalTeamTranslationStatus::Completed,
            );

            return $row instanceof InternalTeamTranslation ? $row : null;
        }

        return $this->translations()
            ->where('locale', $locale)
            ->where('status', InternalTeamTranslationStatus::Completed)
            ->first();
    }
}
