<?php

declare(strict_types=1);

namespace App\Actions\Ops;

use App\Enums\HardwareDeviceType;
use App\Models\HardwareDevice;
use App\Support\Ops\HardwareMac;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Keuzelijsten voor "Aan scherm koppelen" / "Camera vervangen" in Platform > Toestellen:
 * camera's met een MAC, en schermen die op een Clock Point of Unit gekoppeld zijn
 * (laatst gezien bovenaan). Bij elk scherm de serie van de camera die er nu hangt.
 */
final class ListBoxCameraAssignOptionsAction
{
    private const LIMIT = 100;

    public function __construct(private ResolveScreenCameraPlacesAction $places) {}

    /**
     * @return array{cameras: Collection<int, HardwareDevice>, screens: Collection<int, HardwareDevice>, places: array<int, array<string, mixed>>, cameraNames: array<string, string>}
     */
    public function handle(): array
    {
        $cameras = $this->query(HardwareDeviceType::Camera)->get();
        $screens = $this->query(HardwareDeviceType::ClockDisplay)->get();
        $places = $this->places->handle($screens);

        $screens = $screens
            ->filter(fn (HardwareDevice $screen) => isset($places[(int) $screen->id]))
            ->sortByDesc(fn (HardwareDevice $screen) => $places[(int) $screen->id]['last_seen']?->getTimestamp() ?? 0)
            ->values();

        return [
            'cameras' => $cameras,
            'screens' => $screens,
            'places' => $places,
            'cameraNames' => $this->cameraNames($cameras, $places),
        ];
    }

    /** Leesbare naam van een camera: het serienummer, of de MAC als dat ontbreekt. */
    public static function cameraName(?string $serial, ?string $mac): string
    {
        $serial = trim((string) $serial);

        return $serial !== '' && strtolower($serial) !== 'n/a'
            ? $serial
            : (string) (HardwareMac::formatForDisplay($mac) ?? '—');
    }

    /**
     * Naam per camera-MAC, ook voor camera's die nu aan een scherm hangen.
     *
     * @param  Collection<int, HardwareDevice>  $cameras
     * @param  array<int, array<string, mixed>>  $places
     * @return array<string, string>
     */
    private function cameraNames(Collection $cameras, array $places): array
    {
        $names = [];
        foreach ($cameras as $camera) {
            $names[(string) HardwareMac::normalize($camera->mac)] = self::cameraName($camera->serial_number, $camera->mac);
        }
        foreach ($places as $place) {
            foreach ([$place['camera']?->device_hint, $place['camera']?->expected_mac] as $mac) {
                $mac = HardwareMac::normalize($mac);
                if ($mac !== null && ! isset($names[$mac])) {
                    $names[$mac] = self::cameraName(null, $mac);
                }
            }
        }

        return $names;
    }

    /** @return Builder<HardwareDevice> */
    private function query(HardwareDeviceType $type): Builder
    {
        return HardwareDevice::query()
            ->where('type', $type->value)
            ->whereNotNull('mac')
            ->orderBy('serial_number')
            ->limit(self::LIMIT);
    }
}
