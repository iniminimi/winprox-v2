<?php

declare(strict_types=1);

namespace App\Actions\Workers;

use App\Enums\WorkerLockoutRelease;
use App\Models\Worker;
use Carbon\CarbonInterface;

/**
 * Scheduler (elke minuut): alle blokkades waarvan de wachttijd voorbij is,
 * vrijgeven. Zo verdwijnen ze ook van de beginschermtegel zonder dat de
 * uitvoerder eerst opnieuw moet proberen.
 */
class ReleaseExpiredWorkerLockoutsAction
{
    public function __construct(private ReleaseExpiredWorkerLockoutAction $release) {}

    public function handle(?CarbonInterface $now = null): int
    {
        $now ??= now();
        // Kortste wachttijd als ruwe filter; de exacte check per organisatie doet de losse Action.
        $earliest = $now->copy()->subMinutes(WorkerLockoutRelease::FiveMinutes->value);
        $released = 0;

        Worker::query()
            ->withoutGlobalScopes()
            ->whereNotNull('field_icon_locked_at')
            ->where('field_icon_locked_at', '<=', $earliest)
            ->whereHas('tenant', fn ($tenant) => $tenant->where('worker_lockout_release_minutes', '>', 0))
            ->with('tenant')
            ->orderBy('id')
            ->chunkById(200, function ($workers) use ($now, &$released): void {
                foreach ($workers as $worker) {
                    if ($this->release->handle($worker, $now)) {
                        $released++;
                    }
                }
            });

        return $released;
    }
}
