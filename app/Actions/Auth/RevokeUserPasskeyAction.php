<?php

namespace App\Actions\Auth;

use App\Models\User;
use App\Models\UserPasskeyCredential;
use App\Support\Audit\AuditRecorder;
use InvalidArgumentException;

/**
 * Verwijdert één passkey (één toestel). Door de gebruiker zelf (Mijn passkeys) of door
 * een beheerder van dezelfde organisatie (Teams). De autorisatie doet de ingang (policy).
 */
class RevokeUserPasskeyAction
{
    public function __construct(private AuditRecorder $audit) {}

    public function handle(UserPasskeyCredential $credential, int $tenantId, int $actorUserId): void
    {
        if ((int) $credential->tenant_id !== $tenantId) {
            throw new InvalidArgumentException('tenant_mismatch');
        }

        $credential->loadMissing('user');
        $target = $credential->user;

        $this->audit->record(
            userId: $actorUserId,
            tenantId: $tenantId,
            action: 'auth.passkey_revoked',
            modelType: User::class,
            modelId: (int) $credential->user_id,
            payload: [
                'user_id' => (int) $credential->user_id,
                'user_name' => (string) ($target?->name ?? ''),
                'device_label' => $credential->device_label,
                'by_self' => (int) $credential->user_id === $actorUserId,
            ],
        );

        $credential->delete();
    }
}
