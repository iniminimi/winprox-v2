<?php

declare(strict_types=1);

namespace App\Actions\Ota;

use App\Enums\FirmwareReleaseStatus;
use App\Enums\HardwareDeviceType;
use App\Models\HardwareDevice;
use App\Models\PlatformOtaSetting;
use App\Support\Ota\OtaSchedule;
use Illuminate\Support\Facades\URL;

/**
 * OTA-velden voor het ping-antwoord van één prikklok, of de statuscheck van één camera.
 * - ota_window: altijd. Nachtvenster (config ota.window), het eigen venster van de prikklok,
 *   het gekozen uur bij "Op een tijdstip", of de hele dag bij "Onmiddellijk" (OtaSchedule).
 * - update: alleen bij een actieve uitrol die al gestart is (goedgekeurd tijdstip voorbij),
 *   noodrem uit, juiste variant en een andere versie.
 *   De url is tijdelijk en ondertekend voor dit ene toestel; de download vraagt ook de sleutel.
 * - ota_texts: meldingen op het scherm (bezig / gelukt / niet gelukt) in de taal van de prikklok.
 *   Een camera heeft geen scherm: geen teksten, en de download loopt via haar eigen route.
 * - ota_command rollback: alleen na een klik van de superuser, voor de versie die nu draait.
 */
final class BuildOtaPingPayloadAction
{
    /**
     * @return array<string, mixed>
     */
    public function handle(?HardwareDevice $device, ?string $locale = null): array
    {
        $rollout = $device?->ota_rollout_id !== null ? $device->otaRollout()->with('release')->first() : null;
        $payload = [
            'ota_window' => OtaSchedule::windowFor($device, $rollout),
        ];
        if ($device === null || ! $device->otaCapable()) {
            return $payload;
        }
        $camera = $device->type === HardwareDeviceType::Camera;
        // Teksten voor het scherm tijdens en na een update, in de taal van de prikklok.
        if (! $camera) {
            $payload['ota_texts'] = self::texts($locale);
        }

        if ($device->ota_rollback_requested_at !== null
            && $device->ota_rollback_from !== null
            && $device->ota_rollback_from === $device->firmware_version) {
            $payload['ota_command'] = ['action' => 'rollback', 'from' => $device->ota_rollback_from];

            return $payload;
        }

        $release = $rollout?->release;
        if ($rollout === null || $release === null || ! $rollout->isActive() || ! $rollout->started()
            || $release->status !== FirmwareReleaseStatus::Approved) {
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
                $camera ? 'api.v1.cameras.firmware' : 'api.v1.time.clock-displays.firmware',
                now()->addMinutes((int) config('ota.url_ttl_minutes')),
                ['release' => $release->id, 'device' => $device->id],
            ),
        ];

        return $payload;
    }

    /**
     * @return array{busy: string, done: string, failed: string}
     */
    public static function texts(?string $locale): array
    {
        $locale = in_array($locale, config('locales.supported', []), true) ? (string) $locale : (string) config('locales.default', 'nl');

        return [
            'busy' => (string) trans('screen.ota.busy', [], $locale),
            'done' => (string) trans('screen.ota.done', [], $locale),
            'failed' => (string) trans('screen.ota.failed', [], $locale),
        ];
    }
}
