<?php

namespace App\Enums;

/**
 * Waarom een passkey toevoegen niet lukte. De ingang vertaalt dit naar een melding.
 */
enum PasskeyRegistrationFailure: string
{
    /** Eerst opnieuw aanmelden met wachtwoord of Microsoft. */
    case ReauthRequired = 'reauth_required';

    /** De organisatie heeft aanmelden met een passkey niet aan. */
    case Disabled = 'disabled';

    /** De vraag van de browser is verlopen. */
    case Expired = 'expired';

    /** Het toestel gaf geen geldige sleutel terug. */
    case Failed = 'failed';
}
