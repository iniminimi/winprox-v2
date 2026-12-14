<?php

declare(strict_types=1);

namespace App\Actions\Settings;

use App\Models\Tenant;
use App\Support\Audit\AuditRecorder;

/** Beheerders laten medewerkers geprikte uren corrigeren, zoals een beheerder (standaard uit). */
final class UpdateTenantEmployeesMayCorrectShiftsAction
{
    public function __construct(private AuditRecorder $audit) {}

    public function handle(Tenant $tenant, bool $enabled, int $actorUserId): Tenant
    {
        $changes = ['time_employee_shift_corrections' => $enabled];

        $tenant->update($changes);
        $fresh = $tenant->refresh();

        $this->audit->record(
            userId: $actorUserId,
            tenantId: (int) $fresh->id,
            action: 'tenant.employees_may_correct_shifts_updated',
            modelType: Tenant::class,
            modelId: (int) $fresh->id,
            payload: $changes,
        );

        return $fresh;
    }
}
