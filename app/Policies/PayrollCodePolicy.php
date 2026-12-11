<?php

namespace App\Policies;

use App\Models\PayrollCode;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Platform\SuperuserTenantAccess;
use App\Support\Tenancy;
use App\Support\Time\TimeModuleAccess;

/**
 * Looncodes zijn organisatiebreed, zoals shifttypes: elke medewerker met
 * planning mag ze beheren (het scherm waarschuwt dat het voor de hele
 * organisatie geldt). Uitvoerders zien nooit codes. Checkmate heeft geen
 * planning en dus geen looncodes.
 */
class PayrollCodePolicy
{
    public function viewAny(User $user): bool
    {
        return $this->staffWithRoster($user);
    }

    public function create(User $user): bool
    {
        return $this->staffWithRoster($user);
    }

    public function update(User $user, PayrollCode $payrollCode): bool
    {
        return $this->staffWithRoster($user)
            && SuperuserTenantAccess::canAccessTenant($user, (int) $payrollCode->tenant_id);
    }

    private function staffWithRoster(User $user): bool
    {
        $tenantId = Tenancy::id() ?? $user->tenant_id;
        $tenant = $tenantId !== null ? Tenant::query()->find($tenantId) : null;
        if (! TimeModuleAccess::rosterEnabled($tenant)) {
            return false;
        }

        return $user->isAdmin() || $user->isEmployee() || $user->is_superuser;
    }
}
