<?php

namespace App\Enums;

/**
 * Wie je in Berichten kunt aanschrijven (tenant-instelling).
 * Location: wie minstens één vestiging deelt (plus teamgenoten).
 * Tenant: iedereen van de organisatie.
 */
enum MessageContactScope: string
{
    case Location = 'location';
    case Tenant = 'tenant';
}
