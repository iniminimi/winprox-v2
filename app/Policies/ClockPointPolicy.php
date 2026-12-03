<?php

namespace App\Policies;

use App\Models\ClockPoint;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Platform\SuperuserTenantAccess;
use App\Support\Tenancy;
use App\Support\Time\TimeModuleAccess;

class ClockPointPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->moduleEnabledForUser($user)
            && ($user->isAdmin() || $user->isEmployee());
    }

    public function view(User $user, ClockPoint $clockPoint): bool
    {
        return $this->sameTenant($user, (int) $clockPoint->tenant_id)
            && ($user->isAdmin() || $user->isEmployee())
            && $this->locationAllowed($user, $clockPoint);
    }

    public function create(User $user): bool
    {
        if (! $this->viewAny($user)) {
            return false;
        }

        // Checkmate: één vaste Clock Point via EnsureDefault — geen extra aanmaken.
        $tenant = $this->resolveTenant($user);

        return $tenant === null || ! $tenant->checkmateMode();
    }

    public function update(User $user, ClockPoint $clockPoint): bool
    {
        return $this->moduleEnabledForUser($user)
            && $this->sameTenant($user, (int) $clockPoint->tenant_id)
            && ($user->isAdmin() || $user->isEmployee())
            && $this->locationAllowed($user, $clockPoint);
    }

    /** Klokscherm instellen: beheer altijd; een medewerker alleen als de organisatie dat aanzet. */
    public function manageDisplay(User $user, ClockPoint $clockPoint): bool
    {
        // Superuser (technieker van WinProx) in de supportcontext van deze tenant:
        // opent de scherminstellingen om bv. de camera in de doos te vervangen.
        if ($user->is_superuser) {
            return Tenancy::id() !== null
                && $this->moduleEnabledForUser($user)
                && $this->sameTenant($user, (int) $clockPoint->tenant_id);
        }

        if (! $this->update($user, $clockPoint)) {
            return false;
        }

        if ($user->isAdmin() || $user->is_superuser) {
            return true;
        }

        return $this->resolveTenant($user)?->employeesMayManageScreens() ?? false;
    }

    /** Koppelgeschiedenis van het scherm: alleen de technieker van WinProx (superuser). */
    public function viewPairHistory(User $user, ClockPoint $clockPoint): bool
    {
        return (bool) $user->is_superuser
            && $this->manageDisplay($user, $clockPoint);
    }

    public function renewQr(User $user, ClockPoint $clockPoint): bool
    {
        return $this->update($user, $clockPoint);
    }

    private function moduleEnabledForUser(User $user): bool
    {
        return TimeModuleAccess::tenantHasModule($this->resolveTenant($user));
    }

    private function resolveTenant(User $user): ?Tenant
    {
        $tenantId = Tenancy::id() ?? $user->tenant_id;

        if ($tenantId === null) {
            return null;
        }

        return Tenant::query()->find($tenantId);
    }

    private function sameTenant(User $user, int $tenantId): bool
    {
        return SuperuserTenantAccess::canAccessTenant($user, $tenantId);
    }

    private function locationAllowed(User $user, ClockPoint $clockPoint): bool
    {
        if ($clockPoint->location_id === null) {
            return $user->accessibleLocationIds() === null;
        }

        return $user->canAccessLocation((int) $clockPoint->location_id);
    }
}
