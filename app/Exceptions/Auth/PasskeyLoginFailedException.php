<?php

namespace App\Exceptions\Auth;

use App\Enums\PasskeyLoginFailure;
use RuntimeException;

class PasskeyLoginFailedException extends RuntimeException
{
    public function __construct(
        public readonly PasskeyLoginFailure $reason,
        public readonly ?int $retryAfterSeconds = null,
    ) {
        parent::__construct($reason->value);
    }
}
