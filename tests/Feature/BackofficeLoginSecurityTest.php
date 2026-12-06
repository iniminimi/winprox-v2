<?php

use App\Actions\Auth\RecordBackofficeLoginAction;
use App\Http\Middleware\EnsureAbsoluteSessionLifetime;
use App\Livewire\Auth\Register;
use App\Livewire\Dashboard;
use App\Livewire\Pages\Settings;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Auth\BackofficePassword;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

function replaceHttpFakes(mixed $callback): void
{
    $factory = app(Illuminate\Http\Client\Factory::class);
    (new ReflectionProperty($factory, 'stubCallbacks'))
        ->setValue($factory, new Illuminate\Support\Collection);

    Http::fake($callback);
}

it('weigert een kort wachtwoord en een gelekt wachtwoord, en laat door als de lekservice uit ligt', function () {
    $short = validator(
        ['password' => 'kortwoord', 'password_confirmation' => 'kortwoord'],
        ['password' => [...BackofficePassword::constraints(), 'confirmed']],
    );
    expect($short->fails())->toBeTrue();

    $hash = strtoupper(sha1('wachtwoord123'));
    replaceHttpFakes([
        'api.pwnedpasswords.com/*' => Http::response(substr($hash, 5).":5\n", 200),
    ]);
    $leaked = validator(
        ['password' => 'wachtwoord123', 'password_confirmation' => 'wachtwoord123'],
        ['password' => [...BackofficePassword::constraints(), 'confirmed']],
    );
    expect($leaked->fails())->toBeTrue();

    replaceHttpFakes(function () {
        throw new ConnectionException('down');
    });
    $open = validator(
        ['password' => 'wachtwoord123', 'password_confirmation' => 'wachtwoord123'],
        ['password' => [...BackofficePassword::constraints(), 'confirmed']],
    );
    expect($open->fails())->toBeFalse();
});

it('noteert een aanmelding buiten de uren en een reeks nieuwe aanmeldingen', function () {
    // Vast tijdstip: rond middernacht valt de reeks anders over twee dagen.
    $this->travelTo(\Illuminate\Support\Carbon::parse('2026-10-14 10:00:00', 'Europe/Brussels'));
    $tenant = Tenant::factory()->create([
        'login_alert_enabled' => true,
        'login_alert_start' => '00:00',
        'login_alert_end' => '23:59',
    ]);
    $user = User::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Piet']);

    app(RecordBackofficeLoginAction::class)->handle($user);
    app(RecordBackofficeLoginAction::class)->handle($user);
    app(RecordBackofficeLoginAction::class)->handle($user);

    expect(DB::table('audit_logs')->where('action', 'auth.login_outside_hours')->count())->toBe(3)
        ->and(DB::table('audit_logs')->where('action', 'auth.session_burst')->count())->toBe(1);

    seedTenantPastOnboarding($tenant);

    $marker = strstr(__('dashboard.security.session_burst', [
        'name' => 'Piet',
        'count' => 3,
        'time' => "\0",
    ]), "\0", true);
    $html = Livewire::actingAs($user)->test(Dashboard::class)
        ->assertSee('Piet')
        ->assertSee(__('dashboard.security.alerts_heading', ['tenant' => $tenant->name]), false)
        ->assertSee(trans_choice('dashboard.security.alerts_count', 4, ['count' => 4]), false)
        ->assertSeeHtml('wp-settings-section-toggle')
        ->assertSeeHtml('wp-pill wp-pill--progress')
        ->assertSee($marker, false)
        ->html();
    $intent = strpos($html, __('dashboard.intent.title'));
    $dashboard = strpos($html, __('dashboard.title'));
    $alert = strpos($html, $marker);
    expect($intent)->not->toBeFalse()
        ->and($dashboard)->toBeGreaterThan($intent)
        ->and($alert)->toBeGreaterThan($dashboard);
});

it('stopt een sessie na twaalf uur en toont de kaart alleen aan een beheerder', function () {
    $tenant = Tenant::factory()->create();
    $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id]);
    $employee = User::factory()->employee()->create(['tenant_id' => $tenant->id]);

    $this->actingAs($admin)
        ->withSession(['auth_logged_in_at' => now()->subHours(EnsureAbsoluteSessionLifetime::HOURS + 1)->timestamp])
        ->get(route('dashboard'))
        ->assertRedirect(route('login'));

    Livewire::actingAs($employee)->test(Dashboard::class)
        ->assertDontSee(__('dashboard.security.prompt_title'));

    Livewire::actingAs($admin)->test(Dashboard::class)
        ->assertSee(__('dashboard.security.prompt_title'))
        ->call('decidePhoneLogin', false)
        ->assertDontSee(__('dashboard.security.prompt_title'));

    expect($tenant->fresh()->backoffice_phone_login_enabled)->toBeFalse()
        ->and($tenant->fresh()->backoffice_phone_login_decided_at)->not->toBeNull();
});

it('zet aanmelden met Windows Hello of Touch ID aan en uit bij de organisatie', function () {
    $tenant = Tenant::factory()->create();
    $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id]);
    $employee = User::factory()->employee()->create(['tenant_id' => $tenant->id]);

    Livewire::actingAs($employee)
        ->test(Settings::class)
        ->set('backofficePhoneLogin', true)
        ->assertForbidden();

    Livewire::actingAs($admin)
        ->test(Settings::class)
        ->assertSee(__('settings.security.passkey_login'))
        ->set('backofficePhoneLogin', true);

    expect($tenant->fresh()->backoffice_phone_login_enabled)->toBeTrue()
        ->and($tenant->fresh()->backoffice_phone_login_decided_at)->not->toBeNull();

    Livewire::actingAs($admin)
        ->test(Settings::class)
        ->set('backofficePhoneLogin', false);

    expect($tenant->fresh()->backoffice_phone_login_enabled)->toBeFalse();
});

it('houdt een registratie tegen op een te kort wachtwoord', function () {
    Livewire::test(Register::class)
        ->set('password', 'kortwoord')
        ->set('password_confirmation', 'kortwoord')
        ->call('register')
        ->assertHasErrors(['password']);
});
