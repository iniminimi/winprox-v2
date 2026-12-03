<?php

declare(strict_types=1);

namespace App\Actions\Ops;

use App\Enums\HardwareDeviceType;
use App\Models\Camera;
use App\Models\ClockPoint;
use App\Models\HardwareDevice;
use App\Models\Screen;
use App\Models\Unit;
use App\Support\Ops\HardwareMac;
use Illuminate\Support\Collection;

/**
 * Waar een scherm uit de inventaris gekoppeld is (een Clock Point of een Unit)
 * en welke box-camera daar hoort. Zelfde plek als de ping van het scherm:
 * eerst een Clock Point met die MAC, anders een gekoppeld scherm onder een Unit.
 */
final class ResolveScreenCameraPlacesAction
{
    /**
     * @param  iterable<int, HardwareDevice>  $devices
     * @return array<int, array{place: ClockPoint|Unit, column: string, tenant_id: int, label: string, camera: ?Camera}>
     */
    public function handle(iterable $devices): array
    {
        $screens = Collection::wrap($devices)
            ->filter(fn (HardwareDevice $device) => $device->type === HardwareDeviceType::ClockDisplay
                && HardwareMac::isValid(HardwareMac::normalize($device->mac)))
            ->values();
        if ($screens->isEmpty()) {
            return [];
        }

        $variants = $screens
            ->flatMap(fn (HardwareDevice $device) => HardwareMac::hintVariants($device->mac))
            ->unique()
            ->values()
            ->all();

        $points = ClockPoint::query()
            ->withoutGlobalScopes()
            ->with(['tenant'])
            ->whereIn('display_device_hint', $variants)
            ->whereNotNull('display_paired_at')
            ->get();
        $unitScreens = Screen::query()
            ->withoutGlobalScopes()
            ->with([
                'unit' => fn ($query) => $query->withoutGlobalScopes()->with('tenant'),
            ])
            ->whereIn('device_hint', $variants)
            ->whereNotNull('unit_id')
            ->whereNotNull('paired_at')
            ->get();

        $cameras = Camera::query()
            ->withoutGlobalScopes()
            ->where(function ($query) use ($points, $unitScreens): void {
                $query->whereIn('clock_point_id', $points->pluck('id')->all())
                    ->orWhereIn('unit_id', $unitScreens->pluck('unit_id')->all());
            })
            ->get();

        $places = [];
        foreach ($screens as $device) {
            $mac = HardwareMac::normalize($device->mac);
            $point = $points->first(fn (ClockPoint $p) => HardwareMac::normalize($p->display_device_hint) === $mac);
            $unit = $point === null
                ? $unitScreens->first(fn (Screen $s) => HardwareMac::normalize($s->device_hint) === $mac)?->unit
                : null;
            $place = $point ?? $unit;
            if ($place === null) {
                continue;
            }

            $column = $place instanceof ClockPoint ? 'clock_point_id' : 'unit_id';
            $tenantName = trim((string) ($place->tenant?->name ?? ''));
            $placeLabel = __($place instanceof ClockPoint ? 'ops.devices.placement_clock_point' : 'ops.devices.placement_unit')
                .': '.$place->name;

            $places[(int) $device->id] = [
                'place' => $place,
                'column' => $column,
                'tenant_id' => (int) $place->tenant_id,
                'label' => $tenantName !== '' ? $tenantName.' · '.$placeLabel : $placeLabel,
                'camera' => $cameras->first(fn (Camera $camera) => (int) $camera->{$column} === (int) $place->id),
            ];
        }

        return $places;
    }
}
