<?php

namespace App\Enums;

/**
 * Waarom aanmelden met een passkey niet lukte. De ingang vertaalt dit naar een melding.
 */
enum PasskeyLoginFailure: string
{
    /** Bekende sleutel, maar handtekening, challenge, domein of gebruiker klopt niet. */
    case Failed = 'failed';

    /** Deze sleutel bestaat niet (meer) in WinProx. */
    case UnknownCredential = 'unknown_credential';

    /** Te veel pogingen. */
    case Throttled = 'throttled';

    /** De organisatie heeft aanmelden met een passkey niet aan. */
    case Disabled = 'disabled';
}
