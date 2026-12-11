<?php

namespace App\Livewire\Time;

use App\Actions\Time\DeleteWorkerBalanceCheckpointAction;
use App\Actions\Time\ListWorkerBalanceCheckpointsAction;
use App\Actions\Time\SaveWorkerBalanceCheckpointAction;
use App\Actions\Time\WorkerRecupBalanceAction;
use App\Data\Time\SaveBalanceCheckpointData;
use App\Enums\BalanceCheckpointReason;
use App\Http\Requests\Time\SaveBalanceCheckpointRequest;
use App\Livewire\Concerns\ProvidesTimeNavAlarmCount;
use App\Models\ClockPoint;
use App\Models\InternalTeam;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Worker;
use App\Models\WorkerBalanceCheckpoint;
use App\Models\WorkShift;
use App\Support\Tenancy;
use App\Support\Time\TimeModuleAccess;
use App\Support\Time\WorkDurationFormatter;
use App\Support\Validation\TextDescriptionLimits;
use Carbon\Carbon;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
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

    /** Uitvoerder waarvan het ijkpuntenvenster open staat. */
    public ?int $balanceWorkerId = null;

    public string $balanceDate = '';

    public string $balanceReason = '';

    public string $balanceAmount = '';

    public string $balanceDescription = '';

    public function boot(): void
    {
        abort_unless(TimeModuleAccess::rosterEnabledForTenantId((int) Tenancy::id()), 403);
    }

    public function mount(): void
    {
        $this->authorize('viewAny', WorkShift::class);
        TimeModuleAccess::assertEnabledForTenantId((int) Tenancy::id());
    }

    public function applyFilters(): void
    {
    }

    /** Na ijkpunten per locatie: saldi opnieuw tonen. */
    #[On('balance-batch-saved')]
    public function refreshBalances(): void
    {
    }

    public function openBalance(int $workerId, ListWorkerBalanceCheckpointsAction $list): void
    {
        $worker = $this->balanceWorker($workerId);
        $this->resetErrorBag();
        $this->balanceWorkerId = (int) $worker->id;
        $this->balanceDate = now()->toDateString();
        $this->balanceReason = $list->handle($this->tenant(), $worker)->isEmpty()
            ? BalanceCheckpointReason::Start->value
            : BalanceCheckpointReason::Payout->value;
        $this->balanceAmount = '';
        $this->balanceDescription = '';
    }

    public function closeBalance(): void
    {
        $this->balanceWorkerId = null;
        $this->resetErrorBag();
    }

    public function saveBalance(SaveWorkerBalanceCheckpointAction $save): void
    {
        if ($this->balanceWorkerId === null) {
            return;
        }
        $worker = $this->balanceWorker($this->balanceWorkerId);
        $this->resetErrorBag();

        $minutes = WorkDurationFormatter::parseSigned($this->balanceAmount);
        if ($minutes === null) {
            $this->addError('balanceAmount', __('time.balance.errors.amount'));

            return;
        }

        $input = [
            'date' => $this->balanceDate,
            'reason' => $this->balanceReason,
            'balance_minutes' => $minutes,
            'description' => $this->balanceDescription,
        ];

        try {
            Validator::make($input, SaveBalanceCheckpointRequest::rulesFor())->validate();
            $save->handle(
                $this->tenant(),
                new SaveBalanceCheckpointData(
                    (int) $worker->id,
                    $input['date'],
                    BalanceCheckpointReason::from($input['reason']),
                    $minutes,
                    $input['description'],
                ),
                auth()->id(),
            );
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                $this->addError($this->balanceField($field), (string) ($messages[0] ?? ''));
            }

            return;
        }

        $this->balanceAmount = '';
        $this->balanceDescription = '';
        $this->balanceReason = BalanceCheckpointReason::Payout->value;
    }

    public function deleteBalance(int $checkpointId, DeleteWorkerBalanceCheckpointAction $delete): void
    {
        if ($this->balanceWorkerId === null) {
            return;
        }
        $worker = $this->balanceWorker($this->balanceWorkerId);
        $checkpoint = WorkerBalanceCheckpoint::query()
            ->where('worker_id', $worker->id)
            ->findOrFail($checkpointId);

        $delete->handle($this->tenant(), $checkpoint, auth()->id());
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
        $balanceWorker = null;
        foreach ($workers as $worker) {
            $row = $byWorker[(int) $worker->id] ?? null;
            $months = $row['months'] ?? array_fill(1, 12, 0);
            $total = $row['total'] ?? 0;
            if ((int) $worker->id === $this->balanceWorkerId) {
                $balanceWorker = $worker;
            }
            if (! $worker->is_active && $total === 0 && ($row['checkpoint'] ?? null) === null) {
                continue;
            }
            $rows[] = [
                'id' => (int) $worker->id,
                'name' => $worker->displayName(),
                'months' => $months,
                'carry' => $row['carry'] ?? 0,
                'total' => $total,
                'checkpoint' => $row['checkpoint'] ?? null,
            ];
        }

        $canManage = $viewer instanceof User
            && $workers->isNotEmpty()
            && $viewer->can('manageBalance', $workers->first());
        $checkpoints = $balanceWorker instanceof Worker && $tenant instanceof Tenant
            ? app(ListWorkerBalanceCheckpointsAction::class)->handle($tenant, $balanceWorker)
            : collect();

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

        return view('livewire.time.overtime-index', [
            'rows' => $rows,
            'year' => $year,
            'canManage' => $canManage,
            'balanceWorker' => $balanceWorker,
            'checkpoints' => $checkpoints,
            'reasons' => BalanceCheckpointReason::cases(),
            'descriptionMax' => TextDescriptionLimits::MAX,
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

    private function tenant(): Tenant
    {
        return Tenant::query()->findOrFail((int) Tenancy::id());
    }

    private function balanceWorker(int $workerId): Worker
    {
        $viewer = auth()->user();
        $worker = Worker::query()
            ->when($viewer instanceof User, fn ($query) => $query->visibleTo($viewer))
            ->findOrFail($workerId);
        $this->authorize('manageBalance', $worker);

        return $worker;
    }

    private function balanceField(string $field): string
    {
        return match ($field) {
            'date' => 'balanceDate',
            'reason' => 'balanceReason',
            'description' => 'balanceDescription',
            default => 'balanceAmount',
        };
    }

    /**
     * Team beperkt op het team van de uitvoerder. Clock point beperkt op wie dit
     * jaar daar een gesloten dienst heeft. Het saldo zelf blijft het jaarsaldo.
     *
     * @return \Illuminate\Support\Collection<int, Worker>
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
}
