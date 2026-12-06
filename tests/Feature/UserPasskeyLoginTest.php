<?php

use App\Actions\Auth\IssuePasskeyLoginOptionsAction;
use App\Actions\Auth\IssuePasskeyRegistrationOptionsAction;
use App\Actions\Auth\LoginWithPasskeyAction;
use App\Actions\Auth\RegisterUserPasskeyAction;
use App\Data\Auth\PasskeyLoginData;
use App\Data\Auth\RegisterUserPasskeyData;
use App\Exceptions\Auth\PasskeyLoginFailedException;
use App\Models\AuditLog;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserPasskeyCredential;
use Tests\Support\FakePasskeyAuthenticator;

it('bewaart meerdere passkeys per gebruiker, één per toestel', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    foreach (['Edge op Windows', 'Safari op iPad'] as $i => $label) {
        UserPasskeyCredential::query()->create([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'credential_id' => 'cred-'.$i,
            'credential_public_key' => base64_encode('key'),
            'user_handle' => 'wp-user-'.$user->id,
            'device_label' => $label,
            'sign_count' => 0,
        ]);
    }

    expect($user->passkeyCredentials()->count())->toBe(2);
});

function passkeyTenantUser(array $userAttributes = [], bool $enabled = true): User
{
    $tenant = Tenant::factory()->create(['backoffice_phone_login_enabled' => $enabled]);

    return User::factory()->create(array_merge([
        'tenant_id' => $tenant->id,
        'email' => 'hello'.uniqid().'@example.com',
    ], $userAttributes));
}

function passkeyLoginData(string $credentialJson, array $options, ?int $issuedAt = null): PasskeyLoginData
{
    return new PasskeyLoginData(
        credentialJson: $credentialJson,
        optionsJson: json_encode($options),
        optionsIssuedAt: $issuedAt ?? now()->timestamp,
        rpId: 'localhost',
        origins: ['http://localhost'],
        ip: '10.0.0.1',
        now: now(),
    );
}

it('maakt registratieopties met een vindbare sleutel en sluit alle sleutels van de gebruiker uit', function () {
    $user = passkeyTenantUser();
    $first = (new FakePasskeyAuthenticator)->storeFor($user, 'Edge op Windows');
    $second = (new FakePasskeyAuthenticator)->storeFor($user, 'Safari op iPad');

    $options = app(IssuePasskeyRegistrationOptionsAction::class)->handle($user, 'localhost');

    expect($options['authenticatorSelection']['residentKey'])->toBe('required')
        ->and($options['authenticatorSelection']['userVerification'])->toBe('required')
        ->and($options['authenticatorSelection']['authenticatorAttachment'])->toBe('platform')
        ->and(collect($options['excludeCredentials'])->pluck('id')->sort()->values()->all())
        ->toBe(collect([$first->credential_id, $second->credential_id])->sort()->values()->all());
});

it('bewaart een nieuwe passkey en schrijft auth.passkey_registered', function () {
    $user = passkeyTenantUser();
    $options = app(IssuePasskeyRegistrationOptionsAction::class)->handle($user, 'localhost');
    $device = new FakePasskeyAuthenticator;

    $credential = app(RegisterUserPasskeyAction::class)->handle($user, new RegisterUserPasskeyData(
        credentialJson: $device->register($options),
        optionsJson: json_encode($options),
        optionsIssuedAt: now()->timestamp,
        rpId: 'localhost',
        origins: ['http://localhost'],
        deviceLabel: 'Edge op Windows',
        now: now(),
    ));

    expect($credential->credential_id)->toBe($device->credentialIdB64())
        ->and($credential->user_handle)->toBe('wp-user-'.$user->id)
        ->and(AuditLog::query()->where('action', 'auth.passkey_registered')->where('model_id', $user->id)->exists())->toBeTrue();
});

it('meldt aan met een bekende sleutel en noteert auth.passkey_login', function () {
    $user = passkeyTenantUser();
    $device = new FakePasskeyAuthenticator;
    $stored = $device->storeFor($user);
    $options = app(IssuePasskeyLoginOptionsAction::class)->handle('localhost');

    expect($options['allowCredentials'] ?? [])->toBe([]);

    $result = app(LoginWithPasskeyAction::class)->handle(
        passkeyLoginData($device->assert($options, 'wp-user-'.$user->id), $options),
    );

    expect($result->id)->toBe($user->id)
        ->and($stored->fresh()->sign_count)->toBe(1)
        ->and($stored->fresh()->last_used_at)->not->toBeNull()
        ->and(AuditLog::query()->where('action', 'auth.passkey_login')->where('model_id', $user->id)->exists())->toBeTrue();
});

it('weigert een inactieve gebruiker, een verlopen challenge en een verkeerd domein', function () {
    $user = passkeyTenantUser();
    $device = new FakePasskeyAuthenticator;
    $device->storeFor($user);
    $action = app(LoginWithPasskeyAction::class);

    $options = app(IssuePasskeyLoginOptionsAction::class)->handle('localhost');
    expect(fn () => $action->handle(passkeyLoginData(
        $device->assert($options, 'wp-user-'.$user->id), $options, now()->subMinutes(10)->timestamp,
    )))->toThrow(PasskeyLoginFailedException::class, 'failed');

    $options = app(IssuePasskeyLoginOptionsAction::class)->handle('localhost');
    expect(fn () => $action->handle(passkeyLoginData(
        $device->assert($options, 'wp-user-'.$user->id, 'https://evil.example', 'evil.example'), $options,
    )))->toThrow(PasskeyLoginFailedException::class, 'failed');

    $user->update(['is_active' => false]);
    $options = app(IssuePasskeyLoginOptionsAction::class)->handle('localhost');
    expect(fn () => $action->handle(passkeyLoginData(
        $device->assert($options, 'wp-user-'.$user->id), $options,
    )))->toThrow(PasskeyLoginFailedException::class, 'failed');
});

it('weigert een onbekende sleutel en een organisatie met de schakelaar uit', function () {
    $user = passkeyTenantUser(enabled: false);
    $device = new FakePasskeyAuthenticator;
    $action = app(LoginWithPasskeyAction::class);
    $options = app(IssuePasskeyLoginOptionsAction::class)->handle('localhost');

    expect(fn () => $action->handle(passkeyLoginData(
        $device->assert($options, 'wp-user-'.$user->id), $options,
    )))->toThrow(PasskeyLoginFailedException::class, 'unknown_credential');

    $device->storeFor($user);
    $options = app(IssuePasskeyLoginOptionsAction::class)->handle('localhost');
    expect(fn () => $action->handle(passkeyLoginData(
        $device->assert($options, 'wp-user-'.$user->id), $options,
    )))->toThrow(PasskeyLoginFailedException::class, 'disabled');
});
