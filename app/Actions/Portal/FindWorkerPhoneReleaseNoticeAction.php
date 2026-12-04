<?php

declare(strict_types=1);

namespace App\Actions\Portal;

use App\Models\AuditLog;
use App\Models\User;
use App\Models\Worker;
use Carbon\CarbonInterface;

/**
 * Portaal "Kies een pincode": wie van het kantoor gaf de gsm van deze
 * uitvoerder vrij, en wanneer. Bron = de auditregel van de vrijgave.
 * Alleen een vrijgave door een gebruiker (niet door een teamleader),
 * van de laatste 30 dagen, en zonder nieuwe pincode sindsdien.
 */
class FindWorkerPhoneReleaseNoticeAction
{
    public const MAX_AGE_DAYS = 30;

    /** @return array{name: string, at: CarbonInterface}|null */
    public function handle(Worker $worker, ?CarbonInterface $now = null): ?array
    {
        $now ??= now();

        $release = AuditLog::query()
            ->where('tenant_id', (int) $worker->tenant_id)
            ->where('model_type', Worker::class)
            ->where('model_id', (int) $worker->id)
            ->where('action', 'worker.clock_device_cleared')
            ->whereNotNull('user_id')
            ->where('created_at', '>=', $now->copy()->subDays(self::MAX_AGE_DAYS))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->first();

        if ($release === null || $release->created_at === null) {
            return null;
        }

        $pinSetSince = AuditLog::query()
            ->where('tenant_id', (int) $worker->tenant_id)
            ->where('model_type', Worker::class)
            ->where('model_id', (int) $worker->id)
            ->where('action', 'worker.clock_pin_set')
            ->where('id', '>', (int) $release->id)
            ->exists();

        if ($pinSetSince) {
            return null;
        }

        $user = User::query()
            ->where('tenant_id', (int) $worker->tenant_id)
            ->whereKey((int) $release->user_id)
            ->first();

        $name = trim((string) $user?->name);
        if ($name === '') {
            return null;
        }

        return ['name' => $name, 'at' => $release->created_at];
    }
}
