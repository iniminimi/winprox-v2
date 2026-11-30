<?php

declare(strict_types=1);

namespace App\Actions\Settings;

use App\Models\Tenant;
use App\Support\Audit\AuditRecorder;
use InvalidArgumentException;

/** Laat medewerkers de camerabeelden van hun locaties bekijken. */
final class UpdateTenantCameraPhotosStaffAction
{
    public function __construct(private AuditRecorder $audit) {}

    public function handle(Tenant $tenant, bool $enabled, int $actorUserId): Tenant
    {
        if ($tenant->checkmateMode()) {
            throw new InvalidArgumentException('checkmate');
        }

        $tenant->update(['camera_photos_staff_enabled' => $enabled]);
        $fresh = $tenant->refresh();

        $this->audit->record(
            userId: $actorUserId,
            tenantId: (int) $fresh->id,
            action: 'tenant.camera_photos_staff_updated',
            modelType: Tenant::class,
            modelId: (int) $fresh->id,
            payload: ['camera_photos_staff_enabled' => $enabled],
        );

        return $fresh;
    }
}
