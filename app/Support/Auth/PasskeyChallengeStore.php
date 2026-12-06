<?php

namespace App\Support\Auth;

use Illuminate\Contracts\Session\Session;

/**
 * HTTP-laag: bewaart de WebAuthn-opties (met challenge) in de sessie tot het antwoord
 * van de browser binnenkomt. Eenmalig: lezen haalt ze weg.
 */
final class PasskeyChallengeStore
{
    public const LOGIN = 'passkey_login_options';

    public const REGISTRATION = 'passkey_registration_options';

    /**
     * @param  array<string, mixed>  $options
     */
    public static function put(Session $session, string $slot, array $options, int $at): void
    {
        $session->put($slot, ['options' => json_encode($options), 'at' => $at]);
    }

    /**
     * @return array{options: ?string, at: ?int}
     */
    public static function pull(Session $session, string $slot): array
    {
        $stored = $session->pull($slot);
        if (! is_array($stored)) {
            return ['options' => null, 'at' => null];
        }

        return [
            'options' => is_string($stored['options'] ?? null) ? $stored['options'] : null,
            'at' => is_numeric($stored['at'] ?? null) ? (int) $stored['at'] : null,
        ];
    }
}
