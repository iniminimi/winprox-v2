<?php

namespace App\Support\Auth;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;

/**
 * HTTP-laag: wat dit toestel (deze browser) weet over passkeys, per gebruiker.
 * - KNOWN: deze gebruiker heeft hier een passkey gemaakt of mee aangemeld.
 * - DECLINED: deze gebruiker koos "Niet op dit toestel"; de vraag komt niet meer.
 */
final class PasskeyDeviceCookies
{
    public const KNOWN = 'wp_passkey_users';

    public const DECLINED = 'wp_passkey_declined';

    private const MINUTES = 60 * 24 * 365 * 5;

    public static function has(Request $request, string $cookie, int $userId): bool
    {
        return in_array($userId, self::ids($request, $cookie), true);
    }

    /** Heeft iemand op dit toestel al een passkey gemaakt of mee aangemeld? */
    public static function any(Request $request, string $cookie): bool
    {
        return self::ids($request, $cookie) !== [];
    }

    public static function queueAdd(Request $request, string $cookie, int $userId): void
    {
        $ids = self::ids($request, $cookie);
        if (! in_array($userId, $ids, true)) {
            $ids[] = $userId;
        }

        Cookie::queue(Cookie::make($cookie, json_encode(array_slice($ids, -20)), self::MINUTES, httpOnly: true));
    }

    /**
     * @return list<int>
     */
    private static function ids(Request $request, string $cookie): array
    {
        $decoded = json_decode((string) $request->cookie($cookie, '[]'), true);
        if (! is_array($decoded)) {
            return [];
        }

        return array_values(array_unique(array_map('intval', array_filter($decoded, 'is_numeric'))));
    }
}
