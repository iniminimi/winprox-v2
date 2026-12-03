<?php

namespace App\Models;

use App\Enums\IssueSource;
use App\Enums\IssueTranslationStatus;
use App\Enums\RecurrenceIntervalUnit;
use App\Enums\TaskStatus;
use App\Models\Concerns\BelongsToTenant;
use App\Support\Translation\LocaleSupport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Issue extends Model
{
    use BelongsToTenant, HasFactory;

    protected $fillable = [
        'tenant_id',
        'location_id',
        'unit_id',
        'esg_indicator_id',
        'is_favorite_round',
        'reporter_name',
        'reporter_contact',
        'reporter_email_verified',
        'description',
        'original_language',
        'source',
        'is_recurring',
        'recurrence_interval_value',
        'recurrence_interval_unit',
        'recurrence_lead_days',
        'recurrence_active',
        'recurrence_paused_at',
        'recurrence_next_due_at',
        'recurrence_last_task_created_at',
        'status',
        'approved_at',
        'approved_by',
    ];

    protected $casts = [
        'status' => TaskStatus::class,
        'source' => IssueSource::class,
        'reporter_email_verified' => 'boolean',
        'is_recurring' => 'boolean',
        'is_favorite_round' => 'boolean',
        'recurrence_interval_unit' => RecurrenceIntervalUnit::class,
        'recurrence_active' => 'boolean',
        'recurrence_paused_at' => 'datetime',
        'recurrence_next_due_at' => 'datetime',
        'recurrence_last_task_created_at' => 'datetime',
        'approved_at' => 'datetime',
    ];

    /**
     * Beginstatus Nieuw zodat een nét aangemaakte melding geen valse
     * "status_changed" afvuurt bij de eerste status-rollup (zie RecalculateIssueStatusAction).
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => TaskStatus::New->value,
        'source' => IssueSource::Manager->value,
    ];

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function roundStops(): HasMany
    {
        return $this->hasMany(IssueRoundStop::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * Zelfde regel als isVisibleTo(), voor lijsten: een medewerker met gekozen
     * locaties ziet alleen meldingen van haar locaties. Een ronde zonder eigen
     * locatie alleen als elke stop bij haar hoort.
     *
     * @param  Builder<Issue>  $query
     * @return Builder<Issue>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        $allowed = $user->accessibleLocationIds();
        if ($allowed === null) {
            return $query;
        }

        $table = $this->getTable();

        return $query->where(function (Builder $inner) use ($allowed, $table): void {
            $inner->whereIn($table.'.location_id', $allowed)
                ->orWhere(function (Builder $round) use ($allowed, $table): void {
                    $round->whereNull($table.'.location_id')
                        ->whereHas('roundStops')
                        ->whereDoesntHave('roundStops', function (Builder $stop) use ($allowed): void {
                            $stop->whereDoesntHave('unit', fn (Builder $unit) => $unit->whereIn('location_id', $allowed));
                        });
                });
        });
    }

    /**
     * Een medewerker met gekozen locaties opent geen melding van een andere locatie.
     * Een ronde zonder eigen locatie alleen als elke stop bij haar hoort.
     */
    public function isVisibleTo(User $user): bool
    {
        $allowed = $user->accessibleLocationIds();
        if ($allowed === null) {
            return true;
        }

        if ($this->location_id !== null) {
            return in_array((int) $this->location_id, $allowed, true);
        }

        $this->loadMissing('roundStops.unit');
        if ($this->roundStops->isEmpty()) {
            return false;
        }

        return $this->roundStops->every(function (IssueRoundStop $stop) use ($allowed): bool {
            $locationId = $stop->unit?->location_id;

            return $locationId !== null && in_array((int) $locationId, $allowed, true);
        });
    }

    public function esgIndicator(): BelongsTo
    {
        return $this->belongsTo(EsgIndicator::class);
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    /** Inspectieronde: geordende stop-lijst van ≥2 units. */
    public function isInspectionRound(): bool
    {
        if ($this->relationLoaded('roundStops')) {
            return $this->roundStops->count() >= 2;
        }

        return $this->roundStops()->count() >= 2;
    }

    public function roundStopCount(): int
    {
        if ($this->relationLoaded('roundStops')) {
            return $this->roundStops->count();
        }

        return $this->roundStops()->count();
    }

    /**
     * Domeinregel 2b (query-vorm): issue hoort bij unit via unit_id of als ronde-stop.
     *
     * @param  Builder<Issue>  $query
     * @return Builder<Issue>
     */
    public function scopeBelongsToUnit(Builder $query, Unit $unit): Builder
    {
        return $query->where(function (Builder $inner) use ($unit) {
            $inner->where('unit_id', $unit->id)
                ->orWhereHas('roundStops', fn (Builder $stops) => $stops->where('unit_id', $unit->id));
        });
    }

    public function updates(): HasMany
    {
        return $this->hasMany(IssueUpdate::class);
    }

    public function photos(): HasMany
    {
        return $this->hasMany(IssuePhoto::class);
    }

    public function translations(): HasMany
    {
        return $this->hasMany(IssueTranslation::class);
    }

    public function normalizedOriginalLanguage(): string
    {
        return LocaleSupport::normalize($this->original_language);
    }

    public function localizedDescription(?string $locale = null): string
    {
        $locale = LocaleSupport::normalize($locale ?? app()->getLocale());
        $description = (string) $this->description;

        if ($locale === $this->normalizedOriginalLanguage()) {
            return $description;
        }

        $row = $this->relationLoaded('translations')
            ? $this->translations->first(
                fn (IssueTranslation $translation) => $translation->locale === $locale
                    && $translation->status === IssueTranslationStatus::Completed
                    && filled($translation->description),
            )
            : $this->translations()
                ->where('locale', $locale)
                ->where('status', IssueTranslationStatus::Completed)
                ->whereNotNull('description')
                ->first();

        if ($row instanceof IssueTranslation && filled($row->description)) {
            return (string) $row->description;
        }

        return $description;
    }

    public function hasCompletedTranslationFor(string $locale): bool
    {
        $locale = LocaleSupport::normalize($locale);

        if ($locale === $this->normalizedOriginalLanguage()) {
            return true;
        }

        $row = $this->findCompletedTranslation($locale);

        return $row instanceof IssueTranslation && filled($row->description);
    }

    public function descriptionMissingForDisplayLocale(string $locale): bool
    {
        $locale = LocaleSupport::normalize($locale);

        return $locale !== $this->normalizedOriginalLanguage()
            && ! $this->hasCompletedTranslationFor($locale);
    }

    public function descriptionForDisplayLocale(string $locale): string
    {
        $locale = LocaleSupport::normalize($locale);

        if ($locale === $this->normalizedOriginalLanguage()) {
            return (string) $this->description;
        }

        $row = $this->findCompletedTranslation($locale);

        if ($row instanceof IssueTranslation && filled($row->description)) {
            return (string) $row->description;
        }

        return __('issues.show.description_not_translated', [], $locale);
    }

    private function findCompletedTranslation(string $locale): ?IssueTranslation
    {
        $locale = LocaleSupport::normalize($locale);

        if ($this->relationLoaded('translations')) {
            $row = $this->translations->first(
                fn (IssueTranslation $translation) => $translation->locale === $locale
                    && $translation->status === IssueTranslationStatus::Completed
                    && filled($translation->description),
            );

            return $row instanceof IssueTranslation ? $row : null;
        }

        return $this->translations()
            ->where('locale', $locale)
            ->where('status', IssueTranslationStatus::Completed)
            ->whereNotNull('description')
            ->first();
    }

    /**
     * @return array<string, string>
     */
    public function completedTranslationMap(): array
    {
        $rows = $this->relationLoaded('translations')
            ? $this->translations
            : $this->translations()->where('status', IssueTranslationStatus::Completed)->get();

        $map = [];
        foreach ($rows as $row) {
            if ($row->status === IssueTranslationStatus::Completed && filled($row->description)) {
                $map[$row->locale] = (string) $row->description;
            }
        }

        return $map;
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * Tot goedkeuring blijven beschrijving + foto's geblurd (moderatie van
     * QR-inzendingen om compromitterende inhoud te voorkomen).
     */
    public function isApproved(): bool
    {
        return $this->approved_at !== null;
    }

    /**
     * Een gesloten melding mag geen taken of updates meer ontvangen.
     */
    public function isClosed(): bool
    {
        return $this->status === TaskStatus::Closed;
    }

    /** QR-meldingen die nog wachten op goedkeuring (niet afgewezen/gesloten). */
    public function scopePendingReview(Builder $query): Builder
    {
        return $query
            ->whereNull('approved_at')
            ->where('status', '!=', TaskStatus::Closed);
    }

}
