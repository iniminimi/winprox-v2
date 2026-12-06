<?php

namespace App\Data\Auth;

use Carbon\CarbonInterface;

/**
 * Invoer voor aanmelden met een passkey. De ingang haalt de challenge uit de sessie.
 */
final readonly class PasskeyLoginData
{
    /**
     * @param  list<string>  $origins
     */
    public function __construct(
        public string $credentialJson,
        public ?string $optionsJson,
        public ?int $optionsIssuedAt,
        public string $rpId,
        public array $origins,
        public string $ip,
        public CarbonInterface $now,
    ) {}
}
