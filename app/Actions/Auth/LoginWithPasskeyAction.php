<?php

namespace App\Actions\Auth;

use App\Data\Auth\PasskeyLoginData;
use App\Enums\BackofficeLoginThrottleStep;
use App\Enums\PasskeyLoginFailure;
use App\Exceptions\Auth\PasskeyLoginFailedException;
use App\Models\User;
use App\Models\UserPasskeyCredential;
use App\Support\Audit\AuditRecorder;
use App\Support\Auth\UserPasskeyCeremony;

/**
 * Controleert een passkey en geeft de gebruiker terug. Aanmelden zelf (Auth::login) doet
 * de ingang, zodat auth.login, het loginalarm en de reeks via de bestaande listener lopen.
 *
 * Tellers: een bekende sleutel telt elke afwijzing op het e-mailadres van die gebruiker
 * (zelfde teller als het wachtwoord). Een onbekende sleutel telt apart per IP-adres.
 */
class LoginWithPasskeyAction
{
    public function __construct(
        private AuditRecorder $audit,
        private ThrottleBackofficeLoginAction $throttle,
        private ThrottleUnknownPasskeyAction $throttleUnknown,
    ) {}

    public function handle(PasskeyLoginData $data): User
    {
        $wait = $this->throttleUnknown->handle($data->ip, BackofficeLoginThrottleStep::Check);
        if ($wait !== null) {
            throw new PasskeyLoginFailedException(PasskeyLoginFailure::Throttled, $wait);
        }

        $credentialId = UserPasskeyCeremony::credentialIdFrom($data->credentialJson);
        $stored = $credentialId !== null
            ? UserPasskeyCredential::query()->with('user.tenant')->where('credential_id', $credentialId)->first()
            : null;
        $user = $stored?->user;

        if (! $stored instanceof UserPasskeyCredential || ! $user instanceof User) {
            $this->throttleUnknown->handle($data->ip, BackofficeLoginThrottleStep::Failure);

            throw new PasskeyLoginFailedException(PasskeyLoginFailure::UnknownCredential);
        }

        $email = (string) $user->email;
        $wait = $this->throttle->handle($email, $data->ip, BackofficeLoginThrottleStep::Check);
        if ($wait !== null) {
            throw new PasskeyLoginFailedException(PasskeyLoginFailure::Throttled, $wait);
        }

        if (! $this->challengeIsFresh($data)) {
            $this->reject($email, $data);
        }

        try {
            $record = UserPasskeyCeremony::verifyStoredAssertion(
                $stored,
                $data->credentialJson,
                (string) $data->optionsJson,
                $data->rpId,
                $data->origins,
            );
        } catch (\Throwable) {
            $this->reject($email, $data);
        }

        if (! $user->is_active || $user->tenant_id === null || (int) $user->tenant_id !== (int) $stored->tenant_id) {
            $this->reject($email, $data);
        }

        if (! $user->tenant?->allowsBackofficePasskeys()) {
            throw new PasskeyLoginFailedException(PasskeyLoginFailure::Disabled);
        }

        $this->throttle->handle($email, $data->ip, BackofficeLoginThrottleStep::Success);

        $stored->update([
            'sign_count' => $record->counter,
            'backup_status' => $record->backupStatus,
            'last_used_at' => $data->now,
        ]);

        $this->audit->record(
            userId: (int) $user->id,
            tenantId: (int) $user->tenant_id,
            action: 'auth.passkey_login',
            modelType: User::class,
            modelId: (int) $user->id,
            payload: [
                'user_name' => $user->name,
                'device_label' => $stored->device_label,
            ],
        );

        return $user;
    }

    private function reject(string $email, PasskeyLoginData $data): never
    {
        $this->throttle->handle($email, $data->ip, BackofficeLoginThrottleStep::Failure);

        throw new PasskeyLoginFailedException(PasskeyLoginFailure::Failed);
    }

    private function challengeIsFresh(PasskeyLoginData $data): bool
    {
        return $data->optionsJson !== null
            && $data->optionsJson !== ''
            && $data->optionsIssuedAt !== null
            && $data->now->getTimestamp() - $data->optionsIssuedAt <= UserPasskeyCeremony::CHALLENGE_TTL_SECONDS;
    }
}
