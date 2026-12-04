<?php

declare(strict_types=1);

namespace App\Actions\Workers;

use App\Models\User;
use App\Models\Worker;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/**
 * Actieve uitvoerders die de gebruiker ziet (zelfde vestigingsscope als
 * Personen) en die een gekoppelde gsm, pincode, passkey of geblokkeerd
 * icoon hebben.
 */
class ListPhoneReleaseWorkersAction
{
    public function handle(User $actor, int $tenantId, string $search = '', int $perPage = 20, string $pageName = 'page'): LengthAwarePaginator
    {
        $term = mb_substr(trim($search), 0, 100);

        return Worker::query()
            ->where('workers.tenant_id', $tenantId)
            ->where('workers.is_active', true)
            ->visibleTo($actor)
            ->where(function (Builder $query): void {
                $query->whereNotNull('workers.clock_device_id')
                    ->orWhere(fn (Builder $pin) => $pin->whereNotNull('workers.clock_pin_hash')->where('workers.clock_pin_hash', '!=', ''))
                    ->orWhereNotNull('workers.field_icon_locked_at')
                    ->orWhereHas('passkeyCredentials');
            })
            ->when($term !== '', function (Builder $query) use ($term): void {
                $like = '%'.addcslashes($term, '\\%_').'%';
                $query->where(fn (Builder $name) => $name
                    ->where('workers.first_name', 'like', $like)
                    ->orWhere('workers.last_name', 'like', $like));
            })
            ->with('team:id,name')
            ->withExists('passkeyCredentials')
            ->orderBy('workers.last_name')
            ->orderBy('workers.first_name')
            ->paginate($perPage, ['workers.*'], $pageName);
    }
}
