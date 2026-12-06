<?php

namespace App\Actions\Auth;

use App\Data\Auth\BackofficeLoginMarkData;
use App\Enums\BackofficeLoginMethod;
use App\Enums\PasskeyRegistrationFailure;
use App\Exceptions\Auth\PasskeyRegistrationFailedException;

/**
 * Een passkey toevoegen mag alleen kort na aanmelden met wachtwoord of Microsoft.
 * Een passkey-sessie of een onthoud-cookie volstaat niet.
 */
class EnsureRecentPasswordLoginAction
{
    public const MAX_AGE_SECONDS = 600;

    public function handle(BackofficeLoginMarkData $mark, int $atTimestamp): void
    {
        $allowed = in_array($mark->method, [BackofficeLoginMethod::Password, BackofficeLoginMethod::Microsoft], true)
            && $mark->at !== null
            && $atTimestamp - $mark->at >= 0
            && $atTimestamp - $mark->at <= self::MAX_AGE_SECONDS;

        if (! $allowed) {
            throw new PasskeyRegistrationFailedException(PasskeyRegistrationFailure::ReauthRequired);
        }
    }
}
