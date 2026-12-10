<?php

declare(strict_types=1);

namespace App\Actions\Ops;

use App\Enums\HardwareDeviceType;
use App\Models\Camera;
use App\Models\ClockPoint;
use App\Models\HardwareDevice;
use App\Models\Screen;
use App\Support\Ops\HardwareMac;
use InvalidArgumentException;

/**
 * "Opnieuw proberen" bij een camera die wacht op inschrijving via het scherm:
 * Bluetooth gaat een minuut aan op het scherm waarvoor ze klaargezet is én op
 * de camera zelf. Er wordt niets gekoppeld of losgekoppeld.
 */
final class RetryCameraEnrollAction
{
    public function __construct(private ArmHardwareBluetoothAction $arm) {}

    /**
     * @return HardwareDevice het scherm waarop Bluetooth aangezet is
     */
    public function handle(HardwareDevice $camera, int $actorUserId): HardwareDevice
    {
        if ($camera->type !== HardwareDeviceType::Camera) {
            throw new InvalidArgumentException('retry_not_camera');
        }
        $mac = HardwareMac::normalize($camera->mac);
        if (! HardwareMac::isValid($mac)) {
            throw new InvalidArgumentException('retry_not_expected');
        }

        $row = Camera::query()
            ->withoutGlobalScopes()
            ->where('expected_mac', $mac)
            ->first();
        if ($row === null) {
            throw new InvalidArgumentException('retry_not_expected');
        }

        $screen = $this->screenFor($row);
        if ($screen === null) {
            throw new InvalidArgumentException('retry_screen_missing');
        }

        $this->arm->handle($screen, $actorUserId);
        $this->arm->handle($camera, $actorUserId);

        return $screen;
    }

    private function screenFor(Camera $row): ?HardwareDevice
    {
        $hints = [];
        if ($row->clock_point_id !== null) {
            $hints[] = ClockPoint::query()
                ->withoutGlobalScopes()
                ->whereKey($row->clock_point_id)
                ->whereNotNull('display_paired_at')
                ->value('display_device_hint');
        } elseif ($row->unit_id !== null) {
            $hints = Screen::query()
                ->withoutGlobalScopes()
                ->where('unit_id', $row->unit_id)
                ->whereNotNull('paired_at')
                ->pluck('device_hint')
                ->all();
        }

        $macs = collect($hints)
            ->map(fn ($hint) => HardwareMac::normalize($hint))
            ->filter(fn (?string $mac) => HardwareMac::isValid($mac))
            ->unique()
            ->values()
            ->all();
        if ($macs === []) {
            return null;
        }

        return HardwareDevice::query()
            ->where('type', HardwareDeviceType::ClockDisplay->value)
            ->whereIn('mac', $macs)
            ->first();
    }
}
