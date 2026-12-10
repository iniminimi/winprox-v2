<?php

namespace App\Actions\Time;

use App\Data\Time\SaveBalanceCheckpointData;
use App\Enums\BalanceCheckpointReason;
use App\Enums\BalanceCounter;
use App\Events\Time\BalanceCheckpointSaved;
use App\Models\Tenant;
use App\Models\Worker;
use App\Models\WorkerBalanceCheckpoint;
use App\Support\Time\TimeModuleAccess;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Zet een ijkpunt op het overurensaldo: vanaf die dag geldt dit saldo en telt
 * WinProx verder. Eén ijkpunt per dag (opnieuw bewaren werkt het bij). Eén
 * start per uitvoerder; geen ander ijkpunt op of vóór de start. Bij een
 * uitbetaling of correctie onthoudt het ijkpunt het berekende saldo van
 * vlak ervoor.
 */
class SaveWorkerBalanceCheckpointAction
{
    public function __construct(private WorkerRecupBalanceAction $balance) {}

    public function handle(Tenant $tenant, SaveBalanceCheckpointData $data, ?int $actorUserId): WorkerBalanceCheckpoint
    {
        TimeModuleAccess::assertEnabledForTenantId((int) $tenant->id);

        $worker = Worker::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->find($data->workerId);
        if (! $worker instanceof Worker) {
            throw new InvalidArgumentException('worker_tenant_mismatch');
        }

        $existing = WorkerBalanceCheckpoint::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->where('worker_id', $worker->id)
            ->where('counter', BalanceCounter::Overtime)
            ->orderBy('effective_date')
            ->get();

        $start = $existing->first(fn (WorkerBalanceCheckpoint $row) => $row->reason === BalanceCheckpointReason::Start);
        $sameDay = $existing->first(fn (WorkerBalanceCheckpoint $row) => $row->effective_date->toDateString() === $data->date);

        if ($data->reason === BalanceCheckpointReason::Start) {
            if ($start instanceof WorkerBalanceCheckpoint && $start->effective_date->toDateString() !== $data->date) {
                throw ValidationException::withMessages(['date' => __('time.balance.errors.start_exists')]);
            }
            $earlier = $existing->first(fn (WorkerBalanceCheckpoint $row) => $row->effective_date->toDateString() < $data->date);
            if ($earlier instanceof WorkerBalanceCheckpoint) {
                throw ValidationException::withMessages(['date' => __('time.balance.errors.start_after_checkpoint')]);
            }
            $calculated = null;
        } else {
            if ($start instanceof WorkerBalanceCheckpoint && $data->date <= $start->effective_date->toDateString()) {
                throw ValidationException::withMessages(['date' => __('time.balance.errors.before_start')]);
            }
            $calculated = $this->balance->balanceBefore($tenant, $worker, $data->date);
        }

        $attributes = [
            'reason' => $data->reason,
            'balance_minutes' => $data->balanceMinutes,
            'calculated_minutes' => $calculated,
            'description' => $this->description($data->description),
            'created_by_user_id' => $actorUserId,
        ];

        if ($sameDay instanceof WorkerBalanceCheckpoint) {
            $sameDay->update($attributes);
            $checkpoint = $sameDay->fresh();
        } else {
            $checkpoint = WorkerBalanceCheckpoint::query()->create($attributes + [
                'tenant_id' => $tenant->id,
                'worker_id' => $worker->id,
                'counter' => BalanceCounter::Overtime,
                'effective_date' => $data->date,
            ]);
        }

        event(new BalanceCheckpointSaved($checkpoint, $actorUserId));

        return $checkpoint;
    }

    private function description(?string $raw): ?string
    {
        $text = trim((string) $raw);

        return $text === '' ? null : $text;
    }
}
