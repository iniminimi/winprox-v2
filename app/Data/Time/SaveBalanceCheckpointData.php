<?php

namespace App\Data\Time;

use App\Enums\BalanceCheckpointReason;

final class SaveBalanceCheckpointData
{
    public function __construct(
        public int $workerId,
        public string $date,
        public BalanceCheckpointReason $reason,
        public int $balanceMinutes,
        public ?string $description,
    ) {}
}
