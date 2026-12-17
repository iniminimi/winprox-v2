<?php

declare(strict_types=1);

namespace App\Actions\Workers;

use App\Models\User;
use App\Models\Worker;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Actieve uitvoerders die na foute aanmeldpogingen geblokkeerd zijn en die
 * de gebruiker ziet (zelfde vestigingsscope als "GSM vrijgeven").
 */
class ListLockedWorkersAction
{
    public function handle(User $actor, int $tenantId, int $perPage = 20, string $pageName = 'page'): LengthAwarePaginator
    {
        return Worker::query()
            ->where('workers.tenant_id', $tenantId)
            ->where('workers.is_active', true)
            ->whereNotNull('workers.internal_team_id')
            ->whereNotNull('workers.field_icon_locked_at')
            ->visibleTo($actor)
            ->with('team:id,name')
            ->orderBy('workers.first_name')
            ->orderBy('workers.last_name')
            ->paginate($perPage, ['workers.*'], $pageName);
    }
}
