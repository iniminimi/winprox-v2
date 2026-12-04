<?php

declare(strict_types=1);

namespace App\Enums;

enum FirmwareRolloutStatus: string
{
    case Active = 'active';
    case Stopped = 'stopped';
}
