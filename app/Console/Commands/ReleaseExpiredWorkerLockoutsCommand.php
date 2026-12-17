<?php

namespace App\Console\Commands;

use App\Actions\Workers\ReleaseExpiredWorkerLockoutsAction;
use Illuminate\Console\Command;

class ReleaseExpiredWorkerLockoutsCommand extends Command
{
    protected $signature = 'winprox:workers-release-expired-lockouts';

    protected $description = 'Release workers whose sign-in lockout is older than the tenant setting';

    public function handle(ReleaseExpiredWorkerLockoutsAction $release): int
    {
        $count = $release->handle();
        $this->info("Released worker lockouts: {$count}");

        return self::SUCCESS;
    }
}
