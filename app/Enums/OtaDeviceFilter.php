<?php

declare(strict_types=1);

namespace App\Enums;

/** Tellers en lijst op "Updates op afstand": welke prikklokken tonen. */
enum OtaDeviceFilter: string
{
    case Latest = 'latest';
    case Waiting = 'waiting';
    case Returned = 'returned';
    case Test = 'test';
    case All = 'all';

    /** De vier tellers bovenaan (All is "alle prikklokken tonen"). @return list<self> */
    public static function counters(): array
    {
        return [self::Latest, self::Waiting, self::Returned, self::Test];
    }
}
