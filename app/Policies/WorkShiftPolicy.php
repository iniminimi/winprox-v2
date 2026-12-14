<?php

namespace App\Policies;

use App\Models\Tenant;
use App\Models\User;
use App\Models\WorkShift;
use App\Support\Platform\SuperuserTenantAccess;
use App\Support\Tenancy;
use App\Support\Time\TimeModuleAccess;

class WorkShiftPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->moduleEnabledForUser($user)
            && ($user->is_superuser || $user->tenant_id !== null);
    }

    public function view(User $user, WorkShift $workShift): bool
    {
        return $this->moduleEnabledForUser($user)
            && $this->sameTenant($user, (int) $workShift->tenant_id);
    }

    public function forceClose(User $user, WorkShift $workShift): bool
    {
        return $this->view($user, $workShift)
            && ($user->isAdmin() || $user->isEmployee());
    }

    public function manualClockIn(User $user): bool
    {
        return $this->moduleEnabledForUser($user)
            && ($user->isAdmin() || $user->isEmployee() || $user->is_superuser);
    }

    /**
     * Geprikte uren corrigeren: de beheerder altijd; een medewerker alleen als
     * de tenant `time_employee_shift_corrections` aanzet (standaard uit), en
     * dan enkel voor uitvoerders van de eigen locaties. Elke correctie vraagt
     * een reden en komt in het auditlog (CorrectWorkShiftAction).
     */
    public function correct(User $user, WorkShift $workShift): bool
    {
        if (! $this->sameTenant($user, (int) $workShift->tenant_id)
            || ! $this->moduleEnabledForUser($user)
            || $workShift->status->isOpen()) {
            return false;
        }

        if ($user->isAdmin()) {
            return true;
        }

        if (! $user->isEmployee() || ! (bool) $this->resolveTenant($user)?->time_employee_shift_corrections) {
            return false;
        }

        $worker = $workShift->worker;

        return $worker !== null && $worker->isVisibleTo($user);
    }

    public function applyRequiredBreak(User $user, WorkShift $workShift): bool
    {
        return $this->correct($user, $workShift);
    }

    public function clockIn(User $user): bool
    {
        return $this->moduleEnabledForUser($user)
            && ($user->is_superuser || $user->tenant_id !== null);
    }

    public function startWorkVisit(User $user): bool
    {
        return $this->clockIn($user);
    }

    public function endWorkVisit(User $user, WorkShift $workShift): bool
    {
        return $this->clockOut($user, $workShift);
    }

    public function clockOut(User $user, WorkShift $workShift): bool
    {
        return $this->view($user, $workShift);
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
}
