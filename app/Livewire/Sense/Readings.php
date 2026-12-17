<?php

declare(strict_types=1);

namespace App\Livewire\Sense;

use App\Actions\Sense\BuildSenseReadingsOverviewAction;
use App\Actions\Sense\ListSenseReadingScreensAction;
use App\Actions\Sense\ListSenseReadingsAction;
use App\Data\Sense\SenseReadingCatalog;
use App\Data\Sense\SenseReadingScreenChoice;
use App\Data\Sense\SenseReadingsOverview;
use App\Enums\SenseMetric;
use App\Http\Requests\Sense\ListSenseReadingsRequest;
use App\Http\Requests\Sense\ShowSenseReadingsOverviewRequest;
use App\Models\SensePoint;
use App\Support\Tenancy;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('components.layouts.app')]
#[Title('WinProx')]
class Readings extends Component
{
    use WithPagination;

    #[Url(as: 'location')]
    public string $locationId = '';

    #[Url(as: 'screen')]
    public string $screenId = '';

    #[Url]
    public string $from = '';

    #[Url]
    public string $until = '';

    #[Url(as: 'alarms')]
    public bool $alarmsOnly = false;

    #[Url]
    public string $metric = 'co2';

    public string $place = '';

    public ?int $unitId = null;

    public ?int $clockPointId = null;

    public function mount(ListSenseReadingScreensAction $screens): void
    {
        $this->authorize('viewAny', SensePoint::class);

        $catalog = $screens->handle((int) Tenancy::id(), auth()->user()?->accessibleLocationIds());
        $this->select($catalog, true);

        if ($this->from === '') {
            $this->from = now()->subDays(6)->toDateString();
        }

        if ($this->until === '') {
            $this->until = now()->toDateString();
        }
    }

    public function updatedLocationId(string $value): void
    {
        $catalog = app(ListSenseReadingScreensAction::class)->handle((int) Tenancy::id(), auth()->user()?->accessibleLocationIds());
        $first = $catalog->firstInLocation((int) $value);
        $this->screenId = $first !== null ? (string) $first->sensePointId : '';
        $this->resetPage();
    }

    public function updatedScreenId(): void
    {
        $this->resetPage();
    }

    public function updatedFrom(): void
    {
        $this->resetPage();
    }

    public function updatedUntil(): void
    {
        $this->resetPage();
    }

    public function toggleAlarms(): void
    {
        $this->alarmsOnly = ! $this->alarmsOnly;
        $this->resetPage();
    }

    public function render(ListSenseReadingScreensAction $screens, ListSenseReadingsAction $list, BuildSenseReadingsOverviewAction $overviews): View
    {
        $catalog = $screens->handle((int) Tenancy::id(), auth()->user()?->accessibleLocationIds());
        $choice = $this->select($catalog, false);
        $screensHere = array_values(array_filter(
            $catalog->screens,
            fn (SenseReadingScreenChoice $screen): bool => (string) $screen->locationId === $this->locationId,
        ));

        $readings = null;
        $overview = null;
        $periodError = null;
        $metric = ShowSenseReadingsOverviewRequest::metric($this->metric);
        $this->metric = $metric->value;

        if ($choice !== null) {
            try {
                [$from, $until] = ListSenseReadingsRequest::bounds($this->from, $this->until);
                $readings = $list->handle(
                    (int) Tenancy::id(),
                    $choice->sensePointId,
                    $from,
                    $until,
                    (int) $this->getPage(),
                    $this->alarmsOnly,
                );
                $overview = $overviews->handle((int) Tenancy::id(), $choice->sensePointId, $from, $until, $metric);
            } catch (ValidationException $exception) {
                $periodError = collect($exception->errors())->flatten()->first();
            }
        }

        return view('livewire.sense.readings', [
            'locations' => $catalog->locations,
            'screensHere' => $screensHere,
            'readings' => $readings,
            'overview' => $overview,
            'metrics' => array_map(fn (string $value): SenseMetric => SenseMetric::from($value), ShowSenseReadingsOverviewRequest::metricValues()),
            'weekdays' => $this->weekdayLabels(),
            'courseLabels' => $overview instanceof SenseReadingsOverview ? $this->courseLabels($overview) : [],
            'periodError' => is_string($periodError) ? $periodError : null,
            'alarmsOnly' => $this->alarmsOnly,
            'backUrl' => $this->backUrl(),
            'exportUrl' => $readings instanceof LengthAwarePaginator ? $this->downloadUrl('export') : null,
            'printUrl' => $readings instanceof LengthAwarePaginator ? $this->downloadUrl('print') : null,
        ]);
    }

    private function select(SenseReadingCatalog $catalog, bool $missingIsError): ?SenseReadingScreenChoice
    {
        if ($this->screenId === '') {
            [$unitId, $clockPointId] = ListSenseReadingsRequest::screenIds();
            foreach ($catalog->screens as $screen) {
                if ($unitId !== null && $screen->unitId === $unitId) {
                    $this->screenId = (string) $screen->sensePointId;
                    break;
                }
                if ($clockPointId !== null && $screen->clockPointId === $clockPointId) {
                    $this->screenId = (string) $screen->sensePointId;
                    break;
                }
            }

            if ($missingIsError && ($unitId !== null || $clockPointId !== null) && $this->screenId === '') {
                abort(404);
            }
        }

        $choice = $this->screenId !== '' ? $catalog->find((int) $this->screenId) : null;
        if ($choice === null && $this->screenId !== '' && $missingIsError) {
            abort(404);
        }

        if ($choice === null && $catalog->screens !== []) {
            $choice = $catalog->screens[0];
        }

        if ($choice !== null) {
            $this->locationId = (string) $choice->locationId;
            $this->screenId = (string) $choice->sensePointId;
            $this->place = $choice->name;
            $this->unitId = $choice->unitId;
            $this->clockPointId = $choice->clockPointId;
        }

        return $choice;
    }

    /** @return array<int, string> 1 = maandag */
    private function weekdayLabels(): array
    {
        $monday = CarbonImmutable::parse('2026-12-14')->locale(app()->getLocale());
        $labels = [];
        for ($day = 1; $day <= 7; $day++) {
            $labels[$day] = $monday->addDays($day - 1)->isoFormat('dd');
        }

        return $labels;
    }

    /** @return list<string> vijf tijdstippen onder het verloop */
    private function courseLabels(SenseReadingsOverview $overview): array
    {
        $points = $overview->course->points;
        $count = count($points);
        if ($count === 0) {
            return [];
        }

        $days = (int) $overview->from->startOfDay()->diffInDays($overview->until->startOfDay()) + 1;
        $format = match (true) {
            $days <= 1 => 'H:i',
            $days <= 3 => 'd-m H:i',
            default => 'd-m',
        };

        $labels = [];
        foreach ([0, 1, 2, 3, 4] as $step) {
            $labels[] = $points[(int) round($step * ($count - 1) / 4)]['at']->format($format);
        }

        return array_values(array_unique($labels));
    }

    private function backUrl(): ?string
    {
        // Alleen wie het scherm mag instellen, krijgt de weg terug naar de scherminstellingen.
        if (! (auth()->user()?->can('create', \App\Models\SensePoint::class) ?? false)) {
            return null;
        }

        if ($this->clockPointId !== null) {
            return route('time.clock-displays.pair', $this->clockPointId);
        }

        if ($this->unitId !== null) {
            return route('screens.pair', $this->unitId);
        }

        return null;
    }

    private function downloadUrl(string $kind): string
    {
        $params = array_filter([
            'screen' => $this->screenId,
            'from' => $this->from,
            'until' => $this->until,
            'alarms' => $this->alarmsOnly ? 1 : null,
        ], fn ($value) => $value !== null);

        if ($this->clockPointId !== null) {
            return route('time.clock-displays.sense.'.$kind, ['clockPoint' => $this->clockPointId] + $params);
        }

        return route('screens.sense.'.$kind, ['unit' => $this->unitId] + $params);
    }
}
