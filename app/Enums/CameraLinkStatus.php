<?php

declare(strict_types=1);

namespace App\Enums;

/** Wifi-status van een camera in Platform > Toestellen. */
enum CameraLinkStatus: string
{
    /** Gekoppeld (eigen sleutel) en recent contact. */
    case Linked = 'linked';
    /** Recent contact op MAC, maar nog geen camera_key: op wifi, wacht op koppeling. */
    case Waiting = 'waiting';
    /** Ooit gezien, nu stil. */
    case Offline = 'offline';
    /** Via USB geflasht, maar nog nooit online geweest. */
    case Flashed = 'flashed';
    /** Nog nooit iets van gehoord. */
    case NeverSeen = 'never_seen';

    public function pill(): string
    {
        return match ($this) {
            self::Linked => 'done',
            self::Waiting => 'progress',
            self::Offline, self::Flashed, self::NeverSeen => 'closed',
        };
    }
}
