<?php

namespace App\Policies;

use App\Models\InternalTeam;
use App\Models\User;
use App\Support\Tenancy;

/**
 * RBAC voor teams (V2-spec §6.0/§6.2):
 * - aanmaken/deactiveren = beheerder (admin)
 * - inhoud bewerken + workers beheren = beheerder OF medewerker (employee),
 *   een medewerker met beperkte vestigingen alleen teams van haar vestigingen
 * - categorieën aan een team koppelen = beheerder (categorieën zijn admin-only)
 *
 * Acties van buiten de tenant zijn altijd geweigerd.
 */
class InternalTeamPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_superuser || $user->tenant_id !== null;
    }

    public function view(User $user, InternalTeam $team): bool
    {
        if ($user->is_superuser) {
            $tenantId = $user->tenant_id ?? Tenancy::id();

            return $tenantId !== null && (int) $tenantId === (int) $team->tenant_id;
        }

        return $this->update($user, $team);
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user, InternalTeam $team): bool
    {
        if ($user->tenant_id !== $team->tenant_id) {
            return false;
        }

        return ($user->isAdmin() || $user->isEmployee()) && $team->isVisibleTo($user);
    }

    public function deactivate(User $user, InternalTeam $team): bool
    {
        return $user->tenant_id === $team->tenant_id && $user->isAdmin();
    }

    public function delete(User $user, InternalTeam $team): bool
    {
        return $user->tenant_id === $team->tenant_id && $user->isAdmin();
    }

    public function syncCategories(User $user, InternalTeam $team): bool
    {
        return $user->tenant_id === $team->tenant_id && $user->isAdmin();
    }

    /** Inhoud + workers beheren (admin of medewerker). */
    public function manageContent(User $user): bool
    {
        return $user->is_superuser || ($user->tenant_id !== null && ($user->isAdmin() || $user->isEmployee()));
    }
}
