<?php

namespace App\Exceptions\Auth;

use App\Enums\PasskeyRegistrationFailure;
use RuntimeException;

class PasskeyRegistrationFailedException extends RuntimeException
{
    public function __construct(public readonly PasskeyRegistrationFailure $reason)
    {
        parent::__construct($reason->value);
    }
}
