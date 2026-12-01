<?php

declare(strict_types=1);

namespace App\Actions\Settings;

use App\Models\Tenant;
use App\Support\Audit\AuditRecorder;

/** Beheerders laten medewerkers de Sense-metingen zien. Uit zet ook scherminstellingen uit. */
final class UpdateTenantEmployeesMayViewSenseAction
{
    public function __construct(private AuditRecorder $audit) {}

    public function handle(Tenant $tenant, bool $enabled, int $actorUserId): Tenant
    {
        $changes = ['employees_may_view_sense' => $enabled];
        if (! $enabled) {
            $changes['employees_may_manage_screens'] = false;
        }

        $tenant->update($changes);
        $fresh = $tenant->refresh();

        $this->audit->record(
            userId: $actorUserId,
            tenantId: (int) $fresh->id,
            action: 'tenant.employees_may_view_sense_updated',
            modelType: Tenant::class,
            modelId: (int) $fresh->id,
            payload: $changes,
        );

        return $fresh;
    }
}
