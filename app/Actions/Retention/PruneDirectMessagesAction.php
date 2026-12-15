<?php

declare(strict_types=1);

namespace App\Actions\Retention;

use App\Models\DirectMessage;
use Illuminate\Support\Carbon;

/**
 * Wist berichten (Berichten v1) ouder dan de bewaartermijn (standaard 90 dagen).
 */
final class PruneDirectMessagesAction
{
    /**
     * @return array{scanned: int, removed: int}
     */
    public function handle(bool $dryRun = false, ?Carbon $now = null): array
    {
        $now ??= now();
        $days = max(1, (int) config('data_retention.direct_messages_days', 90));
        $cutoff = $now->copy()->subDays($days);

        $query = DirectMessage::query()
            ->withoutGlobalScope('tenant')
            ->where('created_at', '<', $cutoff);

        $count = (clone $query)->count();
        if (! $dryRun && $count > 0) {
            $query->delete();
        }

        return ['scanned' => $count, 'removed' => $count];
    }
}
