<?php

namespace App\Data\Auth;

use App\Enums\BackofficeLoginMethod;

/**
 * Markering van de aanmelding in deze sessie: manier en tijdstip (unix), of leeg.
 */
final readonly class BackofficeLoginMarkData
{
    public function __construct(
        public ?BackofficeLoginMethod $method,
        public ?int $at,
    ) {}

    public static function none(): self
    {
        return new self(null, null);
    }
}
