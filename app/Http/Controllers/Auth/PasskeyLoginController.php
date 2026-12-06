<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Auth\IssuePasskeyLoginOptionsAction;
use App\Actions\Auth\LoginWithPasskeyAction;
use App\Data\Auth\PasskeyLoginData;
use App\Enums\BackofficeLoginMethod;
use App\Enums\PasskeyLoginFailure;
use App\Exceptions\Auth\PasskeyLoginFailedException;
use App\Http\Requests\Auth\PasskeyLoginRequest;
use App\Support\Auth\BackofficeLoginMarker;
use App\Support\Auth\PasskeyChallengeStore;
use App\Support\Auth\PasskeyDeviceCookies;
use App\Support\Auth\UserPasskeyCeremony;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Aanmelden met Windows Hello / Touch ID op het toestel zelf. Dun: challenge in de
 * sessie, de Action controleert, hier gebeurt Auth::login.
 */
class PasskeyLoginController
{
    public function options(Request $request, IssuePasskeyLoginOptionsAction $issue): JsonResponse
    {
        $options = $issue->handle(UserPasskeyCeremony::contextFromHost($request->getSchemeAndHttpHost())['rpId']);
        PasskeyChallengeStore::put($request->session(), PasskeyChallengeStore::LOGIN, $options, now()->timestamp);

        return response()->json($options);
    }

    public function login(PasskeyLoginRequest $request, LoginWithPasskeyAction $login): JsonResponse
    {
        $pending = PasskeyChallengeStore::pull($request->session(), PasskeyChallengeStore::LOGIN);
        $context = UserPasskeyCeremony::contextFromHost($request->getSchemeAndHttpHost());

        try {
            $user = $login->handle(new PasskeyLoginData(
                credentialJson: (string) $request->validated('credential'),
                optionsJson: $pending['options'],
                optionsIssuedAt: $pending['at'],
                rpId: $context['rpId'],
                origins: $context['origins'],
                ip: (string) $request->ip(),
                now: now(),
            ));
        } catch (PasskeyLoginFailedException $e) {
            return response()->json([
                'ok' => false,
                'error' => $e->reason->value,
                'message' => $this->message($e),
            ], 422);
        }

        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();
        BackofficeLoginMarker::mark($request->session(), BackofficeLoginMethod::Passkey, now()->timestamp);
        PasskeyDeviceCookies::queueAdd($request, PasskeyDeviceCookies::KNOWN, (int) $user->id);

        return response()->json(['ok' => true, 'redirect' => route('dashboard')]);
    }

    private function message(PasskeyLoginFailedException $e): string
    {
        return match ($e->reason) {
            PasskeyLoginFailure::Failed => __('auth.errors.failed'),
            PasskeyLoginFailure::UnknownCredential => __('auth.passkey.errors.unknown'),
            PasskeyLoginFailure::Disabled => __('auth.passkey.errors.disabled'),
            PasskeyLoginFailure::Throttled => __('auth.errors.throttle', ['seconds' => (int) $e->retryAfterSeconds]),
        };
    }
}
