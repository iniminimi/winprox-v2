<?php

declare(strict_types=1);

namespace App\Actions\Ops;

use App\Actions\Ota\RecordDeviceOtaReportAction;
use App\Enums\HardwareDeviceType;
use App\Models\HardwareDevice;
use App\Support\Ops\HardwareMac;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * Ping van een klokscherm (of statuscheck van een camera) in de inventaris: tijdstip,
 * firmwareversie en geheugen.
 * Zoekt op MAC; een scherm dat niet in de inventaris staat, wordt overgeslagen.
 * Oude firmware stuurt geen versie of geheugen: dan blijven die leeg.
 */
final class RecordHardwareDevicePingAction
{
    private const MAX_HEAP = 16_777_216;

    public function __construct(private RecordDeviceOtaReportAction $ota) {}

    public function handle(
        string $mac,
        ?string $version,
        ?string $heapFree,
        ?string $heapMax,
        ?string $otaVariant = null,
        ?string $otaSlot = null,
        ?string $otaResult = null,
        HardwareDeviceType $type = HardwareDeviceType::ClockDisplay,
    ): ?HardwareDevice {
        // Code vóór de migratie (deploy zonder migrate): niets doen in plaats van falen.
        if (! self::columnsReady()) {
            return null;
        }
        $normalized = HardwareMac::normalize($mac);
        if (! HardwareMac::isValid($normalized)) {
            return null;
        }

        $device = HardwareDevice::query()
            ->where('mac', $normalized)
            ->where('type', $type->value)
            ->first();
        if ($device === null) {
            return null;
        }

        $previousVersion = $device->firmware_version;
        $device->forceFill([
            'last_ping_at' => now(),
            'firmware_version' => self::version($version),
            'heap_free' => self::bytes($heapFree),
            'heap_max_alloc' => self::bytes($heapMax),
        ])->save();

        // Variant, plaats en resultaat van updates op afstand (OTA).
        return $this->ota->handle($device, $previousVersion, $otaVariant, $otaSlot, $otaResult);
    }

    private static ?bool $columnsReady = null;

    private static function columnsReady(): bool
    {
        // Eén keer per proces, en 10 minuten in de cache: niet bij elke ping de schema-query.
        return self::$columnsReady ??= (bool) Cache::remember('ops.hardware_ping_columns', 600, fn (): bool => Schema::hasColumns(
            'hardware_devices',
            ['last_ping_at', 'firmware_version', 'heap_free', 'heap_max_alloc'],
        ));
    }

    /** Voor tests: kolomcheck opnieuw laten doen. */
    public static function forgetColumnCheck(): void
    {
        self::$columnsReady = null;
        Cache::forget('ops.hardware_ping_columns');
    }

    private static function version(?string $value): ?string
    {
        $value = trim((string) $value);

        return preg_match('/^[A-Za-z0-9._-]{1,32}$/', $value) === 1 ? $value : null;
    }

    private static function bytes(?string $value): ?int
    {
        $value = trim((string) $value);
        if (! ctype_digit($value) || strlen($value) > 9) {
            return null;
        }
        $bytes = (int) $value;

        return $bytes <= self::MAX_HEAP ? $bytes : null;
    }
}
