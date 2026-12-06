<?php

namespace App\Actions\Auth;

use App\Data\Auth\BackofficeLoginMarkData;
use App\Enums\BackofficeLoginMethod;
use App\Models\User;

/**
 * Vraag na aanmelden met wachtwoord of Microsoft: "voortaan met Windows Hello / Touch ID?"
 * Alleen als de organisatie het aan heeft, de aanmelding vers is (binnen de tien minuten
 * waarin toevoegen mag) en dit toestel voor zover bekend nog geen passkey van deze
 * gebruiker heeft. "Later" geldt voor deze aanmelding, "Niet op dit toestel" blijft.
 */
class ShouldOfferDevicePasskeyAction
{
    public function handle(
        User $user,
        BackofficeLoginMarkData $mark,
        bool $deviceKnown,
        bool $deviceDeclined,
        ?int $laterForLoginAt,
        int $nowTimestamp,
    ): bool {
        $user->loadMissing('tenant');
        if (! $user->is_active || $user->tenant === null || ! $user->tenant->allowsBackofficePasskeys()) {
            return false;
        }

        if ($deviceKnown || $deviceDeclined) {
            return false;
        }

        if (! in_array($mark->method, [BackofficeLoginMethod::Password, BackofficeLoginMethod::Microsoft], true)
            || $mark->at === null
            || $nowTimestamp - $mark->at > EnsureRecentPasswordLoginAction::MAX_AGE_SECONDS
        ) {
            return false;
        }

        return $laterForLoginAt !== $mark->at;
    }
}
