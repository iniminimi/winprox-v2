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
 * Hoe een camera uit de inventaris ervoor staat in WinProx: gekoppeld en online,
 * gekoppeld maar stil (offline), of nog niet gekoppeld. Gezocht op haar MAC.
 */
final class ResolveCameraStatusesAction
{
    public const ONLINE_MINUTES = 2;

    /**
     * @param  iterable<int, HardwareDevice>  $devices
     * @return array<int, array{status: CameraLinkStatus, camera_id: ?string, last_seen: ?CarbonInterface}>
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
                ->whereIn('device_hint', $macs->all())
                ->get()
                ->keyBy('device_hint');

        $statuses = [];
        foreach ($cameras as $device) {
            $camera = $linked->get((string) HardwareMac::normalize($device->mac));
            if (! $camera instanceof Camera || ! $camera->isLinked()) {
                $statuses[(int) $device->id] = [
                    'status' => CameraLinkStatus::NotLinked,
                    'camera_id' => $camera?->shortId(),
                    'last_seen' => null,
                ];

                continue;
            }

            $online = $camera->last_seen_at !== null
                && $camera->last_seen_at->gt(now()->subMinutes(self::ONLINE_MINUTES));
            $statuses[(int) $device->id] = [
                'status' => $online ? CameraLinkStatus::Linked : CameraLinkStatus::Offline,
                'camera_id' => $camera->shortId(),
                'last_seen' => $camera->last_seen_at,
            ];
        }

        return $statuses;
    }
}
