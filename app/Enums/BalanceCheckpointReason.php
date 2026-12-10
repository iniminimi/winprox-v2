<?php

namespace App\Enums;

enum BalanceCheckpointReason: string
{
    /** Start uurregistratie: vóór deze dag telt niets mee. */
    case Start = 'start';
    /** Uitbetaling: het saldo gaat (meestal) naar nul. */
    case Payout = 'payout';
    /** Correctie: een ander saldo vanaf die dag. */
    case Correction = 'correction';
}
