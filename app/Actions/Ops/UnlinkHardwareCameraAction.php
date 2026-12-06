<?php

declare(strict_types=1);

namespace App\Actions\Ops;

use App\Actions\Cameras\UnlinkCameraAction;
use App\Enums\HardwareDeviceType;
use App\Models\Camera;
use App\Models\HardwareDevice;
use App\Support\Ops\HardwareMac;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * Technieker in Platform > Toestellen: camera los van haar scherm.
 * De sleutel gaat weg, zodat dezelfde camera aan een andere prikklok kan.
 * De rij en de foto's van de oude plek blijven.
 */
final class UnlinkHardwareCameraAction
{
    public function __construct(
        private ResolveScreenCameraPlacesAction $places,
        private UnlinkCameraAction $unlink,
    ) {}

    public function handle(HardwareDevice $device, int $actorUserId): void
    {
        $rows = $this->rowsFor($device);
        if ($rows->isEmpty()) {
            throw new InvalidArgumentException('unlink_camera_none');
        }

        foreach ($rows as $camera) {
            $this->unlink->handle($camera, (int) $camera->tenant_id, $actorUserId);
        }
    }

    /**
     * Toestel-id's op deze pagina waar een camera losgekoppeld kan worden.
     *
     * @param  iterable<int, HardwareDevice>  $devices
     * @return array<int, true>
     */
    public function deviceIds(iterable $devices): array
    {
        $list = Collection::wrap($devices)->values();
        $ids = [];

        foreach ($this->places->handle($list) as $deviceId => $found) {
            $camera = $found['camera'] ?? null;
            if ($camera instanceof Camera && $this->isBound($camera)) {
                $ids[(int) $deviceId] = true;
            }
        }

        $cameras = $list->filter(fn (HardwareDevice $device) => $device->type === HardwareDeviceType::Camera);
        if ($cameras->isEmpty()) {
            return $ids;
        }

        $bound = $this->boundByMac($cameras->all());
        foreach ($cameras as $device) {
            $mac = HardwareMac::normalize($device->mac);
            if ($mac !== null && isset($bound[$mac])) {
                $ids[(int) $device->id] = true;
            }
        }

        return $ids;
    }

    /**
     * @return Collection<int, Camera>
     */
    private function rowsFor(HardwareDevice $device): Collection
    {
        if ($device->type === HardwareDeviceType::ClockDisplay) {
            $found = $this->places->handle([$device])[(int) $device->id] ?? null;
            $camera = $found['camera'] ?? null;

            return $camera instanceof Camera && $this->isBound($camera)
                ? new Collection([$camera])
                : new Collection;
        }

        if ($device->type !== HardwareDeviceType::Camera) {
            return new Collection;
        }

        $mac = HardwareMac::normalize($device->mac);
        if (! HardwareMac::isValid($mac)) {
            return new Collection;
        }

        return Camera::query()
            ->withoutGlobalScopes()
            ->where(function ($query) use ($mac): void {
                $query->whereIn('device_hint', HardwareMac::hintVariants($mac))
                    ->orWhere('expected_mac', $mac);
            })
            ->get()
            ->filter(fn (Camera $camera) => $this->isBound($camera))
            ->values();
    }

    /**
     * @param  array<int, HardwareDevice>  $cameras
     * @return array<string, true>
     */
    private function boundByMac(array $cameras): array
    {
        $macs = [];
        foreach ($cameras as $device) {
            $mac = HardwareMac::normalize($device->mac);
            if (HardwareMac::isValid($mac)) {
                $macs[$mac] = HardwareMac::hintVariants($mac);
            }
        }
        if ($macs === []) {
            return [];
        }

        $hints = array_values(array_unique(array_merge(...array_values($macs))));
        $normalized = array_keys($macs);
        $rows = Camera::query()
            ->withoutGlobalScopes()
            ->where(function ($query) use ($hints, $normalized): void {
                $query->whereIn('device_hint', $hints)->orWhereIn('expected_mac', $normalized);
            })
            ->get()
            ->filter(fn (Camera $camera) => $this->isBound($camera));

        $bound = [];
        foreach ($rows as $camera) {
            foreach ([$camera->device_hint, $camera->expected_mac] as $value) {
                $mac = HardwareMac::normalize($value);
                if ($mac !== null && isset($macs[$mac])) {
                    $bound[$mac] = true;
                }
            }
        }

        return $bound;
    }

    private function isBound(Camera $camera): bool
    {
        return $camera->isLinked()
            || $camera->key_fingerprint !== null
            || ($camera->expected_mac !== null && $camera->expected_mac !== '');
    }
}
