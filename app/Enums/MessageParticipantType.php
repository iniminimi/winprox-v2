<?php

namespace App\Enums;

/** Afzender of ontvanger van een bericht: een uitvoerder of een backofficemedewerker. */
enum MessageParticipantType: string
{
    case Worker = 'worker';
    case User = 'user';
}
