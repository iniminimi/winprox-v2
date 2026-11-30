<?php

declare(strict_types=1);

namespace App\Livewire\Pages;

use App\Models\Camera;
use App\Models\Location;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('components.layouts.app')]
#[Title('WinProx')]
class CamerasIndex extends Component
{
    use WithPagination;

    protected string $paginationTheme = 'tailwind';

    #[Url(as: 'location')]
    public ?int $locationFilter = null;

    public function mount(): void
    {
        $this->authorize('viewAny', Camera::class);
    }

    public function updatedLocationFilter(): void
    {
        $this->resetPage();
    }

    public function render(): View
    {
        $viewer = auth()->user();
        $allowedLocationIds = $viewer instanceof User ? $viewer->accessibleLocationIds() : null;
        if (
            $allowedLocationIds !== null
            && $this->locationFilter !== null
            && ! in_array((int) $this->locationFilter, $allowedLocationIds, true)
        ) {
            $this->locationFilter = null;
        }

        $locations = Location::query()
            ->when($viewer instanceof User, fn ($query) => $query->accessibleTo($viewer))
            ->orderBy('name')
            ->get(['id', 'name', 'address']);

        $query = Camera::query()
            ->with(['unit.location', 'unit.translations', 'clockPoint.location'])
            ->where(fn ($inner) => $inner->whereNotNull('unit_id')->orWhereNotNull('clock_point_id'))
            ->where(function ($keep) {
                $keep->whereNotNull('clock_point_id')
                    ->orWhereNotExists(function ($clock) {
                        $clock->selectRaw('1')
                            ->from('cameras as clock_cameras')
                            ->whereColumn('clock_cameras.tenant_id', 'cameras.tenant_id')
                            ->whereNotNull('clock_cameras.clock_point_id')
                            ->whereNotNull('clock_cameras.device_hint')
                            ->where('clock_cameras.device_hint', '!=', '')
                            ->whereRaw(
                                "REPLACE(REPLACE(UPPER(clock_cameras.device_hint), ':', ''), '-', '') = REPLACE(REPLACE(UPPER(cameras.device_hint), ':', ''), '-', '')",
                            );
                    });
            });

        if ($allowedLocationIds !== null) {
            $query->where(function ($inner) use ($allowedLocationIds) {
                $inner->whereHas('unit', fn ($unit) => $unit->whereIn('location_id', $allowedLocationIds))
                    ->orWhereHas('clockPoint', fn ($point) => $point->whereIn('location_id', $allowedLocationIds));
            });
        }

        if ($this->locationFilter !== null) {
            $locationId = (int) $this->locationFilter;
            $query->where(function ($inner) use ($locationId) {
                $inner->whereHas('unit', fn ($unit) => $unit->where('location_id', $locationId))
                    ->orWhereHas('clockPoint', fn ($point) => $point->where('location_id', $locationId));
            });
        }

        return view('livewire.pages.cameras-index', [
            'cameras' => $query->orderByDesc('id')->paginate(25),
            'locations' => $locations,
        ]);
    }

    /**
     * @return array{name: string, meta: string, href: ?string, linked: bool}
     */
    public function row(Camera $camera): array
    {
        $onClock = $camera->clock_point_id !== null;
        $location = $onClock ? $camera->clockPoint?->location : $camera->unit?->location;
        $viewer = auth()->user();
        $manage = $viewer instanceof User && $viewer->can('update', $camera);

        return [
            'name' => $onClock
                ? (string) ($camera->clockPoint?->name ?: '—')
                : (string) ($camera->unit?->localizedName() ?: '—'),
            'meta' => __('camera.index.meta', [
                'location' => $location?->name ?: $location?->address ?: '—',
                'kind' => $onClock ? __('camera.index.kind_clock') : __('camera.index.kind_unit'),
            ]),
            'href' => $manage
                ? ($onClock
                    ? route('time.clock-displays.pair', $camera->clock_point_id)
                    : ($camera->unit_id !== null ? route('cameras.show', $camera->unit_id) : null))
                : route('cameras.images', $camera),
            'linked' => $camera->isLinked(),
        ];
    }
}
