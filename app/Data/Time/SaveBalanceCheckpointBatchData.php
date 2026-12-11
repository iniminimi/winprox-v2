<?php

namespace App\Data\Time;

use App\Enums\BalanceCheckpointReason;

final class SaveBalanceCheckpointBatchData
{
    /**
     * @param  list<array{worker_id: int, balance_minutes: int}>  $rows
     */
    public function __construct(
        public string $date,
        public BalanceCheckpointReason $reason,
        public array $rows,
        public ?string $description,
    ) {}
}
