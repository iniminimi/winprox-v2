<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Time\DeleteWorkerBalanceCheckpointAction;
use App\Actions\Time\ListWorkerBalanceCheckpointsAction;
use App\Actions\Time\SaveWorkerBalanceCheckpointAction;
use App\Actions\Time\SaveWorkerBalanceCheckpointBatchAction;
use App\Actions\Time\UndoWorkerBalanceCheckpointBatchAction;
use App\Actions\Time\WorkerRecupBalanceAction;
use App\Data\Time\SaveBalanceCheckpointBatchData;
use App\Data\Time\SaveBalanceCheckpointData;
use App\Enums\BalanceCheckpointReason;
use App\Events\Time\BalanceCheckpointPayload;
use App\Http\Requests\Time\SaveBalanceCheckpointBatchRequest;
use App\Http\Requests\Time\SaveBalanceCheckpointRequest;
use App\Http\Requests\Time\ShowOvertimeDaysRequest;
use App\Models\Tenant;
use App\Models\Worker;
use App\Models\WorkerBalanceCheckpoint;
use App\Models\WorkShift;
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
        $overview = $balance->overview($tenant, [(int) $worker->id])[(int) $worker->id];

        return $this->success([
            'balance_minutes' => $overview['total'],
            'balance_today_minutes' => $overview['today'],
            'checkpoints' => $list->handle($tenant, $worker)
                ->map(fn (WorkerBalanceCheckpoint $checkpoint) => BalanceCheckpointPayload::from($checkpoint))
                ->values()
                ->all(),
        ]);
    }

    /**
     * Opbouw per dag van één maand van dit jaar: gewerkt, gepland, recup en lopend saldo.
     */
    public function days(ShowOvertimeDaysRequest $request, Worker $worker, WorkerRecupBalanceAction $balance): JsonResponse
    {
        $this->authorize('viewAny', WorkShift::class);
        $this->authorize('view', $worker);
        $month = (int) $request->validated()['month'];

        $overview = $balance->days(Tenant::query()->findOrFail(Tenancy::id()), $worker, $month);

        return $this->success([
            'start_minutes' => $overview['start'],
            'checkpoint' => $overview['checkpoint'] !== null ? BalanceCheckpointPayload::from($overview['checkpoint']) : null,
            'days' => array_map(fn (array $day) => [
                'date' => $day['date'],
                'worked_minutes' => $day['worked'],
                'planned_minutes' => $day['planned'],
                'recup_minutes' => $day['recup'],
                'net_minutes' => $day['net'],
                'balance_minutes' => $day['balance'],
                'future' => $day['future'],
            ], $overview['days']),
            'end_minutes' => $overview['end'],
        ]);
    }

    /**
     * Opbouw van het saldo tot en met vandaag: beginsaldo, voorbije maanden van dit jaar,
     * de dagen van deze maand tot vandaag, en de recup die nog komt (verschil met het totaal).
     */
    public function today(Worker $worker, WorkerRecupBalanceAction $balance): JsonResponse
    {
        $this->authorize('viewAny', WorkShift::class);
        $this->authorize('view', $worker);

        $overview = $balance->untilToday(Tenant::query()->findOrFail(Tenancy::id()), $worker);

        return $this->success([
            'start_minutes' => $overview['start'],
            'checkpoint' => $overview['checkpoint'] !== null ? BalanceCheckpointPayload::from($overview['checkpoint']) : null,
            'months' => array_map(fn (array $line) => [
                'month' => $line['month'],
                'worked_minutes' => $line['worked'],
                'planned_minutes' => $line['planned'],
                'recup_minutes' => $line['recup'],
                'net_minutes' => $line['net'],
                'balance_minutes' => $line['balance'],
            ], $overview['months']),
            'days' => array_map(fn (array $line) => [
                'date' => $line['date'],
                'worked_minutes' => $line['worked'],
                'planned_minutes' => $line['planned'],
                'recup_minutes' => $line['recup'],
                'net_minutes' => $line['net'],
                'balance_minutes' => $line['balance'],
            ], $overview['days']),
            'today_minutes' => $overview['today'],
            'future_recup_minutes' => $overview['future'],
            'total_minutes' => $overview['total'],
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

    public function storeBatch(
        SaveBalanceCheckpointBatchRequest $request,
        SaveWorkerBalanceCheckpointBatchAction $save,
    ): JsonResponse {
        $validated = $request->validated();
        $rows = array_map(fn (array $row) => [
            'worker_id' => (int) $row['worker_id'],
            'balance_minutes' => (int) $row['balance_minutes'],
        ], $validated['rows']);
        $this->authorizeWorkers(array_column($rows, 'worker_id'));

        $result = $save->handle(
            Tenant::query()->findOrFail(Tenancy::id()),
            new SaveBalanceCheckpointBatchData(
                $validated['date'],
                BalanceCheckpointReason::from($validated['reason']),
                $rows,
                $validated['description'] ?? null,
            ),
            $request->user()?->id,
        );

        return $this->success($result, 201);
    }

    public function destroyBatch(string $batchId, UndoWorkerBalanceCheckpointBatchAction $undo): JsonResponse
    {
        $workerIds = WorkerBalanceCheckpoint::query()
            ->where('batch_id', $batchId)
            ->pluck('worker_id')
            ->map(fn ($id) => (int) $id)
            ->all();
        abort_if($workerIds === [], 404);
        $this->authorizeWorkers($workerIds);

        $count = $undo->handle(Tenant::query()->findOrFail(Tenancy::id()), $batchId, auth()->id());

        return $this->success(['deleted' => $count]);
    }

    /**
     * @param  list<int>  $workerIds
     */
    private function authorizeWorkers(array $workerIds): void
    {
        $unique = array_values(array_unique($workerIds));
        $workers = Worker::query()->whereIn('id', $unique ?: [0])->get();
        abort_if($workers->count() !== count($unique), 404);
        foreach ($workers as $worker) {
            $this->authorize('manageBalance', $worker);
        }
    }
}
