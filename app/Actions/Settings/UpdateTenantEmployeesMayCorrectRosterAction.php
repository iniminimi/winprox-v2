<?php

declare(strict_types=1);

namespace App\Actions\Settings;

use App\Models\Tenant;
use App\Support\Audit\AuditRecorder;

/** Beheerders laten medewerkers het uurrooster in het verleden corrigeren (standaard uit). */
final class UpdateTenantEmployeesMayCorrectRosterAction
{
    public function __construct(private AuditRecorder $audit) {}

    public function handle(Tenant $tenant, bool $enabled, int $actorUserId): Tenant
    {
        $changes = ['time_employee_roster_corrections' => $enabled];

        $tenant->update($changes);
        $fresh = $tenant->refresh();

        $this->audit->record(
            userId: $actorUserId,
            tenantId: (int) $fresh->id,
            action: 'tenant.employees_may_correct_roster_updated',
            modelType: Tenant::class,
            modelId: (int) $fresh->id,
            payload: $changes,
        );

        return $fresh;
    }
}
