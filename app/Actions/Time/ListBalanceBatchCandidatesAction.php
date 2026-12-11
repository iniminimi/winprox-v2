<?php

namespace App\Actions\Time;

use App\Enums\BalanceCheckpointReason;
use App\Enums\BalanceCounter;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Worker;
use App\Models\WorkerBalanceCheckpoint;
use App\Support\Time\TimeModuleAccess;
use Illuminate\Database\Eloquent\Builder;

/**
 * Actieve uitvoerders van één locatie (of "overal": wie overal inklokt, via
 * zichzelf of het team) met hun saldo net vóór de gekozen dag. `problem` zegt
 * waarom een lijn niet kan (sleutel onder time.balance.errors): al een ijkpunt
 * op die dag (wordt niet overschreven) of een botsing met de start.
 */
class ListBalanceBatchCandidatesAction
{
    public function __construct(
        private WorkerRecupBalanceAction $balance,
        private SaveWorkerBalanceCheckpointAction $save,
    ) {}

    /**
     * @return list<array{worker: Worker, current: int, problem: ?string}>
     */
    public function handle(
        Tenant $tenant,
        ?int $locationId,
        string $date,
        BalanceCheckpointReason $reason,
        ?User $actor,
    ): array {
        TimeModuleAccess::assertEnabledForTenantId((int) $tenant->id);

        $everywhere = function (Builder $query): void {
            $query->where('workers.clocks_all_locations', true)
                ->orWhereHas('team', fn (Builder $team) => $team->where('clocks_all_locations', true));
        };

        $workers = Worker::query()
            ->withoutGlobalScopes()
            ->where('workers.tenant_id', $tenant->id)
            ->where('workers.is_active', true)
            ->when($actor instanceof User, fn ($query) => $query->visibleTo($actor))
            ->when(
                $locationId === null,
                fn ($query) => $query->where($everywhere),
                fn ($query) => $query
                    ->whereHas('locations', fn (Builder $locations) => $locations->where('locations.id', $locationId))
                    ->whereNot($everywhere),
            )
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->get();

        if ($workers->isEmpty()) {
            return [];
        }

        $ids = $workers->pluck('id')->map(fn ($id) => (int) $id)->all();
        $current = $this->balance->balancesBefore($tenant, $ids, $date);
        $checkpoints = WorkerBalanceCheckpoint::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->whereIn('worker_id', $ids)
            ->where('counter', BalanceCounter::Overtime)
            ->orderBy('effective_date')
            ->get()
            ->groupBy('worker_id');

        $rows = [];
        foreach ($workers as $worker) {
            $existing = $checkpoints->get($worker->id, collect());
            $sameDay = $existing->contains(fn (WorkerBalanceCheckpoint $row) => $row->effective_date->toDateString() === $date);
            $rows[] = [
                'worker' => $worker,
                'current' => $current[(int) $worker->id] ?? 0,
                'problem' => $sameDay ? 'exists_on_day' : $this->save->blockingReason($existing, $date, $reason),
            ];
        }

        return $rows;
    }
}
