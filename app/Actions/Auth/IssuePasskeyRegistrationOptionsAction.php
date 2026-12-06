<?php

namespace App\Actions\Auth;

use App\Data\Auth\BackofficeLoginMarkData;
use App\Enums\PasskeyRegistrationFailure;
use App\Exceptions\Auth\PasskeyRegistrationFailedException;
use App\Models\User;
use App\Support\Auth\UserPasskeyCeremony;

/**
 * Opties om een passkey op dit toestel te maken. Alle bestaande sleutels van de gebruiker
 * staan in de uitsluitlijst, zodat hetzelfde toestel geen tweede sleutel maakt.
 * Alleen kort na aanmelden met wachtwoord of Microsoft.
 */
class IssuePasskeyRegistrationOptionsAction
{
    public function __construct(private EnsureRecentPasswordLoginAction $ensureRecent) {}

    /**
     * @return array<string, mixed>
     */
    public function handle(User $user, string $rpId, BackofficeLoginMarkData $mark, int $nowTimestamp): array
    {
        $this->ensureRecent->handle($mark, $nowTimestamp);
        $user->loadMissing(['tenant', 'passkeyCredentials']);
        if (! $user->is_active || $user->tenant === null) {
            throw new PasskeyRegistrationFailedException(PasskeyRegistrationFailure::Failed);
        }

        if (! $user->tenant->allowsBackofficePasskeys()) {
            throw new PasskeyRegistrationFailedException(PasskeyRegistrationFailure::Disabled);
        }

        return UserPasskeyCeremony::deviceRegistrationOptions($user, $user->passkeyCredentials, $rpId);
    }
}
