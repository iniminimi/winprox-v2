<?php

namespace App\Actions\Auth;

use App\Models\UserPasskeyCredential;
use Illuminate\Support\Collection;

/**
 * Passkeys van één gebruiker, nieuwste eerst, voor Mijn passkeys en het collegavenster.
 */
class ListUserPasskeysAction
{
    /**
     * @return Collection<int, UserPasskeyCredential>
     */
    public function handle(int $userId, int $tenantId): Collection
    {
        return UserPasskeyCredential::query()
            ->where('user_id', $userId)
            ->where('tenant_id', $tenantId)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(50)
            ->get(['id', 'tenant_id', 'user_id', 'device_label', 'created_at', 'last_used_at']);
    }
}
