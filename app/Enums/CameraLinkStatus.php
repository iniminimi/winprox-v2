<?php

declare(strict_types=1);

namespace App\Enums;

enum CameraLinkStatus: string
{
    case Linked = 'linked';
    case Offline = 'offline';
    case NotLinked = 'not_linked';
}
