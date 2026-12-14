<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\FirmwareRolloutStatus;
use App\Enums\HardwareDeviceCondition;
use App\Enums\HardwareDeviceStatus;
use App\Enums\HardwareDeviceType;
use App\Enums\OtaDeviceFilter;
use App\Enums\OtaDeviceState;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class HardwareDevice extends Model
{
    use HasFactory;

    protected $fillable = [
        'brand',
        'type',
        'model',
        'sku',
        'serial_number',
        'mac',
        'tenant_id',
        'clock_point_id',
        'status',
        'condition',
        'sn_scanned_at',
        'mac_set_at',
        'assigned_to_tenant_at',
        'installed_at',
        'last_seen_at',
        'flashed_at',
        'returned_at',
        'retired_at',
        'purchase_ref',
        'purchased_at',
        'notes',
        'wifi_ssid',
        'wifi_password',
        'card_pull',
        'ble_until',
        'last_ping_at',
        'firmware_version',
        'heap_free',
        'heap_max_alloc',
        'ota_variant',
        'ota_slot',
        'ota_previous_version',
        'ota_rollout_id',
        'ota_state',
        'ota_last_result',
        'ota_last_result_at',
        'ota_rollback_requested_at',
        'ota_rollback_from',
        'is_test_device',
        'ota_window_from',
        'ota_window_until',
        'ota_offered_at',
    ];

    protected $hidden = [
        'wifi_password',
    ];

    protected function casts(): array
    {
        return [
            'type' => HardwareDeviceType::class,
            'status' => HardwareDeviceStatus::class,
            'condition' => HardwareDeviceCondition::class,
            'sn_scanned_at' => 'datetime',
            'mac_set_at' => 'datetime',
            'assigned_to_tenant_at' => 'datetime',
            'installed_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'flashed_at' => 'datetime',
            'returned_at' => 'datetime',
            'retired_at' => 'datetime',
            'purchased_at' => 'datetime',
            'wifi_password' => 'encrypted',
            'ble_until' => 'datetime',
            'last_ping_at' => 'datetime',
            'heap_free' => 'integer',
            'heap_max_alloc' => 'integer',
            'ota_state' => OtaDeviceState::class,
            'ota_last_result_at' => 'datetime',
            'ota_rollback_requested_at' => 'datetime',
            'is_test_device' => 'boolean',
            'ota_offered_at' => 'datetime',
        ];
    }

    /** Grootste interne blok onder de drempel (config ops.device_health): ping, TLS en Bluetooth wankelen. */
    public function lowMemory(): bool
    {
        return $this->heap_max_alloc !== null
            && $this->heap_max_alloc < (int) config('ops.device_health.min_max_alloc');
    }

    /** Het scherm pingde ooit, maar al langer dan de drempel niet meer. */
    public function pingStale(): bool
    {
        return $this->last_ping_at !== null
            && $this->last_ping_at->lt(now()->subMinutes((int) config('ops.device_health.ping_stale_minutes')));
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function clockPoint(): BelongsTo
    {
        return $this->belongsTo(ClockPoint::class);
    }

    public function otaRollout(): BelongsTo
    {
        return $this->belongsTo(FirmwareRollout::class, 'ota_rollout_id');
    }

    /** Draait firmware met twee plaatsen (ota_0/ota_1) en een gekende variant. */
    public function otaCapable(): bool
    {
        return $this->ota_variant !== null && str_starts_with((string) $this->ota_slot, 'ota_');
    }

    /** Soorten toestellen met updates op afstand: prikklokken en de camera in de doos. */
    public const OTA_TYPES = [HardwareDeviceType::ClockDisplay, HardwareDeviceType::Camera];

    /** @return list<string> */
    public static function otaTypeValues(): array
    {
        return array_map(fn (HardwareDeviceType $type): string => $type->value, self::OTA_TYPES);
    }

    /** Toestellen die firmware voor updates op afstand draaien (gekende variant): prikklokken en camera's. */
    public function scopeOtaClocks(Builder $query): void
    {
        $query->whereIn('type', self::otaTypeValues())->whereNotNull('ota_variant');
    }

    /**
     * Filter van de tellers op "Updates op afstand".
     *
     * @param  array<string, string>  $latestVersions  variant => nieuwste goedgekeurde versie
     */
    public function scopeOtaFilter(Builder $query, OtaDeviceFilter $filter, array $latestVersions): void
    {
        match ($filter) {
            OtaDeviceFilter::Latest => $latestVersions === []
                ? $query->whereRaw('1 = 0')
                : $query->where(function (Builder $q) use ($latestVersions): void {
                    foreach ($latestVersions as $variant => $version) {
                        $q->orWhere(fn (Builder $v) => $v->where('ota_variant', $variant)->where('firmware_version', $version));
                    }
                }),
            OtaDeviceFilter::Waiting => $query->where('ota_state', OtaDeviceState::Waiting->value)
                ->whereHas('otaRollout', fn (Builder $r) => $r->where('status', FirmwareRolloutStatus::Active->value)),
            OtaDeviceFilter::Returned => $query->whereIn('ota_state', [
                OtaDeviceState::RolledBack->value,
                OtaDeviceState::Failed->value,
                OtaDeviceState::RollbackDone->value,
            ]),
            OtaDeviceFilter::Test => $query->where('is_test_device', true),
            OtaDeviceFilter::All => $query,
        };
    }

    public function events(): HasMany
    {
        return $this->hasMany(HardwareDeviceEvent::class);
    }
}
