<?php

declare(strict_types=1);

namespace App\Actions\Settings;

use App\Enums\MessageContactScope;
use App\Models\Tenant;
use App\Support\Audit\AuditRecorder;
use InvalidArgumentException;

/**
 * Berichten aan/uit en wie je kunt aanschrijven (locatie of organisatie).
 * Checkmate heeft geen Berichten.
 */
class UpdateTenantMessagesSettingsAction
{
    public function __construct(private AuditRecorder $audit) {}

    public function handle(Tenant $tenant, int $tenantId, bool $enabled, MessageContactScope $scope, ?int $actorUserId): Tenant
    {
        if ((int) $tenant->id !== $tenantId) {
            throw new InvalidArgumentException('tenant_mismatch');
        }

        if ($tenant->checkmateMode() && $enabled) {
            throw new InvalidArgumentException('checkmate_messages_unavailable');
        }

        $tenant->forceFill([
            'messages_enabled' => $enabled,
            'messages_contact_scope' => $scope->value,
        ])->save();

        $fresh = $tenant->fresh();

        $this->audit->record(
            userId: $actorUserId,
            tenantId: (int) $fresh->id,
            action: 'tenant.messages_settings_updated',
            modelType: Tenant::class,
            modelId: (int) $fresh->id,
            payload: [
                'messages_enabled' => $enabled,
                'messages_contact_scope' => $scope->value,
            ],
        );

        return $fresh;
    }
}
