<?php

namespace App\Console\Commands;

use App\Actions\Time\RemindMissedClockInsAction;
use Illuminate\Console\Command;

class RemindMissedClockInsCommand extends Command
{
    protected $signature = 'winprox:time-remind-clock-in';

    protected $description = 'Push a reminder when a worker has not clocked in after the planned start';

    public function handle(RemindMissedClockInsAction $remind): int
    {
        $sent = $remind->handle();

        $this->info("Clock-in reminders sent: {$sent}");

        return self::SUCCESS;
    }
}
