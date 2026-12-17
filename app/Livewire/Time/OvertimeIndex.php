<?php

namespace App\Livewire\Time;

use App\Actions\Time\SaveWorkerBalanceCheckpointAction;
use App\Actions\Time\WorkerRecupBalanceAction;
use App\Data\Time\SaveBalanceCheckpointData;
use App\Http\Requests\Time\SaveBalanceCheckpointRequest;
use App\Http\Requests\Time\ShowOvertimeDaysRequest;
use App\Livewire\Concerns\ProvidesTimeNavAlarmCount;
use App\Models\ClockPoint;
use App\Models\InternalTeam;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Worker;
use App\Models\WorkShift;
use App\Support\Tenancy;
use App\Support\Time\TimeModuleAccess;
use App\Support\Time\WorkDurationFormatter;
use App\Support\Validation\TextDescriptionLimits;
use Carbon\Carbon;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('WinProx')]
class OvertimeIndex extends Component
{
    use AuthorizesRequests;
    use ProvidesTimeNavAlarmCount;

    #[Url(as: 'team')]
    public ?int $teamFilter = null;

    #[Url(as: 'clock_point')]
    public ?int $clockPointFilter = null;

    /** Overzicht per dag: uitvoerder en maand (1–12) van het open venster. */
    public ?int $dayWorkerId = null;

    public ?int $dayMonth = null;

    /** Opbouw van het saldo van Vandaag: uitvoerder van het open venster. */
    public ?int $todayWorkerId = null;

    /** Saldo van het actieve ijkpunt aanpassen (klik op Begin). */
    public ?int $beginWorkerId = null;

    public string $beginAmount = '';

    public string $beginDescription = '';

    public function boot(): void
    {
        abort_unless(TimeModuleAccess::rosterEnabledForTenantId((int) Tenancy::id()), 403);
    }

    public function mount(): void
    {
        $this->authorize('viewAny', WorkShift::class);
        TimeModuleAccess::assertEnabledForTenantId((int) Tenancy::id());
    }

    public function applyFilters(): void {}

    /** Na ijkpunten per locatie: saldi opnieuw tonen. */
    #[On('balance-batch-saved')]
    public function refreshBalances(): void {}

    public function openDays(int $workerId, int $month): void
    {
        Validator::make(['month' => $month], ShowOvertimeDaysRequest::rulesFor())->validate();
        $this->visibleWorker($workerId);
        $this->dayWorkerId = $workerId;
        $this->dayMonth = $month;
    }

    public function closeDays(): void
    {
        $this->dayWorkerId = null;
        $this->dayMonth = null;
    }

    public function openToday(int $workerId): void
    {
        $this->visibleWorker($workerId);
        $this->todayWorkerId = $workerId;
    }

    public function closeToday(): void
    {
        $this->todayWorkerId = null;
    }

    public function openBegin(int $workerId, WorkerRecupBalanceAction $overtime): void
    {
        $worker = $this->manageableWorker($workerId);
        $checkpoint = $overtime->overview($this->tenant(), [(int) $worker->id])[(int) $worker->id]['checkpoint'];
        abort_if($checkpoint === null, 404);

        $this->resetErrorBag();
        $this->beginWorkerId = (int) $worker->id;
        $this->beginAmount = WorkDurationFormatter::input((int) $checkpoint->balance_minutes);
        $this->beginDescription = (string) ($checkpoint->description ?? '');
    }

    public function closeBegin(): void
    {
        $this->beginWorkerId = null;
        $this->resetErrorBag();
    }

    /** Zelfde dag en reden: SaveWorkerBalanceCheckpointAction werkt het ijkpunt bij (met audit). */
    public function saveBegin(WorkerRecupBalanceAction $overtime, SaveWorkerBalanceCheckpointAction $save): void
    {
        if ($this->beginWorkerId === null) {
            return;
        }
        $worker = $this->manageableWorker($this->beginWorkerId);
        $tenant = $this->tenant();
        $checkpoint = $overtime->overview($tenant, [(int) $worker->id])[(int) $worker->id]['checkpoint'];
        abort_if($checkpoint === null, 404);

        $this->resetErrorBag();
        $minutes = WorkDurationFormatter::parseSigned($this->beginAmount);
        if ($minutes === null) {
            $this->addError('beginAmount', __('time.balance.errors.amount'));

            return;
        }

        $input = [
            'date' => $checkpoint->effective_date->toDateString(),
            'reason' => $checkpoint->reason->value,
            'balance_minutes' => $minutes,
            'description' => $this->beginDescription,
        ];
        try {
            Validator::make($input, SaveBalanceCheckpointRequest::rulesFor())->validate();
            $save->handle(
                $tenant,
                new SaveBalanceCheckpointData(
                    (int) $worker->id,
                    $input['date'],
                    $checkpoint->reason,
                    $minutes,
                    $input['description'],
                ),
                auth()->id(),
            );
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                $this->addError($field === 'description' ? 'beginDescription' : 'beginAmount', (string) ($messages[0] ?? ''));
            }

            return;
        }

        $this->closeBegin();
    }

    public function render(WorkerRecupBalanceAction $overtime)
    {
        $tenant = Tenant::query()->find((int) Tenancy::id());
        $viewer = auth()->user();
        $allowed = $viewer instanceof User ? $viewer->accessibleLocationIds() : null;
        if ($allowed !== null && $this->clockPointFilter !== null) {
            $pointLocation = ClockPoint::query()->whereKey($this->clockPointFilter)->value('location_id');
            if ($pointLocation === null || ! in_array((int) $pointLocation, $allowed, true)) {
                $this->clockPointFilter = null;
            }
        }
        $workers = $tenant instanceof Tenant
            ? $this->workersForFilters($tenant, $viewer instanceof User ? $viewer : null)
            : collect();

        $byWorker = $tenant instanceof Tenant
            ? $overtime->overview($tenant, $workers->pluck('id')->map(fn ($id) => (int) $id)->all())
            : [];

        $rows = [];
        foreach ($workers as $worker) {
            $row = $byWorker[(int) $worker->id] ?? null;
            $months = $row['months'] ?? array_fill(1, 12, 0);
            $total = $row['total'] ?? 0;
            if (! $worker->is_active && $total === 0 && ($row['checkpoint'] ?? null) === null) {
                continue;
            }
            $rows[] = [
                'id' => (int) $worker->id,
                'name' => $worker->displayName(),
                'months' => $months,
                'carry' => $row['carry'] ?? 0,
                'total' => $total,
                // Zonder gegevens is het saldo van vandaag gelijk aan het totaal (0).
                'today' => $row === null ? $total : $row['today'],
                'checkpoint' => $row['checkpoint'] ?? null,
                'with_data' => $row['with_data'] ?? [],
            ];
        }

        $currentMonth = (int) now()->month;
        $visibleMonths = range(1, $currentMonth);
        for ($month = $currentMonth + 1; $month <= 12; $month++) {
            foreach ($rows as $row) {
                if (($row['months'][$month] ?? 0) !== 0) {
                    $visibleMonths[] = $month;
                    break;
                }
            }
        }

        $year = (int) now()->year;
        $monthLabels = [];
        foreach ($visibleMonths as $month) {
            $monthLabels[$month] = Carbon::parse(sprintf('%04d-%02d-01', $year, $month))
                ->locale(app()->getLocale())
                ->translatedFormat('M');
        }

        $dayWorker = null;
        $dayOverview = null;
        if ($this->dayWorkerId !== null && $this->dayMonth !== null && $tenant instanceof Tenant) {
            $dayWorker = $this->visibleWorker($this->dayWorkerId);
            $dayOverview = $overtime->days($tenant, $dayWorker, $this->dayMonth);
        }

        $todayWorker = null;
        $todayOverview = null;
        if ($this->todayWorkerId !== null && $tenant instanceof Tenant) {
            $todayWorker = $this->visibleWorker($this->todayWorkerId);
            $todayOverview = $overtime->untilToday($tenant, $todayWorker);
            // Ijkpunt na vandaag: er is geen saldo van vandaag om uit te leggen.
            if ($todayOverview['today'] === null) {
                $this->todayWorkerId = null;
                $todayWorker = null;
                $todayOverview = null;
            }
        }

        $beginRow = $this->beginWorkerId !== null
            ? collect($rows)->firstWhere('id', $this->beginWorkerId)
            : null;
        $canManage = $viewer instanceof User && $viewer->can('manageBalanceAny', Worker::class);

        return view('livewire.time.overtime-index', [
            'rows' => $rows,
            'canManage' => $canManage,
            'beginRow' => $beginRow,
            'descriptionMax' => TextDescriptionLimits::MAX,
            'dayWorker' => $dayWorker,
            'dayOverview' => $dayOverview,
            'todayWorker' => $todayWorker,
            'todayOverview' => $todayOverview,
            'dayMonthLabel' => $this->dayMonth !== null
                ? Carbon::parse(sprintf('%04d-%02d-01', (int) now()->year, $this->dayMonth))
                    ->locale(app()->getLocale())
                    ->translatedFormat('F Y')
                : null,
            'year' => $year,
            'monthLabels' => $monthLabels,
            'teams' => $tenant instanceof Tenant
                ? InternalTeam::query()->with('translations')->orderBy('sort_order')->orderBy('name')->get()
                : collect(),
            'clockPoints' => $tenant instanceof Tenant
                ? ClockPoint::query()
                    ->when($allowed !== null, fn ($query) => $query->whereIn('location_id', $allowed))
                    ->orderBy('sort_order')
                    ->orderBy('name')
                    ->get()
                : collect(),
            'alarmCount' => $this->timeNavAlarmCount(),
        ]);
    }

    /**
     * Team beperkt op het team van de uitvoerder. Clock point beperkt op wie dit
     * jaar daar een gesloten dienst heeft. Het saldo zelf blijft het jaarsaldo.
     *
     * @return Collection<int, Worker>
     */
    private function workersForFilters(Tenant $tenant, ?User $viewer)
    {
        $yearStart = now()->startOfYear();
        $tomorrow = now()->startOfDay()->addDay();

        return Worker::query()
            ->where('tenant_id', $tenant->id)
            ->when($viewer instanceof User, fn ($query) => $query->visibleTo($viewer))
            ->when($this->teamFilter, fn ($q) => $q->where('internal_team_id', $this->teamFilter))
            ->when($this->clockPointFilter, function ($q) use ($tenant, $yearStart, $tomorrow): void {
                $clockedIds = WorkShift::query()
                    ->where('tenant_id', $tenant->id)
                    ->where('clock_in_clock_point_id', $this->clockPointFilter)
                    ->whereNotNull('clock_out_at')
                    ->where('clock_in_at', '>=', $yearStart)
                    ->where('clock_in_at', '<', $tomorrow)
                    ->distinct()
                    ->pluck('worker_id');
                $q->whereIn('id', $clockedIds);
            })
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->get();
    }

    private function visibleWorker(int $workerId): Worker
    {
        $viewer = auth()->user();

        return Worker::query()
            ->where('tenant_id', (int) Tenancy::id())
            ->when($viewer instanceof User, fn ($query) => $query->visibleTo($viewer))
            ->findOrFail($workerId);
    }

    private function manageableWorker(int $workerId): Worker
    {
        $worker = $this->visibleWorker($workerId);
        $this->authorize('manageBalance', $worker);

        return $worker;
    }

    private function tenant(): Tenant
    {
        return Tenant::query()->findOrFail((int) Tenancy::id());
    }
}
