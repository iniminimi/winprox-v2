<?php

namespace App\Enums;

/**
 * Hoe iemand zich in deze sessie aanmeldde. Een onthoud-cookie zet geen markering.
 */
enum BackofficeLoginMethod: string
{
    case Password = 'password';
    case Microsoft = 'microsoft';
    case Passkey = 'passkey';
}
