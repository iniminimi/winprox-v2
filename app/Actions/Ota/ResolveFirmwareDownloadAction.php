<?php

declare(strict_types=1);

namespace App\Actions\Ota;

use App\Models\FirmwareRelease;
use App\Models\HardwareDevice;
use App\Models\PlatformOtaSetting;
use App\Support\Ops\HardwareMac;
use Illuminate\Support\Facades\Storage;

/**
 * Mag dit toestel dit beeld nu downloaden? Ondertekende url (route), sleutel
 * (middleware) én: dezelfde MAC, de release van zijn actieve uitrol, noodrem uit.
 * Geeft het pad op de private disk, of null.
 */
final class ResolveFirmwareDownloadAction
{
    public function handle(FirmwareRelease $release, HardwareDevice $device, string $mac): ?string
    {
        if (HardwareMac::normalize($mac) !== $device->mac) {
            return null;
        }
        $rollout = $device->otaRollout;
        if ($rollout === null || ! $rollout->isActive() || (int) $rollout->firmware_release_id !== (int) $release->id) {
            return null;
        }
        if ($release->variant->value !== $device->ota_variant || PlatformOtaSetting::updatesStopped()) {
            return null;
        }
        if (! Storage::disk((string) config('ota.disk'))->exists($release->path)) {
            return null;
        }

        return $release->path;
    }
}
