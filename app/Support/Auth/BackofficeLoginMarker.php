<?php

namespace App\Support\Auth;

use App\Data\Auth\BackofficeLoginMarkData;
use App\Enums\BackofficeLoginMethod;
use Illuminate\Contracts\Session\Session;

/**
 * HTTP-laag: zet en leest de aanmeldmanier in de sessie. Alleen gezet door het
 * wachtwoordformulier, de Microsoft-callback en een geslaagde passkey; niet door de
 * login-listener, zodat een onthoud-cookie geen markering krijgt.
 */
final class BackofficeLoginMarker
{
    private const METHOD_KEY = 'auth_method';

    private const AT_KEY = 'auth_method_at';

    public static function mark(Session $session, BackofficeLoginMethod $method, int $at): void
    {
        $session->put(self::METHOD_KEY, $method->value);
        $session->put(self::AT_KEY, $at);
    }

    public static function read(Session $session): BackofficeLoginMarkData
    {
        $method = BackofficeLoginMethod::tryFrom((string) $session->get(self::METHOD_KEY, ''));
        $at = $session->get(self::AT_KEY);

        return new BackofficeLoginMarkData($method, is_numeric($at) ? (int) $at : null);
    }
}
