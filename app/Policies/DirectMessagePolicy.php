<?php

namespace App\Policies;

use App\Models\User;

/**
 * Berichten in het beheer: alleen een eigen, actieve account van de tenant
 * (geen superuser, ook niet in de supportweergave) en alleen als de
 * organisatie Berichten aanzette. Iedereen ziet enkel de eigen gesprekken.
 */
class DirectMessagePolicy
{
    public function viewAny(User $user): bool
    {
        if ($user->is_superuser || ! $user->is_active || $user->tenant_id === null) {
            return false;
        }

        $tenant = $user->tenant;

        return $tenant !== null && $tenant->messagesEnabled();
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }
}
