<?php

declare(strict_types=1);

namespace App\Actions\Ota;

use App\Models\HardwareDevice;
use App\Models\PlatformOtaSetting;
use Illuminate\Support\Facades\URL;

/**
 * OTA-velden voor het ping-antwoord van één prikklok.
 * - ota_window: altijd (config ota.window).
 * - update: alleen bij een actieve uitrol, noodrem uit, juiste variant en een andere versie.
 *   De url is tijdelijk en ondertekend voor dit ene toestel; de download vraagt ook de sleutel.
 * - ota_command rollback: alleen na een klik van de superuser, voor de versie die nu draait.
 */
final class BuildOtaPingPayloadAction
{
    /**
     * @return array<string, mixed>
     */
    public function handle(?HardwareDevice $device): array
    {
        $payload = [
            'ota_window' => [
                'from' => (string) config('ota.window.from'),
                'until' => (string) config('ota.window.until'),
            ],
        ];
        if ($device === null || ! $device->otaCapable()) {
            return $payload;
        }

        if ($device->ota_rollback_requested_at !== null
            && $device->ota_rollback_from !== null
            && $device->ota_rollback_from === $device->firmware_version) {
            $payload['ota_command'] = ['action' => 'rollback', 'from' => $device->ota_rollback_from];

            return $payload;
        }

        $rollout = $device->ota_rollout_id !== null ? $device->otaRollout()->with('release')->first() : null;
        $release = $rollout?->release;
        if ($rollout === null || $release === null || ! $rollout->isActive()) {
            return $payload;
        }
        if ($release->variant->value !== $device->ota_variant || $release->version === $device->firmware_version) {
            return $payload;
        }
        if (PlatformOtaSetting::updatesStopped()) {
            return $payload;
        }

        $payload['update'] = [
            'version' => $release->version,
            'variant' => $release->variant->value,
            'size' => $release->size,
            'sha256' => $release->sha256,
            'sig' => $release->signature,
            'url' => URL::temporarySignedRoute(
                'api.v1.time.clock-displays.firmware',
                now()->addMinutes((int) config('ota.url_ttl_minutes')),
                ['release' => $release->id, 'device' => $device->id],
            ),
        ];

        return $payload;
    }
}
