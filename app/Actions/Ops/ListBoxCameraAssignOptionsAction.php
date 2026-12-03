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
 * camera's met een MAC, en schermen die op een Clock Point of Unit gekoppeld zijn.
 * Zoeken op serienummer of MAC.
 */
final class ListBoxCameraAssignOptionsAction
{
    private const LIMIT = 100;

    public function __construct(private ResolveScreenCameraPlacesAction $places) {}

    /**
     * @return array{cameras: Collection<int, HardwareDevice>, screens: Collection<int, HardwareDevice>, places: array<int, array{place: mixed, column: string, tenant_id: int, label: string, camera: mixed}>}
     */
    public function handle(string $search = ''): array
    {
        $cameras = $this->query(HardwareDeviceType::Camera, $search)->get();
        $screens = $this->query(HardwareDeviceType::ClockDisplay, $search)->get();
        $places = $this->places->handle($screens);

        return [
            'cameras' => $cameras,
            'screens' => $screens->filter(fn (HardwareDevice $screen) => isset($places[(int) $screen->id]))->values(),
            'places' => $places,
        ];
    }

    /** @return Builder<HardwareDevice> */
    private function query(HardwareDeviceType $type, string $search): Builder
    {
        $search = trim($search);
        $mac = HardwareMac::normalize($search);

        return HardwareDevice::query()
            ->where('type', $type->value)
            ->whereNotNull('mac')
            ->when($search !== '', function (Builder $query) use ($search, $mac): void {
                $query->where(function (Builder $inner) use ($search, $mac): void {
                    $inner->where('serial_number', 'like', '%'.$search.'%');
                    if ($mac !== null) {
                        $inner->orWhere('mac', 'like', '%'.$mac.'%');
                    }
                });
            })
            ->orderBy('serial_number')
            ->limit(self::LIMIT);
    }
}
