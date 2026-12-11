<?php

namespace App\Actions\Time;

use App\Events\Time\PayrollCodeSaved;
use App\Models\PayrollCode;
use App\Support\Time\TimeModuleAccess;

/**
 * Een looncode (de)activeren. Een inactieve code blijft op de dagen die hem
 * al hebben, maar verschijnt niet meer in de keuzelijsten.
 */
class SetPayrollCodeActiveAction
{
    public function handle(PayrollCode $payrollCode, bool $isActive, ?int $actorUserId): PayrollCode
    {
        TimeModuleAccess::assertEnabledForTenantId((int) $payrollCode->tenant_id);

        $payrollCode->update(['is_active' => $isActive]);
        $fresh = $payrollCode->fresh();
        event(new PayrollCodeSaved($fresh, $actorUserId));

        return $fresh;
    }
}
