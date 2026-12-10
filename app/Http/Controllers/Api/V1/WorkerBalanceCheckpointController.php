<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Time\DeleteWorkerBalanceCheckpointAction;
use App\Actions\Time\ListWorkerBalanceCheckpointsAction;
use App\Actions\Time\SaveWorkerBalanceCheckpointAction;
use App\Actions\Time\WorkerRecupBalanceAction;
use App\Data\Time\SaveBalanceCheckpointData;
use App\Enums\BalanceCheckpointReason;
use App\Events\Time\BalanceCheckpointPayload;
use App\Http\Requests\Time\SaveBalanceCheckpointRequest;
use App\Models\Tenant;
use App\Models\Worker;
use App\Models\WorkerBalanceCheckpoint;
use App\Support\Tenancy;
use Illuminate\Http\JsonResponse;

/**
 * Ijkpunten van het overurensaldo (start uurregistratie, uitbetaling, correctie).
 */
class WorkerBalanceCheckpointController extends Controller
{
    public function index(
        Worker $worker,
        ListWorkerBalanceCheckpointsAction $list,
        WorkerRecupBalanceAction $balance,
    ): JsonResponse {
        $this->authorize('manageBalance', $worker);
        $tenant = Tenant::query()->findOrFail(Tenancy::id());

        return $this->success([
            'balance_minutes' => $balance->handle($tenant, $worker),
            'checkpoints' => $list->handle($tenant, $worker)
                ->map(fn (WorkerBalanceCheckpoint $checkpoint) => BalanceCheckpointPayload::from($checkpoint))
                ->values()
                ->all(),
        ]);
    }

    public function store(
        SaveBalanceCheckpointRequest $request,
        Worker $worker,
        SaveWorkerBalanceCheckpointAction $save,
    ): JsonResponse {
        $this->authorize('manageBalance', $worker);
        $validated = $request->validated();

        $checkpoint = $save->handle(
            Tenant::query()->findOrFail(Tenancy::id()),
            new SaveBalanceCheckpointData(
                (int) $worker->id,
                $validated['date'],
                BalanceCheckpointReason::from($validated['reason']),
                (int) $validated['balance_minutes'],
                $validated['description'] ?? null,
            ),
            $request->user()?->id,
        );

        return $this->success(BalanceCheckpointPayload::from($checkpoint), 201);
    }

    public function destroy(
        WorkerBalanceCheckpoint $checkpoint,
        DeleteWorkerBalanceCheckpointAction $delete,
    ): JsonResponse {
        $worker = Worker::query()->findOrFail($checkpoint->worker_id);
        $this->authorize('manageBalance', $worker);

        $delete->handle(Tenant::query()->findOrFail(Tenancy::id()), $checkpoint, auth()->id());

        return $this->success(['deleted' => true]);
    }
}
