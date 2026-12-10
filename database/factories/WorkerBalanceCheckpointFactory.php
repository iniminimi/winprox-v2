<?php

namespace Database\Factories;

use App\Enums\BalanceCheckpointReason;
use App\Enums\BalanceCounter;
use App\Models\Worker;
use App\Models\WorkerBalanceCheckpoint;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WorkerBalanceCheckpoint>
 */
class WorkerBalanceCheckpointFactory extends Factory
{
    protected $model = WorkerBalanceCheckpoint::class;

    public function definition(): array
    {
        return [
            'worker_id' => Worker::factory(),
            'tenant_id' => fn (array $attributes) => Worker::query()->withoutGlobalScopes()->find($attributes['worker_id'])?->tenant_id,
            'counter' => BalanceCounter::Overtime,
            'reason' => BalanceCheckpointReason::Start,
            'effective_date' => '2026-12-14',
            'balance_minutes' => 0,
        ];
    }
}
