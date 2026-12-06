<?php

namespace App\Data\Auth;

use Carbon\CarbonInterface;

/**
 * Invoer om een passkey van dit toestel te bewaren. De ingang haalt de challenge uit de sessie.
 */
final readonly class RegisterUserPasskeyData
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
        public string $deviceLabel,
        public BackofficeLoginMarkData $mark,
        public CarbonInterface $now,
    ) {}
}
