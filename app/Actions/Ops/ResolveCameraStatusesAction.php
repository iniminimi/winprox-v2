<?php

declare(strict_types=1);

namespace App\Actions\Ops;

use App\Enums\CameraLinkStatus;
use App\Enums\HardwareDeviceType;
use App\Models\Camera;
use App\Models\HardwareDevice;
use App\Support\Ops\HardwareMac;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Wifi-status van een camera uit de inventaris, gezocht op haar MAC:
 * - Linked: gekoppeld (eigen camera_key) en contact in de laatste ONLINE_MINUTES;
 * - Expected: in Toestellen klaargezet voor een scherm, nog niet ingeschreven;
 * - Waiting: wel contact (de camera vraagt op MAC naar opdrachten), nog geen camera_key;
 * - Offline: ooit contact, nu stil;
 * - NeverSeen: nog nooit contact.
 * Laatste contact = het jongste van cameras.last_seen_at en hardware_devices.last_seen_at.
 */
final class ResolveCameraStatusesAction
{
    public const ONLINE_MINUTES = 2;

    /**
     * @param  iterable<int, HardwareDevice>  $devices
     * @return array<int, array{status: CameraLinkStatus, camera_id: ?string, last_seen: ?CarbonInterface, flashed_at: ?CarbonInterface, place: ?string, tenant: ?string}>
     */
    public function handle(iterable $devices): array
    {
        $cameras = Collection::wrap($devices)
            ->filter(fn (HardwareDevice $device) => $device->type === HardwareDeviceType::Camera);
        if ($cameras->isEmpty()) {
            return [];
        }

        $macs = $cameras
            ->map(fn (HardwareDevice $device) => HardwareMac::normalize($device->mac))
            ->filter(fn (?string $mac) => HardwareMac::isValid($mac))
            ->unique()
            ->values();
        $linked = $macs->isEmpty()
            ? collect()
            : Camera::query()
                ->withoutGlobalScopes()
                ->with([
                    'clockPoint' => fn ($q) => $q->withoutGlobalScopes(),
                    'unit' => fn ($q) => $q->withoutGlobalScopes(),
                    'tenant',
                ])
                ->whereIn('device_hint', $macs->all())
                ->get()
                // Een gekoppelde rij wint van een oude, ontkoppelde rij met dezelfde MAC.
                ->sortBy(fn (Camera $camera) => $camera->isLinked() ? 1 : 0)
                ->keyBy('device_hint');

        $expected = $macs->isEmpty()
            ? collect()
            : Camera::query()
                ->withoutGlobalScopes()
                ->with([
                    'clockPoint' => fn ($q) => $q->withoutGlobalScopes(),
                    'unit' => fn ($q) => $q->withoutGlobalScopes(),
                    'tenant',
                ])
                ->whereIn('expected_mac', $macs->all())
                ->get()
                ->keyBy('expected_mac');

        $onlineAfter = now()->subMinutes(self::ONLINE_MINUTES);
        $statuses = [];
        foreach ($cameras as $device) {
            $camera = $linked->get((string) HardwareMac::normalize($device->mac));
            $isLinked = $camera instanceof Camera && $camera->isLinked();

            $lastSeen = $device->last_seen_at;
            if ($isLinked && $camera->last_seen_at !== null
                && ($lastSeen === null || $camera->last_seen_at->gt($lastSeen))) {
                $lastSeen = $camera->last_seen_at;
            }

            $recent = $lastSeen !== null && $lastSeen->gt($onlineAfter);
            $waitingAt = $expected->get((string) HardwareMac::normalize($device->mac));
            $status = match (true) {
                $recent && $isLinked => CameraLinkStatus::Linked,
                $waitingAt !== null => CameraLinkStatus::Expected,
                $recent => CameraLinkStatus::Waiting,
                $lastSeen !== null => CameraLinkStatus::Offline,
                $device->flashed_at !== null => CameraLinkStatus::Flashed,
                default => CameraLinkStatus::NeverSeen,
            };

            $statuses[(int) $device->id] = [
                'status' => $status,
                'camera_id' => $camera?->shortId(),
                'last_seen' => $lastSeen,
                'flashed_at' => $device->flashed_at,
                'place' => $isLinked
                    ? ($camera->clockPoint?->name ?? $camera->unit?->name)
                    : ($waitingAt?->clockPoint?->name ?? $waitingAt?->unit?->name),
                'tenant' => $isLinked ? $camera->tenant?->name : $waitingAt?->tenant?->name,
            ];
        }

        return $statuses;
    }
}
