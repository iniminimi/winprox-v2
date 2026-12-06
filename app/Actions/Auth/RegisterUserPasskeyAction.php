<?php

namespace App\Actions\Auth;

use App\Data\Auth\RegisterUserPasskeyData;
use App\Enums\PasskeyRegistrationFailure;
use App\Exceptions\Auth\PasskeyRegistrationFailedException;
use App\Models\User;
use App\Models\UserPasskeyCredential;
use App\Support\Audit\AuditRecorder;
use App\Support\Auth\UserPasskeyCeremony;
use ParagonIE\ConstantTime\Base64UrlSafe;

/**
 * Bewaart de publieke sleutel van dit toestel. WinProx bewaart geen biometrie.
 */
class RegisterUserPasskeyAction
{
    public function __construct(
        private AuditRecorder $audit,
        private EnsureRecentPasswordLoginAction $ensureRecent,
    ) {}

    public function handle(User $user, RegisterUserPasskeyData $data): UserPasskeyCredential
    {
        $user->loadMissing('tenant');
        if (! $user->is_active || $user->tenant === null) {
            throw new PasskeyRegistrationFailedException(PasskeyRegistrationFailure::Failed);
        }

        if (! $user->tenant->allowsBackofficePasskeys()) {
            throw new PasskeyRegistrationFailedException(PasskeyRegistrationFailure::Disabled);
        }

        if ($data->optionsJson === null || $data->optionsIssuedAt === null
            || $data->now->getTimestamp() - $data->optionsIssuedAt > UserPasskeyCeremony::CHALLENGE_TTL_SECONDS
        ) {
            throw new PasskeyRegistrationFailedException(PasskeyRegistrationFailure::Expired);
        }

        // De opties kwamen er alleen binnen de tien minuten; de registratie volgt die opties.
        $this->ensureRecent->handle($data->mark, $data->optionsIssuedAt);

        try {
            $record = UserPasskeyCeremony::verifyRegistration(
                $user,
                $data->credentialJson,
                $data->optionsJson,
                $data->rpId,
                $data->origins,
            );
        } catch (\Throwable) {
            throw new PasskeyRegistrationFailedException(PasskeyRegistrationFailure::Failed);
        }

        $credentialId = Base64UrlSafe::encodeUnpadded($record->publicKeyCredentialId);
        if (UserPasskeyCredential::query()->where('credential_id', $credentialId)->exists()) {
            throw new PasskeyRegistrationFailedException(PasskeyRegistrationFailure::Failed);
        }

        $credential = UserPasskeyCredential::query()->create([
            'tenant_id' => (int) $user->tenant_id,
            'user_id' => (int) $user->id,
            'credential_id' => $credentialId,
            'credential_public_key' => base64_encode($record->credentialPublicKey),
            'user_handle' => $record->userHandle,
            'transports' => $record->transports,
            'aaguid' => $record->aaguid->toRfc4122(),
            'backup_eligible' => $record->backupEligible,
            'backup_status' => $record->backupStatus,
            'sign_count' => $record->counter,
            'device_label' => $data->deviceLabel,
            'last_used_at' => $data->now,
        ]);

        $this->audit->record(
            userId: (int) $user->id,
            tenantId: (int) $user->tenant_id,
            action: 'auth.passkey_registered',
            modelType: User::class,
            modelId: (int) $user->id,
            payload: [
                'user_id' => (int) $user->id,
                'user_name' => $user->name,
                'device_label' => $data->deviceLabel,
                'credential_id' => (int) $credential->id,
            ],
        );

        return $credential;
    }
}
