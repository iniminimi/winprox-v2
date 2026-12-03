<?php

declare(strict_types=1);

namespace App\Enums;

/** Wifi-status van een camera in Platform > Toestellen. */
enum CameraLinkStatus: string
{
    /** Gekoppeld (eigen sleutel) en recent contact. */
    case Linked = 'linked';
    /** Klaargezet voor een scherm in Toestellen; wacht op de inschrijving via dat scherm. */
    case Expected = 'expected';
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
            self::Expected, self::Waiting => 'progress',
            self::Offline, self::Flashed, self::NeverSeen => 'closed',
        };
    }
}
