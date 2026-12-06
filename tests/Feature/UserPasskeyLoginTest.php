<?php

use App\Actions\Auth\IssuePasskeyLoginOptionsAction;
use App\Actions\Auth\IssuePasskeyRegistrationOptionsAction;
use App\Actions\Auth\LoginWithPasskeyAction;
use App\Actions\Auth\RegisterUserPasskeyAction;
use App\Actions\Auth\ThrottleUnknownPasskeyAction;
use App\Data\Auth\BackofficeLoginMarkData;
use App\Data\Auth\PasskeyLoginData;
use App\Data\Auth\RegisterUserPasskeyData;
use App\Enums\BackofficeLoginMethod;
use App\Enums\PasskeyLoginFailure;
use App\Exceptions\Auth\PasskeyLoginFailedException;
use App\Exceptions\Auth\PasskeyRegistrationFailedException;
use App\Livewire\Auth\Login;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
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

function passwordMark(int $minutesAgo = 1, BackofficeLoginMethod $method = BackofficeLoginMethod::Password): BackofficeLoginMarkData
{
    return new BackofficeLoginMarkData($method, now()->subMinutes($minutesAgo)->timestamp);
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

    $options = app(IssuePasskeyRegistrationOptionsAction::class)->handle($user, 'localhost', passwordMark(), now()->timestamp);

    expect($options['authenticatorSelection']['residentKey'])->toBe('required')
        ->and($options['authenticatorSelection']['userVerification'])->toBe('required')
        ->and($options['authenticatorSelection']['authenticatorAttachment'])->toBe('platform')
        ->and(collect($options['excludeCredentials'])->pluck('id')->sort()->values()->all())
        ->toBe(collect([$first->credential_id, $second->credential_id])->sort()->values()->all());
});

it('bewaart een nieuwe passkey en schrijft auth.passkey_registered', function () {
    $user = passkeyTenantUser();
    $options = app(IssuePasskeyRegistrationOptionsAction::class)->handle($user, 'localhost', passwordMark(), now()->timestamp);
    $device = new FakePasskeyAuthenticator;

    $credential = app(RegisterUserPasskeyAction::class)->handle($user, new RegisterUserPasskeyData(
        credentialJson: $device->register($options),
        optionsJson: json_encode($options),
        optionsIssuedAt: now()->timestamp,
        rpId: 'localhost',
        origins: ['http://localhost'],
        deviceLabel: 'Edge op Windows',
        mark: passwordMark(),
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

it('laat een passkey alleen toevoegen binnen tien minuten na wachtwoord of Microsoft', function () {
    $user = passkeyTenantUser();
    $issue = app(IssuePasskeyRegistrationOptionsAction::class);

    expect($issue->handle($user, 'localhost', passwordMark(9), now()->timestamp))->toHaveKey('challenge')
        ->and($issue->handle($user, 'localhost', passwordMark(2, BackofficeLoginMethod::Microsoft), now()->timestamp))->toHaveKey('challenge');

    expect(fn () => $issue->handle($user, 'localhost', passwordMark(11), now()->timestamp))
        ->toThrow(PasskeyRegistrationFailedException::class, 'reauth_required');
    expect(fn () => $issue->handle($user, 'localhost', passwordMark(1, BackofficeLoginMethod::Passkey), now()->timestamp))
        ->toThrow(PasskeyRegistrationFailedException::class, 'reauth_required');
    expect(fn () => $issue->handle($user, 'localhost', BackofficeLoginMarkData::none(), now()->timestamp))
        ->toThrow(PasskeyRegistrationFailedException::class, 'reauth_required');
});

it('markeert een aanmelding met wachtwoord in de sessie', function () {
    $user = passkeyTenantUser(['password' => Hash::make('wachtwoord-123-lang')]);

    Livewire::test(Login::class)
        ->set('email', $user->email)
        ->set('password', 'wachtwoord-123-lang')
        ->call('login')
        ->assertRedirect(route('dashboard'));

    expect(session('auth_method'))->toBe('password')
        ->and(session('auth_method_at'))->toBeInt();
});

function emailAttempts(string $email): int
{
    return RateLimiter::attempts('backoffice-login:email:'.hash('sha256', strtolower($email)));
}

it('telt elke afwijzing van een bekende sleutel op het e-mailadres en wist die tellers na succes', function () {
    $user = passkeyTenantUser();
    $device = new FakePasskeyAuthenticator;
    $device->storeFor($user);
    $action = app(LoginWithPasskeyAction::class);
    $issue = app(IssuePasskeyLoginOptionsAction::class);

    $options = $issue->handle('localhost');
    expect(fn () => $action->handle(passkeyLoginData($device->assert($options, 'wp-user-'.$user->id), $options, now()->subMinutes(10)->timestamp)))
        ->toThrow(PasskeyLoginFailedException::class);
    $options = $issue->handle('localhost');
    expect(fn () => $action->handle(passkeyLoginData($device->assert($options, 'wp-user-'.$user->id, 'https://evil.example', 'evil.example'), $options)))
        ->toThrow(PasskeyLoginFailedException::class);
    $other = $issue->handle('localhost');
    expect(fn () => $action->handle(passkeyLoginData($device->assert($other, 'wp-user-'.$user->id), $issue->handle('localhost'))))
        ->toThrow(PasskeyLoginFailedException::class);

    expect(emailAttempts($user->email))->toBe(3);

    $options = $issue->handle('localhost');
    $action->handle(passkeyLoginData($device->assert($options, 'wp-user-'.$user->id), $options));

    expect(emailAttempts($user->email))->toBe(0);
});

it('telt een inactieve gebruiker ook op het e-mailadres', function () {
    $user = passkeyTenantUser(['is_active' => false]);
    $device = new FakePasskeyAuthenticator;
    $device->storeFor($user);
    $options = app(IssuePasskeyLoginOptionsAction::class)->handle('localhost');

    expect(fn () => app(LoginWithPasskeyAction::class)->handle(passkeyLoginData($device->assert($options, 'wp-user-'.$user->id), $options)))
        ->toThrow(PasskeyLoginFailedException::class, 'failed');
    expect(emailAttempts($user->email))->toBe(1);
});

it('begrenst onbekende sleutels apart per IP-adres op twintig pogingen', function () {
    $user = passkeyTenantUser();
    $known = new FakePasskeyAuthenticator;
    $known->storeFor($user);
    $action = app(LoginWithPasskeyAction::class);
    $options = app(IssuePasskeyLoginOptionsAction::class)->handle('localhost');

    for ($i = 0; $i < ThrottleUnknownPasskeyAction::IP_MAX_ATTEMPTS; $i++) {
        try {
            $action->handle(passkeyLoginData((new FakePasskeyAuthenticator)->assert($options, 'wp-user-0'), $options));
        } catch (PasskeyLoginFailedException $e) {
            expect($e->reason)->toBe(PasskeyLoginFailure::UnknownCredential);
        }
    }

    try {
        $action->handle(passkeyLoginData($known->assert($options, 'wp-user-'.$user->id), $options));
        $this->fail('Verwacht: te veel pogingen.');
    } catch (PasskeyLoginFailedException $e) {
        expect($e->reason)->toBe(PasskeyLoginFailure::Throttled)
            ->and($e->retryAfterSeconds)->toBeGreaterThan(0);
    }

    expect(RateLimiter::attempts('backoffice-login:ip:'.hash('sha256', '10.0.0.1')))->toBe(0)
        ->and(emailAttempts($user->email))->toBe(0);
});

function passkeyHttpLogin($test, FakePasskeyAuthenticator $device, int $userId, ?string $origin = null)
{
    $options = $test->postJson(route('login.passkey.options'))->assertOk()->json();

    return $test->postJson(route('login.passkey'), [
        'credential' => $device->assert($options, 'wp-user-'.$userId, $origin),
    ]);
}

it('toont de passkey-knop en het webauthn-voorstel op het loginscherm, zonder QR', function () {
    $this->get(route('login'))
        ->assertOk()
        ->assertSee(__('auth.passkey.submit'))
        ->assertSee('autocomplete="username webauthn"', false)
        ->assertSee('wire:ignore', false)
        ->assertDontSee('wp-auth-login-qr', false);
});

it('meldt aan via de passkey-route met markering en beide auditregels', function () {
    $user = passkeyTenantUser();
    $device = new FakePasskeyAuthenticator;
    $device->storeFor($user);

    passkeyHttpLogin($this, $device, $user->id)
        ->assertOk()
        ->assertJson(['ok' => true, 'redirect' => route('dashboard')]);

    $this->assertAuthenticatedAs($user);
    expect(session('auth_method'))->toBe('passkey')
        ->and(session('auth_logged_in_at'))->not->toBeNull()
        ->and(AuditLog::query()->where('model_id', $user->id)->where('action', 'auth.login')->count())->toBe(1)
        ->and(AuditLog::query()->where('model_id', $user->id)->where('action', 'auth.passkey_login')->count())->toBe(1);
});

it('geeft een inactieve gebruiker dezelfde melding als een fout wachtwoord', function () {
    $user = passkeyTenantUser(['is_active' => false]);
    $device = new FakePasskeyAuthenticator;
    $device->storeFor($user);

    passkeyHttpLogin($this, $device, $user->id)
        ->assertStatus(422)
        ->assertJsonPath('message', __('auth.errors.failed'));
    $this->assertGuest();
});

it('zegt alleen bij een onbekende sleutel dat de passkey niet meer bestaat', function () {
    $user = passkeyTenantUser();
    $known = new FakePasskeyAuthenticator;
    $known->storeFor($user);

    passkeyHttpLogin($this, new FakePasskeyAuthenticator, $user->id)
        ->assertStatus(422)
        ->assertJsonPath('error', 'unknown_credential')
        ->assertJsonPath('message', __('auth.passkey.errors.unknown'));

    passkeyHttpLogin($this, $known, $user->id, 'https://evil.example')
        ->assertStatus(422)
        ->assertJsonPath('message', __('auth.errors.failed'));
    $this->assertGuest();
});

it('weigert na verificatie een organisatie waar de schakelaar uit staat', function () {
    $user = passkeyTenantUser(enabled: false);
    $device = new FakePasskeyAuthenticator;
    $device->storeFor($user);

    passkeyHttpLogin($this, $device, $user->id)
        ->assertStatus(422)
        ->assertJsonPath('error', 'disabled')
        ->assertJsonPath('message', __('auth.passkey.errors.disabled'));
    $this->assertGuest();
});

it('laat een challenge maar één keer gebruiken', function () {
    $user = passkeyTenantUser();
    $device = new FakePasskeyAuthenticator;
    $device->storeFor($user);
    $options = $this->postJson(route('login.passkey.options'))->json();
    $credential = $device->assert($options, 'wp-user-'.$user->id);

    $this->postJson(route('login.passkey'), ['credential' => $credential])->assertOk();
    auth()->logout();
    $this->postJson(route('login.passkey'), ['credential' => $credential])->assertStatus(422);
});
