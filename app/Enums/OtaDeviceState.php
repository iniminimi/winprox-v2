<?php

declare(strict_types=1);

namespace App\Enums;

/** Toestand van een prikklok tijdens updates op afstand. */
enum OtaDeviceState: string
{
    case Waiting = 'waiting';
    case Updated = 'updated';
    case RolledBack = 'rolled_back';
    case Failed = 'failed';
    case RollbackRequested = 'rollback_requested';
    case RollbackDone = 'rollback_done';
    case RollbackRefused = 'rollback_refused';
}
