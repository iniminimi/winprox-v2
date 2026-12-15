<?php

namespace App\Enums;

/** Soort zipbestand op Abonnement. */
enum TenantTimeArchiveKind: string
{
    case Year = 'year';
    case Photos = 'photos';
    case Measurements = 'measurements';
}
