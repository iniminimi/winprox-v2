<?php

namespace App\Actions\Time;

use App\Models\ShiftType;
use App\Support\Time\TimeModuleAccess;

class ListShiftTypesAction
{
    /**
     * @param  list<int>|null  $locationIds  null = alle types; anders alleen types die op minstens één van die locaties gelden
     * @return list<ShiftType>
     */
    public function handle(int $tenantId, bool $activeOnly = false, ?array $locationIds = null): array
    {
        TimeModuleAccess::assertEnabledForTenantId($tenantId);

        return ShiftType::query()
            ->with('locations:locations.id,locations.name')
            ->where('tenant_id', $tenantId)
            ->when($activeOnly, fn ($q) => $q->where('is_active', true))
            ->availableAtAny($locationIds)
            ->orderBy('code')
            ->get()
            ->all();
    }
}
