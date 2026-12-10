<?php

namespace App\Enums;

/**
 * Welke teller een ijkpunt zet. Nu alleen overuren; verlofstelsels met een
 * code voor het sociaal secretariaat kunnen later als extra teller bijkomen.
 */
enum BalanceCounter: string
{
    case Overtime = 'overtime';
}
