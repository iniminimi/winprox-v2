<?php

namespace App\Actions\Auth;

use App\Enums\BackofficeLoginThrottleStep;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Begrenst aanmeldpogingen met een onbekende passkey per IP-adres. Een bekende sleutel
 * telt op het e-mailadres van die gebruiker (ThrottleBackofficeLoginAction), deze teller
 * staat daar los van. Drempel niet overnemen naar de publieke technische fiche.
 */
class ThrottleUnknownPasskeyAction
{
    public const IP_MAX_ATTEMPTS = 20;

    public const IP_DECAY_SECONDS = 900;

    /**
     * Check: seconden tot een nieuwe poging mag, of null.
     * Failure: telt een poging met een onbekende sleutel en geeft de wachttijd terug.
     * Success: doet niets (een geslaagde passkey wist alleen de e-mailtellers).
     */
    public function handle(string $ip, BackofficeLoginThrottleStep $step): ?int
    {
        $key = 'backoffice-passkey:ip:'.hash('sha256', trim($ip) !== '' ? trim($ip) : 'unknown');

        if ($step === BackofficeLoginThrottleStep::Failure) {
            RateLimiter::hit($key, self::IP_DECAY_SECONDS);
        }

        if ($step === BackofficeLoginThrottleStep::Success
            || ! RateLimiter::tooManyAttempts($key, self::IP_MAX_ATTEMPTS)
        ) {
            return null;
        }

        return max(1, RateLimiter::availableIn($key));
    }
}
