<?php

declare(strict_types=1);

namespace App\Actions\Ops;

use App\Enums\HardwareDeviceType;
use App\Models\HardwareDevice;
use App\Support\Ops\HardwareMac;

/**
 * Ping van een klokscherm in de inventaris: tijdstip, firmwareversie en geheugen.
 * Zoekt op MAC; een scherm dat niet in de inventaris staat, wordt overgeslagen.
 * Oude firmware stuurt geen versie of geheugen: dan blijven die leeg.
 */
final class RecordHardwareDevicePingAction
{
    private const MAX_HEAP = 16_777_216;

    public function handle(string $mac, ?string $version, ?string $heapFree, ?string $heapMax): ?HardwareDevice
    {
        $normalized = HardwareMac::normalize($mac);
        if (! HardwareMac::isValid($normalized)) {
            return null;
        }

        $device = HardwareDevice::query()
            ->where('mac', $normalized)
            ->where('type', HardwareDeviceType::ClockDisplay->value)
            ->first();
        if ($device === null) {
            return null;
        }

        $device->forceFill([
            'last_ping_at' => now(),
            'firmware_version' => self::version($version),
            'heap_free' => self::bytes($heapFree),
            'heap_max_alloc' => self::bytes($heapMax),
        ])->save();

        return $device;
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
