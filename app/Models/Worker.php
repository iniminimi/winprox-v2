<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

class Worker extends Model
{
    use BelongsToTenant, HasFactory;

    /** Standaard contractuele weeknorm: 38 uur. Null blijft “geen norm”. */
    public const DEFAULT_WEEKLY_CONTRACT_MINUTES = 2280;

    /**
     * Standaardwerkregeling: het contract gelijk verdeeld over ma–vr,
     * de rest op vrijdag zodat de som exact de weeknorm is. Za/zo = 0.
     * 2280 → [456, 456, 456, 456, 456, 0, 0].
     *
     * @return array<int, int>
     */
    public static function defaultWeekPattern(int $contractMinutes): array
    {
        $perDay = intdiv($contractMinutes, 5);

        return [
            1 => $perDay,
            2 => $perDay,
            3 => $perDay,
            4 => $perDay,
            5 => $contractMinutes - ($perDay * 4),
            6 => 0,
            7 => 0,
        ];
    }

    protected $fillable = [
        'tenant_id',
        'user_id',
        'internal_team_id',
        'default_unit_id',
        'first_name',
        'last_name',
        'field_icon_slug',
        'field_icon_failed_attempts',
        'field_icon_locked_at',
        'is_active',
        'clocks_all_locations',
        'is_teamleader',
        'is_external',
        'company_name',
        'import_batch_id',
        'created_by_worker_id',
        'needs_admin_follow_up',
        'email',
        'phone',
        'weekly_contract_minutes',
        'ssin',
        'photo_path',
        'clock_pin_hash',
        'clock_device_id',
        'clock_reminders',
    ];

    protected $hidden = [
        'clock_pin_hash',
    ];

    protected $casts = [
        'field_icon_failed_attempts' => 'integer',
        'field_icon_locked_at' => 'datetime',
        'is_active' => 'boolean',
        'clock_reminders' => 'boolean',
        'clocks_all_locations' => 'boolean',
        'is_teamleader' => 'boolean',
        'needs_admin_follow_up' => 'boolean',
        'is_external' => 'boolean',
        'weekly_contract_minutes' => 'integer',
        'ssin' => 'encrypted',
    ];

    public function team(): BelongsTo
    {
        return $this->belongsTo(InternalTeam::class, 'internal_team_id');
    }

    public function defaultUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'default_unit_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function locations(): BelongsToMany
    {
        return $this->belongsToMany(Location::class, 'location_worker')->withTimestamps();
    }

    /**
     * Een medewerker met gekozen locaties ziet uitvoerders van die locaties
     * en uitvoerders die overal mogen inklokken (eigen vlag of team).
     *
     * @param  Builder<Worker>  $query
     * @return Builder<Worker>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $this->scopeVisibleForLocations($query, $user->accessibleLocationIds());
    }

    /**
     * Zelfde zichtbaarheid als visibleTo, op een lijst locaties (null = alle).
     *
     * @param  list<int>|null  $allowed
     */
    public function scopeVisibleForLocations(Builder $query, ?array $allowed): Builder
    {
        if ($allowed === null) {
            return $query;
        }

        return $query->where(function (Builder $inner) use ($allowed) {
            $inner->where('workers.clocks_all_locations', true)
                ->orWhereHas('team', fn (Builder $team) => $team->where('clocks_all_locations', true))
                ->orWhereHas(
                    'locations',
                    fn (Builder $locations) => $locations->whereIn('locations.id', $allowed),
                );
        });
    }

    /**
     * Uitvoerders die op deze vestiging mogen inklokken: overal-vlag (eigen
     * of team) of gekoppeld aan de vestiging. Lege koppeling zonder vlag =
     * nergens.
     *
     * @param  Builder<Worker>  $query
     * @return Builder<Worker>
     */
    public function scopeClocksAtLocation(Builder $query, int $locationId): Builder
    {
        return $query->where(function (Builder $inner) use ($locationId) {
            $inner->where('workers.clocks_all_locations', true)
                ->orWhereHas('team', fn (Builder $team) => $team->where('clocks_all_locations', true))
                ->orWhereHas('locations', fn (Builder $locations) => $locations->where('locations.id', $locationId));
        });
    }

    public function isVisibleTo(User $user): bool
    {
        $allowed = $user->accessibleLocationIds();

        if ($allowed === null || $this->clocksAllLocations()) {
            return true;
        }

        return array_intersect($this->assignedLocationIds(), $allowed) !== [];
    }

    /**
     * @return list<int>
     */
    public function assignedLocationIds(): array
    {
        return $this->relationLoaded('locations')
            ? $this->locations->pluck('id')->map(fn ($id) => (int) $id)->values()->all()
            : $this->locations()->pluck('locations.id')->map(fn ($id) => (int) $id)->values()->all();
    }

    public function teamDocuments(): HasMany
    {
        return $this->hasMany(TeamDocument::class);
    }

    public function teamAnnouncements(): HasMany
    {
        return $this->hasMany(TeamAnnouncement::class);
    }

    public function devices(): HasMany
    {
        return $this->hasMany(WorkerDevice::class);
    }

    public function passkeyCredentials(): HasMany
    {
        return $this->hasMany(WorkerPasskeyCredential::class);
    }

    public function plannedShifts(): HasMany
    {
        return $this->hasMany(PlannedShift::class);
    }

    public function workShifts(): HasMany
    {
        return $this->hasMany(WorkShift::class);
    }

    public function workVisits(): HasMany
    {
        return $this->hasMany(WorkVisit::class);
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(WorkerNotification::class);
    }

    public function weekdayMinutes(): HasMany
    {
        return $this->hasMany(WorkerWeekdayMinute::class);
    }

    public function clockDevice(): BelongsTo
    {
        return $this->belongsTo(WorkerDevice::class, 'clock_device_id');
    }

    public function hasClockPin(): bool
    {
        return is_string($this->clock_pin_hash) && $this->clock_pin_hash !== '';
    }

    public function displayName(): string
    {
        return trim($this->first_name.' '.$this->last_name);
    }

    /**
     * Afdruklabel: achternaam langer dan 15 tekens krijgt een punt, zodat de rij op één regel blijft.
     */
    public static function printDisplayName(string $firstName, string $lastName, int $lastNameMax = 15): string
    {
        $first = trim($firstName);
        $last = trim($lastName);
        if ($last !== '' && mb_strlen($last) > $lastNameMax) {
            $last = mb_substr($last, 0, $lastNameMax).'.';
        }

        return trim($first.' '.$last);
    }

    public function photoPublicUrl(): ?string
    {
        $path = $this->photo_path;
        if (! is_string($path) || $path === '') {
            return null;
        }

        return Storage::disk('public')->url($path);
    }

    public function initialsLetter(): string
    {
        $name = trim((string) $this->first_name);

        return mb_strtoupper(mb_substr($name !== '' ? $name : '?', 0, 1));
    }

    /** Eigen vlag of team mag overal inklokken (ook op nieuwe vestigingen). */
    public function clocksAllLocations(): bool
    {
        if ((bool) $this->clocks_all_locations) {
            return true;
        }

        $team = $this->relationLoaded('team') ? $this->team : $this->team()->first();

        return $team !== null && (bool) $team->clocks_all_locations;
    }

    /**
     * Inklokken op vestiging L: checkmate-tenant, punt zonder vestiging
     * (null), overal-vlag (eigen of team) of gekoppeld aan L. Lege koppeling
     * zonder vlag = op geen enkele vestiging.
     */
    public function canClockAt(?int $locationId): bool
    {
        // Checkmate: uitvoerders werken op klantadressen, niet op vaste
        // vestigingen — de facility-locatiebeperking geldt niet.
        $tenant = $this->relationLoaded('tenant') ? $this->tenant : $this->tenant()->first();
        if ($tenant !== null && $tenant->checkmateMode()) {
            return true;
        }

        if ($locationId === null || $this->clocksAllLocations()) {
            return true;
        }

        return in_array($locationId, $this->assignedLocationIds(), true);
    }
}
