<?php

namespace App\Jobs;

use App\Actions\Time\PrerenderTeamRosterSheetPdfsAction;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class PrerenderTeamRosterSheetPdfsJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    /**
     * @param  list<int>  $workerIds
     * @param  list<string>  $dates
     */
    public function __construct(
        public int $tenantId,
        public array $workerIds,
        public array $dates,
    ) {}

    public function handle(PrerenderTeamRosterSheetPdfsAction $prerender): void
    {
        $prerender->handle($this->tenantId, $this->workerIds, $this->dates);
    }
}
