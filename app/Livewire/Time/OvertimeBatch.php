<?php

namespace App\Livewire\Time;

use App\Actions\Time\ListBalanceBatchCandidatesAction;
use App\Actions\Time\ListRecentBalanceBatchesAction;
use App\Actions\Time\SaveWorkerBalanceCheckpointBatchAction;
use App\Actions\Time\UndoWorkerBalanceCheckpointBatchAction;
use App\Data\Time\SaveBalanceCheckpointBatchData;
use App\Enums\BalanceCheckpointReason;
use App\Http\Requests\Time\SaveBalanceCheckpointBatchRequest;
use App\Models\Location;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Worker;
use App\Support\Tenancy;
use App\Support\Time\WorkDurationFormatter;
use App\Support\Validation\TextDescriptionLimits;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Overurencorrectie in één keer: zelfde reden en dag, eigen saldo per
 * uitvoerder, snelknoppen "op 0" en "begrenzen op X uur". Uitvoerders die
 * overal inklokken staan apart onder "Overal".
 */
class OvertimeBatch extends Component
{
    use AuthorizesRequests;

    public const EVERYWHERE = 'all';

    public bool $open = false;

    /** '' = nog niet gekozen, 'all' = overal, anders locatie-id. */
    public string $location = '';

    public string $reason = '';

    public string $date = '';

    public string $description = '';

    public string $cap = '';

    /** @var array<int|string, bool> */
    public array $checked = [];

    /** @var array<int|string, string> */
    public array $amounts = [];

    public ?string $notice = null;

    /** Via de startpagina-tegel (?correction=1): popup meteen open. */
    public function mount(): void
    {
        $viewer = auth()->user();
        if (request()->boolean('correction')
            && $viewer instanceof User
            && $viewer->can('manageBalanceAny', Worker::class)) {
            $this->openBatch();
        }
    }

    #[On('open-balance-batch')]
    public function openBatch(): void
    {
        $this->authorize('manageBalanceAny', Worker::class);
        $this->resetErrorBag();
        $this->open = true;
        $this->location = '';
        $this->reason = BalanceCheckpointReason::Payout->value;
        $this->date = now()->toDateString();
        $this->description = '';
        $this->cap = '';
        $this->notice = null;
        $this->clearRows();
    }

    public function closeBatch(): void
    {
        $this->open = false;
        $this->resetErrorBag();
    }

    public function updatedLocation(): void
    {
        $this->clearRows();
    }

    public function updatedReason(): void
    {
        $this->clearRows();
    }

    public function updatedDate(): void
    {
        $this->clearRows();
    }

    public function selectAll(): void
    {
        foreach ($this->candidates() as $row) {
            if ($row['problem'] === null) {
                $this->checked[(int) $row['worker']->id] = true;
            }
        }
    }

    public function setZero(): void
    {
        foreach ($this->checkedIds() as $workerId) {
            $this->amounts[$workerId] = WorkDurationFormatter::input(0);
        }
    }

    public function applyCap(): void
    {
        $this->resetErrorBag('cap');
        $cap = WorkDurationFormatter::parseSigned($this->cap);
        if ($cap === null || $cap < 0) {
            $this->addError('cap', __('time.balance.errors.amount'));

            return;
        }

        foreach ($this->candidates() as $row) {
            $workerId = (int) $row['worker']->id;
            if (! ($this->checked[$workerId] ?? false)) {
                continue;
            }
            if ($row['current'] > $cap) {
                $this->amounts[$workerId] = WorkDurationFormatter::input($cap);

                continue;
            }
            // Zit al onder de grens: niets uit te betalen.
            $this->checked[$workerId] = false;
            $this->amounts[$workerId] = '';
        }
    }

    public function save(SaveWorkerBalanceCheckpointBatchAction $save): void
    {
        $this->authorize('manageBalanceAny', Worker::class);
        $this->resetErrorBag();
        $this->notice = null;

        $rows = [];
        foreach ($this->checkedIds() as $workerId) {
            $minutes = WorkDurationFormatter::parseSigned((string) ($this->amounts[$workerId] ?? ''));
            if ($minutes === null) {
                $this->addError('amounts.'.$workerId, __('time.balance.errors.amount'));

                continue;
            }
            $rows[] = ['worker_id' => $workerId, 'balance_minutes' => $minutes];
        }
        if ($this->getErrorBag()->isNotEmpty()) {
            return;
        }

        $input = [
            'date' => $this->date,
            'reason' => $this->reason,
            'description' => $this->description,
            'rows' => $rows,
        ];

        try {
            Validator::make($input, SaveBalanceCheckpointBatchRequest::rulesFor())->validate();
            $this->authorizeWorkers(array_column($rows, 'worker_id'));
            $result = $save->handle(
                $this->tenant(),
                new SaveBalanceCheckpointBatchData(
                    $input['date'],
                    BalanceCheckpointReason::from($input['reason']),
                    $rows,
                    $input['description'],
                ),
                auth()->id(),
            );
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                $key = str_starts_with($field, 'rows.') && ! str_contains(substr($field, 5), '.')
                    ? 'amounts.'.substr($field, 5)
                    : 'batch';
                $this->addError($key, (string) ($messages[0] ?? ''));
            }

            return;
        }

        $this->notice = trans_choice('time.balance.batch.saved', $result['saved'], [
            'saved' => $result['saved'],
            'skipped' => count($result['skipped']),
        ]);
        $this->clearRows();
        $this->dispatch('balance-batch-saved');
    }

    public function undo(string $batchId, UndoWorkerBalanceCheckpointBatchAction $undo, ListRecentBalanceBatchesAction $recent): void
    {
        $this->authorize('manageBalanceAny', Worker::class);
        $batch = collect($recent->handle($this->tenant(), 20))->firstWhere('batch_id', $batchId);
        if ($batch === null) {
            return;
        }
        $this->authorizeWorkers($batch['worker_ids']);

        $count = $undo->handle($this->tenant(), $batchId, auth()->id());
        $this->notice = trans_choice('time.balance.batch.undone', $count, ['count' => $count]);
        $this->clearRows();
        $this->dispatch('balance-batch-saved');
    }

    public function render(ListRecentBalanceBatchesAction $recent)
    {
        $viewer = auth()->user();
        $canManage = $viewer instanceof User && $viewer->can('manageBalanceAny', Worker::class);
        $allowed = $viewer instanceof User ? $viewer->accessibleLocationIds() : null;

        $candidates = $this->open && $canManage ? $this->candidates() : [];
        $batches = [];
        if ($this->open && $canManage) {
            $visible = Worker::query()
                ->when($viewer instanceof User, fn ($query) => $query->visibleTo($viewer))
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->flip();
            $batches = array_values(array_filter(
                $recent->handle($this->tenant()),
                fn (array $batch) => collect($batch['worker_ids'])->every(fn (int $id) => $visible->has($id)),
            ));
        }

        return view('livewire.time.overtime-batch', [
            'canManage' => $canManage,
            'locations' => $this->open && $canManage
                ? Location::query()
                    ->where('is_active', true)
                    ->when($allowed !== null, fn ($query) => $query->whereIn('id', $allowed ?: [0]))
                    ->orderBy('name')
                    ->get(['id', 'name'])
                : collect(),
            'candidates' => $candidates,
            'batches' => $batches,
            'reasons' => BalanceCheckpointReason::cases(),
            'descriptionMax' => TextDescriptionLimits::MAX,
            'checkedCount' => count($this->checkedIds()),
        ]);
    }

    /**
     * @return list<array{worker: Worker, current: int, problem: ?string}>
     */
    private function candidates(): array
    {
        $reason = BalanceCheckpointReason::tryFrom($this->reason);
        if ($this->location === '' || $reason === null || preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->date) !== 1) {
            return [];
        }
        $viewer = auth()->user();

        return app(ListBalanceBatchCandidatesAction::class)->handle(
            $this->tenant(),
            $this->location === self::EVERYWHERE ? null : (int) $this->location,
            $this->date,
            $reason,
            $viewer instanceof User ? $viewer : null,
        );
    }

    /**
     * @return list<int>
     */
    private function checkedIds(): array
    {
        $ids = [];
        foreach ($this->checked as $workerId => $on) {
            if ($on) {
                $ids[] = (int) $workerId;
            }
        }

        return $ids;
    }

    /**
     * @param  list<int>  $workerIds
     */
    private function authorizeWorkers(array $workerIds): void
    {
        $viewer = auth()->user();
        $workers = Worker::query()
            ->when($viewer instanceof User, fn ($query) => $query->visibleTo($viewer))
            ->whereIn('id', $workerIds ?: [0])
            ->get();
        abort_if($workers->count() !== count(array_unique($workerIds)), 403);
        foreach ($workers as $worker) {
            $this->authorize('manageBalance', $worker);
        }
    }

    private function clearRows(): void
    {
        $this->checked = [];
        $this->amounts = [];
    }

    private function tenant(): Tenant
    {
        return Tenant::query()->findOrFail((int) Tenancy::id());
    }
}
