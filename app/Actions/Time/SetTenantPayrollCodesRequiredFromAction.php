<?php

namespace App\Actions\Time;

use App\Models\Tenant;
use App\Support\Audit\AuditRecorder;
use App\Support\Time\TimeModuleAccess;
use Carbon\Carbon;

/**
 * Vanaf welke dag een looncode verplicht is op elke afwezigheidsdag.
 * null = de plicht staat uit. Geldt voor de hele organisatie.
 */
class SetTenantPayrollCodesRequiredFromAction
{
    public function __construct(private AuditRecorder $audit) {}

    public function handle(Tenant $tenant, ?string $requiredFrom, ?int $actorUserId): Tenant
    {
        TimeModuleAccess::assertEnabledForTenantId((int) $tenant->id);

        $date = $requiredFrom !== null && trim($requiredFrom) !== ''
            ? Carbon::createFromFormat('Y-m-d', trim($requiredFrom))->toDateString()
            : null;

        $tenant->update(['payroll_codes_required_from' => $date]);

        $this->audit->record(
            userId: $actorUserId,
            tenantId: (int) $tenant->id,
            action: 'tenant.payroll_codes_required_from',
            modelType: Tenant::class,
            modelId: (int) $tenant->id,
            payload: ['required_from' => $date],
        );

        return $tenant->fresh();
    }
}
