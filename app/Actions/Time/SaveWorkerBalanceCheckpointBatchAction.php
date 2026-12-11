<?php

namespace App\Actions\Time;

use App\Data\Time\SaveBalanceCheckpointBatchData;
use App\Data\Time\SaveBalanceCheckpointData;
use App\Enums\BalanceCounter;
use App\Models\Tenant;
use App\Models\Worker;
use App\Models\WorkerBalanceCheckpoint;
use App\Support\Time\TimeModuleAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Ijkpunten voor een hele lijst in één keer (bv. een locatie): zelfde dag en
 * reden, eigen saldo per uitvoerder. Wie op die dag al een ijkpunt heeft, wordt
 * overgeslagen (niet overschreven). Eén fout = niets bewaard; de fout staat
 * onder `rows.{worker_id}`. Alle ijkpunten krijgen hetzelfde reeksnummer.
 */
class SaveWorkerBalanceCheckpointBatchAction
{
    public function __construct(private SaveWorkerBalanceCheckpointAction $save) {}

    /**
     * @return array{batch_id: ?string, saved: int, skipped: list<int>}
     */
    public function handle(Tenant $tenant, SaveBalanceCheckpointBatchData $data, ?int $actorUserId): array
    {
        TimeModuleAccess::assertEnabledForTenantId((int) $tenant->id);

        if ($data->rows === []) {
            throw ValidationException::withMessages(['rows' => __('time.balance.errors.batch_empty')]);
        }

        $workerIds = array_values(array_unique(array_map(fn (array $row) => (int) $row['worker_id'], $data->rows)));
        $taken = WorkerBalanceCheckpoint::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->whereIn('worker_id', $workerIds)
            ->where('counter', BalanceCounter::Overtime)
            ->whereDate('effective_date', $data->date)
            ->pluck('worker_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $batchId = (string) Str::uuid();

        return DB::transaction(function () use ($tenant, $data, $actorUserId, $taken, $batchId): array {
            $saved = 0;
            $skipped = [];
            $done = [];
            foreach ($data->rows as $row) {
                $workerId = (int) $row['worker_id'];
                if (in_array($workerId, $taken, true) || isset($done[$workerId])) {
                    $skipped[] = $workerId;

                    continue;
                }
                try {
                    $this->save->handle(
                        $tenant,
                        new SaveBalanceCheckpointData(
                            $workerId,
                            $data->date,
                            $data->reason,
                            (int) $row['balance_minutes'],
                            $data->description,
                        ),
                        $actorUserId,
                        $batchId,
                    );
                } catch (ValidationException $e) {
                    throw ValidationException::withMessages([
                        'rows.'.$workerId => $this->workerName($tenant, $workerId).': '.collect($e->errors())->flatten()->first(),
                    ]);
                }
                $done[$workerId] = true;
                $saved++;
            }

            return [
                'batch_id' => $saved > 0 ? $batchId : null,
                'saved' => $saved,
                'skipped' => $skipped,
            ];
        });
    }

    private function workerName(Tenant $tenant, int $workerId): string
    {
        $worker = Worker::query()->withoutGlobalScopes()->where('tenant_id', $tenant->id)->find($workerId);

        return $worker instanceof Worker ? $worker->displayName() : '#'.$workerId;
    }
}
