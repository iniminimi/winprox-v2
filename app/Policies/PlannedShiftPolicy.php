<?php

namespace App\Policies;

use App\Models\PlannedShift;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Platform\SuperuserTenantAccess;
use App\Support\Tenancy;
use App\Support\Time\TimeModuleAccess;

class PlannedShiftPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->staffWithModule($user);
    }

    public function view(User $user, PlannedShift $plannedShift): bool
    {
        return $this->staffWithModule($user)
            && SuperuserTenantAccess::canAccessTenant($user, (int) $plannedShift->tenant_id);
    }

    public function update(User $user, PlannedShift|string|null $plannedShift = null): bool
    {
        if ($plannedShift instanceof PlannedShift) {
            return $this->staffWithModule($user)
                && SuperuserTenantAccess::canAccessTenant($user, (int) $plannedShift->tenant_id);
        }

        return $this->staffWithModule($user);
    }

    public function publish(User $user, PlannedShift|string|null $plannedShift = null): bool
    {
        return $this->staffWithModule($user);
    }

    /**
     * Historische correctie (pad B): de tenant-admin altijd; een medewerker
     * alleen als de tenant `time_employee_roster_corrections` aanzet
     * (standaard uit). Superusers kunnen niet corrigeren — tenant-isolatie
     * geldt ook voor platformbeheerders.
     */
    public function correct(User $user, PlannedShift|string|null $plannedShift = null): bool
    {
        $tenant = $this->resolveTenant($user);
        if (! TimeModuleAccess::rosterEnabled($tenant)) {
            return false;
        }

        $allowed = $user->isAdmin()
            || ($user->isEmployee() && (bool) $tenant?->time_employee_roster_corrections);
        if (! $allowed) {
            return false;
        }

        if ($plannedShift instanceof PlannedShift) {
            return (int) $user->tenant_id === (int) $plannedShift->tenant_id;
        }

        return true;
    }

    private function staffWithModule(User $user): bool
    {
        if (! TimeModuleAccess::rosterEnabled($this->resolveTenant($user))) {
            return false;
        }

        return $user->isAdmin() || $user->isEmployee() || $user->is_superuser;
    }

    private function resolveTenant(User $user): ?Tenant
    {
        $tenantId = Tenancy::id() ?? $user->tenant_id;

        if ($tenantId === null) {
            return null;
        }

        return Tenant::query()->find($tenantId);
    }
}
