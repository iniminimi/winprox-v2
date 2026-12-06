<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Auth\IssuePasskeyRegistrationOptionsAction;
use App\Actions\Auth\ListUserPasskeysAction;
use App\Actions\Auth\RegisterUserPasskeyAction;
use App\Data\Auth\RegisterUserPasskeyData;
use App\Enums\PasskeyRegistrationFailure;
use App\Exceptions\Auth\PasskeyRegistrationFailedException;
use App\Http\Requests\Auth\RegisterPasskeyRequest;
use App\Models\User;
use App\Support\Auth\BackofficeLoginMarker;
use App\Support\Auth\ComputerLabel;
use App\Support\Auth\PasskeyChallengeStore;
use App\Support\Auth\PasskeyDeviceCookies;
use App\Support\Auth\UserPasskeyCeremony;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Dit toestel toevoegen (Windows Hello / Touch ID). Dun: markering en challenge uit de
 * sessie, de Action controleert en bewaart.
 */
class PasskeyRegistrationController
{
    public function options(Request $request, IssuePasskeyRegistrationOptionsAction $issue): JsonResponse
    {
        $user = $this->user($request);

        try {
            $options = $issue->handle(
                $user,
                UserPasskeyCeremony::contextFromHost($request->getSchemeAndHttpHost())['rpId'],
                BackofficeLoginMarker::read($request->session()),
                now()->timestamp,
            );
        } catch (PasskeyRegistrationFailedException $e) {
            return $this->failed($e->reason);
        }

        PasskeyChallengeStore::put($request->session(), PasskeyChallengeStore::REGISTRATION, $options, now()->timestamp);

        return response()->json($options);
    }

    public function store(RegisterPasskeyRequest $request, RegisterUserPasskeyAction $register): JsonResponse
    {
        $user = $this->user($request);
        $pending = PasskeyChallengeStore::pull($request->session(), PasskeyChallengeStore::REGISTRATION);
        $context = UserPasskeyCeremony::contextFromHost($request->getSchemeAndHttpHost());

        try {
            $register->handle($user, new RegisterUserPasskeyData(
                credentialJson: (string) $request->validated('credential'),
                optionsJson: $pending['options'],
                optionsIssuedAt: $pending['at'],
                rpId: $context['rpId'],
                origins: $context['origins'],
                deviceLabel: ComputerLabel::fromUserAgent($request->userAgent()),
                mark: BackofficeLoginMarker::read($request->session()),
                now: now(),
            ));
        } catch (PasskeyRegistrationFailedException $e) {
            return $this->failed($e->reason);
        }

        PasskeyDeviceCookies::queueAdd($request, PasskeyDeviceCookies::KNOWN, (int) $user->id);

        return response()->json(['ok' => true, 'message' => __('auth.passkey.registered')]);
    }

    /**
     * Windows meldt dat dit toestel al een passkey van deze gebruiker heeft (de
     * toestelcookie ging verloren). Dan onthoudt dit toestel dat weer, zodat de
     * knop op het loginscherm terugkomt.
     */
    public function known(Request $request, ListUserPasskeysAction $list): JsonResponse
    {
        $user = $this->user($request);
        if ($list->handle((int) $user->id, (int) $user->tenant_id)->isEmpty()) {
            return response()->json(['ok' => false, 'message' => __('auth.passkey.errors.register_failed')], 422);
        }

        PasskeyDeviceCookies::queueAdd($request, PasskeyDeviceCookies::KNOWN, (int) $user->id);

        return response()->json(['ok' => true, 'message' => __('auth.passkey.registered')]);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        Gate::authorize('managePasskeys', $user);

        return $user;
    }

    private function failed(PasskeyRegistrationFailure $reason): JsonResponse
    {
        return response()->json([
            'ok' => false,
            'error' => $reason->value,
            'message' => match ($reason) {
                PasskeyRegistrationFailure::ReauthRequired => __('auth.passkey.errors.reauth'),
                PasskeyRegistrationFailure::Disabled => __('auth.passkey.errors.disabled_register'),
                PasskeyRegistrationFailure::Expired => __('auth.passkey.errors.expired'),
                PasskeyRegistrationFailure::Failed => __('auth.passkey.errors.register_failed'),
            },
        ], 422);
    }
}
