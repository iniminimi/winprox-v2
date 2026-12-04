<?php

declare(strict_types=1);

use App\Actions\Dashboard\HideDashboardIntentTileAction;
use App\Actions\Workers\ReleaseWorkerPhoneAction;
use App\Livewire\Dashboard;
use App\Livewire\Public\TimePortal;
use App\Livewire\ReleasePhones;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\ClockPoint;
use App\Models\InternalTeam;
use App\Models\Location;
use App\Models\Tenant;
use App\Models\Unit;
use App\Models\User;
use App\Models\Worker;
use App\Models\WorkerDevice;
use App\Models\WorkerPasskeyCredential;
use App\Support\Tenancy;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

afterEach(fn () => Tenancy::forget());

function releasePhonesWorker(Tenant $tenant, InternalTeam $team, array $attributes = []): Worker
{
    return Worker::factory()->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $team->id,
        ...$attributes,
    ]);
}

function releasePhonesTimeTenant(): array
{
    [$tenant, $admin] = tenantWithAdmin();
    $tenant->update(['has_time_module' => true]);

    return [$tenant->fresh(), $admin];
}

function releasePhonesLinkPhone(Worker $worker): WorkerDevice
{
    $device = WorkerDevice::factory()->create([
        'tenant_id' => $worker->tenant_id,
        'worker_id' => $worker->id,
    ]);
    $worker->forceFill(['clock_device_id' => $device->id])->save();

    return $device;
}

function releasePhonesPasskey(Worker $worker): void
{
    WorkerPasskeyCredential::query()->create([
        'tenant_id' => $worker->tenant_id,
        'worker_id' => $worker->id,
        'credential_id' => rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '='),
        'credential_public_key' => 'test-key',
        'user_handle' => 'wp-worker-'.$worker->id,
        'transports' => ['internal'],
        'sign_count' => 0,
    ]);
}

it('toont de tegel GSM vrijgeven voor beheerders en medewerkers', function () {
    [$tenant, $admin] = tenantWithAdmin();
    // Zelfde opzet als DashboardTest: zonder data toont het beginscherm de onboarding.
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    releasePhonesWorker($tenant, $team);
    Category::factory()->create(['tenant_id' => $tenant->id]);
    $location = Location::factory()->create(['tenant_id' => $tenant->id]);
    Unit::factory()->create(['tenant_id' => $tenant->id, 'location_id' => $location->id]);
    ClockPoint::factory()->create(['tenant_id' => $tenant->id, 'location_id' => $location->id]);
    $employee = User::factory()->employee()->create(['tenant_id' => $tenant->id]);

    foreach ([$admin, $employee] as $user) {
        Livewire::actingAs($user)
            ->test(Dashboard::class)
            ->assertSeeHtml('data-wp-intent-tile="release_phone"')
            ->assertSee(__('dashboard.release_phone.title'))
            ->assertSee(__('dashboard.release_phone.body'))
            ->call('openReleasePhones')
            ->assertDispatched('open-release-phones');
    }
});

it('verbergt de tegel voor een superuser', function () {
    $tenant = Tenant::factory()->create();
    Tenancy::actAs($tenant->id);
    $superuser = User::factory()->superuser()->create();

    expect($superuser->can('releasePhoneAny', Worker::class))->toBeFalse();
});

it('kan de tegel verbergen zoals de andere snelkoppelingen', function () {
    [, $admin] = tenantWithAdmin();

    app(HideDashboardIntentTileAction::class)->handle($admin, 'release_phone');

    expect($admin->refresh()->dashboard_hidden_tiles)->toBe(['release_phone']);
});

it('toont alleen uitvoerders met een gsm, pincode of passkey van de eigen organisatie', function () {
    [$tenant, $admin] = tenantWithAdmin();
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);

    $withPhone = releasePhonesWorker($tenant, $team, ['first_name' => 'Gsm', 'last_name' => 'Gekoppeld']);
    releasePhonesLinkPhone($withPhone);
    releasePhonesWorker($tenant, $team, ['first_name' => 'Pin', 'last_name' => 'Ingesteld', 'clock_pin_hash' => Hash::make('1234')]);
    releasePhonesPasskey(releasePhonesWorker($tenant, $team, ['first_name' => 'Pass', 'last_name' => 'Sleutel']));
    releasePhonesWorker($tenant, $team, ['first_name' => 'Niets', 'last_name' => 'Gekoppeld']);
    $inactive = releasePhonesWorker($tenant, $team, ['first_name' => 'Niet', 'last_name' => 'Actief', 'is_active' => false]);
    releasePhonesLinkPhone($inactive);

    $otherTenant = Tenant::factory()->create();
    $otherTeam = InternalTeam::factory()->create(['tenant_id' => $otherTenant->id]);
    $foreign = releasePhonesWorker($otherTenant, $otherTeam, ['first_name' => 'Andere', 'last_name' => 'Klant']);
    releasePhonesLinkPhone($foreign);

    Livewire::actingAs($admin)
        ->test(ReleasePhones::class)
        ->call('openModal')
        ->assertSet('open', true)
        ->assertSee('Gsm Gekoppeld')
        ->assertSee('Pin Ingesteld')
        ->assertSee('Pass Sleutel')
        ->assertDontSee('Niets Gekoppeld')
        ->assertDontSee('Niet Actief')
        ->assertDontSee('Andere Klant')
        ->set('search', 'Pin')
        ->assertSee('Pin Ingesteld')
        ->assertDontSee('Gsm Gekoppeld');
});

it('geeft gsm, pincode en passkey in één klik vrij', function () {
    [$tenant, $admin] = tenantWithAdmin();
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    $worker = releasePhonesWorker($tenant, $team, [
        'first_name' => 'Jan',
        'last_name' => 'Peeters',
        'clock_pin_hash' => Hash::make('1234'),
        'field_icon_failed_attempts' => 3,
        'field_icon_locked_at' => now(),
    ]);
    releasePhonesLinkPhone($worker);
    releasePhonesPasskey($worker);

    Livewire::actingAs($admin)
        ->test(ReleasePhones::class)
        ->call('openModal')
        ->call('release', $worker->id)
        ->assertHasNoErrors()
        ->assertSee(__('dashboard.release_phone.released', ['name' => 'Jan Peeters']))
        ->assertDontSee(__('dashboard.release_phone.confirm', ['name' => 'Jan Peeters']));

    $worker->refresh();
    expect($worker->clock_device_id)->toBeNull()
        ->and($worker->hasClockPin())->toBeFalse()
        ->and($worker->field_icon_locked_at)->toBeNull()
        ->and($worker->field_icon_failed_attempts)->toBe(0)
        ->and(WorkerDevice::withoutGlobalScope('tenant')->where('worker_id', $worker->id)->exists())->toBeFalse()
        ->and(WorkerPasskeyCredential::query()->where('worker_id', $worker->id)->exists())->toBeFalse();

    $actions = AuditLog::query()->where('model_id', $worker->id)->pluck('action')->all();
    expect($actions)->toContain('worker.clock_device_cleared', 'worker.clock_pin_cleared', 'worker.passkeys_revoked');
});

it('laat een medewerker alleen uitvoerders van haar vestigingen vrijgeven', function () {
    [$tenant] = tenantWithAdmin();
    $hers = Location::factory()->create(['tenant_id' => $tenant->id]);
    $other = Location::factory()->create(['tenant_id' => $tenant->id]);
    $employee = User::factory()->employee()->create([
        'tenant_id' => $tenant->id,
        'sees_all_locations' => false,
    ]);
    $employee->locations()->attach($hers->id);

    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id, 'clocks_all_locations' => false]);
    $mine = releasePhonesWorker($tenant, $team, ['first_name' => 'Eigen', 'last_name' => 'Vestiging', 'clocks_all_locations' => false]);
    $mine->locations()->sync([$hers->id]);
    releasePhonesLinkPhone($mine);

    $otherTeam = InternalTeam::factory()->create(['tenant_id' => $tenant->id, 'clocks_all_locations' => false]);
    $theirs = releasePhonesWorker($tenant, $otherTeam, ['first_name' => 'Andere', 'last_name' => 'Vestiging', 'clocks_all_locations' => false]);
    $theirs->locations()->sync([$other->id]);
    releasePhonesLinkPhone($theirs);

    Livewire::actingAs($employee)
        ->test(ReleasePhones::class)
        ->call('openModal')
        ->assertSee('Eigen Vestiging')
        ->assertDontSee('Andere Vestiging')
        ->call('release', $theirs->id)
        ->assertForbidden();

    expect($theirs->refresh()->clock_device_id)->not->toBeNull();

    Livewire::actingAs($employee)
        ->test(ReleasePhones::class)
        ->call('openModal')
        ->call('release', $mine->id)
        ->assertHasNoErrors();

    expect($mine->refresh()->clock_device_id)->toBeNull();
});

it('weigert vrijgeven voor een andere organisatie', function () {
    [$tenant] = tenantWithAdmin();
    $otherTenant = Tenant::factory()->create();
    $team = InternalTeam::factory()->create(['tenant_id' => $otherTenant->id]);
    $worker = releasePhonesWorker($otherTenant, $team);
    releasePhonesLinkPhone($worker);

    expect(fn () => app(ReleaseWorkerPhoneAction::class)->handle($worker, (int) $tenant->id))
        ->toThrow(InvalidArgumentException::class, 'tenant_mismatch');

    expect($worker->refresh()->clock_device_id)->not->toBeNull();
});

it('toont op het portaal boven "Kies een pincode" wie de gsm vrijgaf en wanneer', function () {
    [$tenant, $admin] = releasePhonesTimeTenant();
    $admin->update(['name' => 'Sofie Janssens']);
    $tenant->update([
        'time_require_worker_pin' => true,
        'time_gps_on_clock' => false,
        'time_gps_visits' => false,
    ]);
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    $worker = releasePhonesWorker($tenant, $team, [
        'first_name' => 'Piet',
        'last_name' => 'Peters',
        'clock_pin_hash' => Hash::make('1234'),
    ]);
    releasePhonesLinkPhone($worker);
    ClockPoint::factory()->create(['tenant_id' => $tenant->id, 'qr_token' => 'release-notice-clock']);

    $this->travelTo(now()->setTimezone(config('app.timezone'))->setTime(9, 15));
    app(ReleaseWorkerPhoneAction::class)->handle($worker, (int) $tenant->id, (int) $admin->id);
    $notice = __('portal.worker.phone_released', [
        'name' => 'Sofie Janssens',
        'date' => now()->timezone(config('app.timezone'))->format('d/m/Y'),
        'time' => '09:15',
    ]);
    $this->travel(5)->minutes();

    Livewire::test(TimePortal::class, ['token' => 'release-notice-clock'])
        ->set('first_name', 'Piet')
        ->set('last_name', 'Peters')
        ->call('identifyWorker')
        ->assertSee($notice)
        ->assertSeeHtmlInOrder(['data-wp-signin="phone-released"', 'data-wp-signin="pin-setup"'])
        ->set('pin_code', '4321')
        ->set('pin_code_confirm', '4321')
        ->call('completePinSetup')
        ->assertDontSee($notice);

    expect(app(\App\Actions\Portal\FindWorkerPhoneReleaseNoticeAction::class)->handle($worker->fresh()))->toBeNull();
});

it('toont geen vrijgavemelding zonder vrijgave door een gebruiker', function () {
    [$tenant] = releasePhonesTimeTenant();
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    $worker = releasePhonesWorker($tenant, $team);
    releasePhonesLinkPhone($worker);

    // Vrijgave zonder gebruiker (zoals door een teamleader op het portaal).
    app(\App\Actions\Time\ClearWorkerClockDeviceAction::class)->handle($worker, (int) $tenant->id);

    expect(app(\App\Actions\Portal\FindWorkerPhoneReleaseNoticeAction::class)->handle($worker->fresh()))->toBeNull();
});

it('toont geen vrijgavemelding van meer dan 30 dagen geleden', function () {
    [$tenant, $admin] = releasePhonesTimeTenant();
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    $worker = releasePhonesWorker($tenant, $team);
    releasePhonesLinkPhone($worker);

    app(ReleaseWorkerPhoneAction::class)->handle($worker, (int) $tenant->id, (int) $admin->id);

    expect(app(\App\Actions\Portal\FindWorkerPhoneReleaseNoticeAction::class)->handle($worker->fresh()))->not->toBeNull()
        ->and(app(\App\Actions\Portal\FindWorkerPhoneReleaseNoticeAction::class)->handle($worker->fresh(), now()->addDays(31)))->toBeNull();
});
