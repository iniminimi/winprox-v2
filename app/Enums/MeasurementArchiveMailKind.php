<?php

namespace App\Enums;

/** Welke mail over een metingen-zip: klaar, of nog een week. */
enum MeasurementArchiveMailKind: string
{
    case Ready = 'ready';
    case Warning = 'warning';
}
