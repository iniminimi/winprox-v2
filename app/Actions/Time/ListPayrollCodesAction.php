<?php

namespace App\Actions\Time;

use App\Enums\ShiftTypeKind;
use App\Models\PayrollCode;
use App\Support\Time\TimeModuleAccess;

class ListPayrollCodesAction
{
    /**
     * @param  list<int>  $alsoIds  inactieve codes die toch in de lijst moeten (al gekozen op een dag)
     * @return list<PayrollCode>
     */
    public function handle(int $tenantId, ?ShiftTypeKind $kind = null, bool $activeOnly = false, array $alsoIds = []): array
    {
        TimeModuleAccess::assertEnabledForTenantId($tenantId);

        return PayrollCode::query()
            ->where('tenant_id', $tenantId)
            ->when($kind !== null, fn ($query) => $query->where('kind', $kind->value))
            ->when($activeOnly, fn ($query) => $query->where(function ($inner) use ($alsoIds) {
                $inner->where('is_active', true)
                    ->when($alsoIds !== [], fn ($q) => $q->orWhereIn('id', $alsoIds));
            }))
            ->ordered()
            ->get()
            ->all();
    }
}
