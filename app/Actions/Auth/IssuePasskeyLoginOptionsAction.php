<?php

namespace App\Actions\Auth;

use App\Support\Auth\UserPasskeyCeremony;

/**
 * Opties om aan te melden met een passkey op dit toestel. Vindbaar: de organisatie en de
 * gebruiker zijn vooraf onbekend, de browser kiest de sleutel (ook een gsm via de browser-QR).
 */
class IssuePasskeyLoginOptionsAction
{
    /**
     * @return array<string, mixed>
     */
    public function handle(string $rpId): array
    {
        return UserPasskeyCeremony::discoverableAssertionOptions($rpId);
    }
}
