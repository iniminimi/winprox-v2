<?php

declare(strict_types=1);

use App\Actions\Time\SetWorkerClockPinAction;
use App\Actions\Workers\UnlockWorkerAction;
use App\Livewire\Dashboard;
use App\Livewire\Pages\Team as TeamPage;
use App\Livewire\Public\TimePortal;
use App\Livewire\Public\UnitPortal;
use App\Livewire\UnlockWorkers;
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
use App\Support\Portal\WorkerDeviceSession;
use App\Support\Portal\WorkerIconGuard;
use App\Support\Portal\WorkerVerification;
use App\Support\Tenancy;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

afterEach(fn () => Tenancy::forget());

function unlockWorkersLocked(Tenant $tenant, InternalTeam $team, array $attributes = []): Worker
{
    return Worker::factory()->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $team->id,
        'field_icon_failed_attempts' => 2,
        'field_icon_locked_at' => now(),
        ...$attributes,
    ]);
}

/** Zelfde opzet als ReleasePhonesTest: zonder data toont het beginscherm de onboarding. */
function unlockWorkersDashboardTenant(): array
{
    [$tenant, $admin] = tenantWithAdmin();
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    Category::factory()->create(['tenant_id' => $tenant->id]);
    $location = Location::factory()->create(['tenant_id' => $tenant->id]);
    Unit::factory()->create(['tenant_id' => $tenant->id, 'location_id' => $location->id]);
    ClockPoint::factory()->create(['tenant_id' => $tenant->id, 'location_id' => $location->id]);

    return [$tenant, $admin, $team];
}

it('ontgrendelt in icoonmodus en wist het icoon, de toestelkoppeling gaat mee', function () {
    [$tenant, $admin] = tenantWithAdmin();
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    $worker = unlockWorkersLocked($tenant, $team, [
        'field_icon_slug' => 'heart',
        'clock_pin_hash' => Hash::make('1234'),
    ]);
    $device = WorkerDevice::factory()->create(['tenant_id' => $tenant->id, 'worker_id' => $worker->id]);
    $worker->forceFill(['clock_device_id' => $device->id])->save();

    $fresh = app(UnlockWorkerAction::class)->handle($worker, (int) $tenant->id, (int) $admin->id);

    expect($fresh->field_icon_locked_at)->toBeNull()
        ->and($fresh->field_icon_failed_attempts)->toBe(0)
        ->and($fresh->field_icon_slug)->toBeNull()
        ->and($fresh->clock_device_id)->toBeNull()
        ->and($fresh->devices()->count())->toBe(0)
        // Klokscherm-pincode in icoonmodus blijft.
        ->and($fresh->hasClockPin())->toBeTrue();

    $log = AuditLog::query()->where('action', 'worker.unlocked')->where('model_id', $worker->id)->first();
    expect($log)->not->toBeNull()
        ->and((int) $log->user_id)->toBe((int) $admin->id)
        ->and($log->payload['reset'] ?? null)->toBe('icon');
});

it('ontgrendelt in pincodemodus en wist de pincode, de gsm blijft gekoppeld', function () {
    [$tenant, $admin] = tenantWithAdmin();
    $tenant->update(['has_time_module' => true, 'time_require_worker_pin' => true]);
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    $worker = unlockWorkersLocked($tenant, $team, ['clock_pin_hash' => Hash::make('1234')]);
    $device = WorkerDevice::factory()->create(['tenant_id' => $tenant->id, 'worker_id' => $worker->id]);
    $worker->forceFill(['clock_device_id' => $device->id])->save();

    $fresh = app(UnlockWorkerAction::class)->handle($worker, (int) $tenant->id, (int) $admin->id);

    expect($fresh->field_icon_locked_at)->toBeNull()
        ->and($fresh->hasClockPin())->toBeFalse()
        ->and((int) $fresh->clock_device_id)->toBe((int) $device->id);

    expect(AuditLog::query()->where('action', 'worker.unlocked')->where('model_id', $worker->id)->first()?->payload['reset'] ?? null)->toBe('pin');
});

it('weigert ontgrendelen voor een andere organisatie', function () {
    [$tenant] = tenantWithAdmin();
    $other = Tenant::factory()->create();
    $team = InternalTeam::factory()->create(['tenant_id' => $other->id]);
    $worker = unlockWorkersLocked($other, $team);

    expect(fn () => app(UnlockWorkerAction::class)->handle($worker, (int) $tenant->id))
        ->toThrow(InvalidArgumentException::class, 'tenant_mismatch');

    expect($worker->refresh()->field_icon_locked_at)->not->toBeNull();
});

it('toont in Bewerken één knop Ontgrendelen bij blokkade of een pincode, in plaats van Pincode resetten', function () {
    [$tenant, $admin] = tenantWithAdmin();
    $tenant->update(['has_time_module' => true, 'time_require_worker_pin' => true]);
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    $locked = unlockWorkersLocked($tenant, $team, ['first_name' => 'Zuhra']);
    $forgot = Worker::factory()->create(['tenant_id' => $tenant->id, 'internal_team_id' => $team->id, 'clock_pin_hash' => Hash::make('1234')]);
    $nothing = Worker::factory()->create(['tenant_id' => $tenant->id, 'internal_team_id' => $team->id]);

    Livewire::actingAs($admin)
        ->test(TeamPage::class)
        ->call('openEditWorker', $nothing->id)
        ->assertDontSeeHtml('wire:click="unlockWorker(')
        ->call('cancelWorkerModal')
        ->call('openEditWorker', $forgot->id)
        ->assertSeeHtml('wire:click="unlockWorker('.$forgot->id.')"')
        ->assertDontSeeHtml('wire:click="clearWorkerClockPin(')
        ->call('cancelWorkerModal')
        ->call('openEditWorker', $locked->id)
        ->assertSeeHtml('wire:click="unlockWorker('.$locked->id.')"')
        ->assertSee(__('team.workers.modal.confirm_unlock_pin', ['name' => 'Zuhra']))
        ->call('unlockWorker', $locked->id)
        ->assertHasNoErrors();

    expect($locked->refresh()->field_icon_locked_at)->toBeNull();
});

it('toont geen tegel zonder geblokkeerde uitvoerders', function () {
    [$tenant, $admin, $team] = unlockWorkersDashboardTenant();
    Worker::factory()->create(['tenant_id' => $tenant->id, 'internal_team_id' => $team->id]);

    Livewire::actingAs($admin)
        ->test(Dashboard::class)
        ->assertDontSeeHtml('data-wp-unlock-workers-tile');
});

it('toont bij één geblokkeerde uitvoerder de voornaam en ontgrendelt in één klik', function () {
    [$tenant, $admin, $team] = unlockWorkersDashboardTenant();
    $worker = unlockWorkersLocked($tenant, $team, ['first_name' => 'Zuhra', 'last_name' => 'Amrani']);

    Livewire::actingAs($admin)
        ->test(Dashboard::class)
        ->assertSeeHtml('data-wp-unlock-workers-tile')
        ->assertSee(__('dashboard.unlock_workers.tile_one', ['name' => 'Zuhra']))
        ->assertSeeHtml('wire:click="unlockLockedWorker('.$worker->id.')"')
        ->call('unlockLockedWorker', $worker->id)
        ->assertDontSeeHtml('data-wp-unlock-workers-tile');

    expect($worker->refresh()->field_icon_locked_at)->toBeNull();
});

it('toont bij meerdere geblokkeerde uitvoerders een lijst met per persoon een knop', function () {
    [$tenant, $admin, $team] = unlockWorkersDashboardTenant();
    $first = unlockWorkersLocked($tenant, $team, ['first_name' => 'Zuhra', 'last_name' => 'Amrani']);
    unlockWorkersLocked($tenant, $team, ['first_name' => 'Piet', 'last_name' => 'Peters']);
    Worker::factory()->create(['tenant_id' => $tenant->id, 'internal_team_id' => $team->id, 'first_name' => 'Vrij', 'last_name' => 'Persoon']);

    Livewire::actingAs($admin)
        ->test(Dashboard::class)
        ->assertSee(__('dashboard.unlock_workers.tile_many', ['count' => 2]))
        ->call('openUnlockWorkers')
        ->assertDispatched('open-unlock-workers');

    Livewire::actingAs($admin)
        ->test(UnlockWorkers::class)
        ->call('openModal')
        ->assertSee('Zuhra Amrani')
        ->assertSee('Piet Peters')
        ->assertDontSee('Vrij Persoon')
        ->call('unlock', $first->id)
        ->assertHasNoErrors()
        ->assertDispatched('workers-unlocked')
        ->assertSee(__('dashboard.unlock_workers.unlocked', ['name' => 'Zuhra Amrani']));

    expect($first->refresh()->field_icon_locked_at)->toBeNull();

    Livewire::actingAs($admin)
        ->test(Dashboard::class)
        ->assertSee(__('dashboard.unlock_workers.tile_one', ['name' => 'Piet']));
});

it('laat een medewerker alleen geblokkeerde uitvoerders van haar vestigingen ontgrendelen', function () {
    [$tenant] = tenantWithAdmin();
    $hers = Location::factory()->create(['tenant_id' => $tenant->id]);
    $other = Location::factory()->create(['tenant_id' => $tenant->id]);
    $employee = User::factory()->employee()->create([
        'tenant_id' => $tenant->id,
        'sees_all_locations' => false,
    ]);
    $employee->locations()->attach($hers->id);

    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id, 'clocks_all_locations' => false]);
    $mine = unlockWorkersLocked($tenant, $team, ['first_name' => 'Eigen', 'last_name' => 'Vestiging', 'clocks_all_locations' => false]);
    $mine->locations()->sync([$hers->id]);

    $otherTeam = InternalTeam::factory()->create(['tenant_id' => $tenant->id, 'clocks_all_locations' => false]);
    $theirs = unlockWorkersLocked($tenant, $otherTeam, ['first_name' => 'Andere', 'last_name' => 'Vestiging', 'clocks_all_locations' => false]);
    $theirs->locations()->sync([$other->id]);

    Livewire::actingAs($employee)
        ->test(UnlockWorkers::class)
        ->call('openModal')
        ->assertSee('Eigen Vestiging')
        ->assertDontSee('Andere Vestiging')
        ->call('unlock', $theirs->id)
        ->assertForbidden();

    Livewire::actingAs($employee)
        ->test(Dashboard::class)
        ->call('unlockLockedWorker', $theirs->id)
        ->assertForbidden();

    expect($theirs->refresh()->field_icon_locked_at)->not->toBeNull();

    Livewire::actingAs($employee)
        ->test(UnlockWorkers::class)
        ->call('openModal')
        ->call('unlock', $mine->id)
        ->assertHasNoErrors();

    expect($mine->refresh()->field_icon_locked_at)->toBeNull();
});

it('verbergt het ontgrendelen voor een superuser zonder organisatie', function () {
    $tenant = Tenant::factory()->create();
    Tenancy::actAs($tenant->id);
    $superuser = User::factory()->superuser()->create();

    expect($superuser->can('unlockAny', Worker::class))->toBeFalse();
});

it('laat een teamleader een geblokkeerde collega ontgrendelen, die kiest een nieuw icoon', function () {
    $tenant = Tenant::factory()->create();
    Tenancy::actAs($tenant->id);
    $location = Location::factory()->create(['tenant_id' => $tenant->id, 'is_active' => true]);
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id, 'is_active' => true]);
    $category = Category::factory()->create(['tenant_id' => $tenant->id]);
    $category->teams()->sync([$team->id]);
    Unit::factory()->withQrToken('unit-tl-unlock')->create([
        'tenant_id' => $tenant->id,
        'location_id' => $location->id,
        'category_id' => $category->id,
        'is_active' => true,
    ]);

    $teamleader = Worker::factory()->withIcon('crown')->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $team->id,
        'is_teamleader' => true,
    ]);
    $locked = unlockWorkersLocked($tenant, $team, ['field_icon_slug' => 'heart', 'first_name' => 'Zuhra', 'last_name' => 'Amrani']);

    WorkerVerification::markVerified($team, $teamleader);

    Livewire::test(UnitPortal::class, ['token' => 'unit-tl-unlock'])
        ->call('toggleReleasePanel')
        ->assertSee(__('portal.teamleader.unlock_submit'))
        ->set('release_teamleader_icon_slug', 'heart')
        ->set('release_worker_id', $locked->id)
        ->call('unlockColleague')
        ->assertHasErrors('release_teamleader_icon_slug')
        ->set('release_teamleader_icon_slug', 'crown')
        ->call('unlockColleague')
        ->assertHasNoErrors();

    $locked->refresh();
    expect($locked->field_icon_locked_at)->toBeNull()
        ->and($locked->field_icon_slug)->toBeNull();

    expect(AuditLog::query()->where('action', 'worker.unlocked')->where('model_id', $locked->id)->exists())->toBeTrue();
});

it('weigert dat een teamleader iemand van een ander team ontgrendelt', function () {
    $tenant = Tenant::factory()->create();
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    $otherTeam = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    $teamleader = Worker::factory()->create(['tenant_id' => $tenant->id, 'internal_team_id' => $team->id, 'is_teamleader' => true]);
    $stranger = unlockWorkersLocked($tenant, $otherTeam);

    expect(fn () => app(\App\Actions\Portal\TeamleaderUnlockWorkerAction::class)->handle($team, $teamleader, $stranger))
        ->toThrow(InvalidArgumentException::class, 'wrong_team');

    expect($stranger->refresh()->field_icon_locked_at)->not->toBeNull();
});

it('laat een teamleader in pincodemodus ontgrendelen: blokkade weg en pincode gewist, ook zonder blokkade', function () {
    $tenant = Tenant::factory()->create([
        'has_time_module' => true,
        'time_require_worker_pin' => true,
        'time_gps_on_clock' => false,
        'time_gps_visits' => false,
    ]);
    Tenancy::actAs($tenant->id);
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    $clockPoint = ClockPoint::factory()->create(['tenant_id' => $tenant->id]);
    $leader = Worker::factory()->claimable()->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $team->id,
        'first_name' => 'Lea',
        'last_name' => 'Leider',
        'is_teamleader' => true,
    ]);
    app(SetWorkerClockPinAction::class)->handle($leader, '2580', (int) $tenant->id);
    $locked = unlockWorkersLocked($tenant, $team, ['first_name' => 'Zuhra', 'last_name' => 'Amrani', 'clock_pin_hash' => Hash::make('1111')]);
    $forgot = Worker::factory()->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $team->id,
        'first_name' => 'Piet',
        'last_name' => 'Peters',
        'clock_pin_hash' => Hash::make('2222'),
    ]);

    $portal = Livewire::test(TimePortal::class, ['token' => $clockPoint->qr_token])
        ->set('first_name', 'Lea')
        ->set('last_name', 'Leider')
        ->call('identifyWorker')
        ->set('pin_code', '2580')
        ->call('signInWithPin')
        ->call('openTeamleader')
        ->call('toggleReleasePanel')
        ->assertSee(__('portal.teamleader.confirm_own_pin'), false)
        ->assertSee('Zuhra Amrani')
        ->assertSee('Piet Peters')
        ->assertDontSee('Lea Leider')
        ->assertSee(__('portal.teamleader.locked_badge'))
        ->set('release_worker_id', $locked->id)
        ->set('release_teamleader_pin', '0000')
        ->call('unlockColleague')
        ->assertHasErrors(['release_teamleader_pin'])
        ->set('release_teamleader_pin', '2580')
        ->call('unlockColleague')
        ->assertHasNoErrors();

    $locked->refresh();
    expect($locked->field_icon_locked_at)->toBeNull()
        ->and($locked->hasClockPin())->toBeFalse();

    // Pincode vergeten zonder blokkade: zelfde knop.
    $portal
        ->call('toggleReleasePanel')
        ->set('release_worker_id', $forgot->id)
        ->set('release_teamleader_pin', '2580')
        ->call('unlockColleague')
        ->assertHasNoErrors();

    expect($forgot->refresh()->hasClockPin())->toBeFalse()
        ->and(AuditLog::query()->where('action', 'worker.unlocked')->where('model_id', $forgot->id)->exists())->toBeTrue();
});

it('heft ook de blokkade van het lopende QR-bezoek op na ontgrendelen', function () {
    $tenant = Tenant::factory()->create();
    Tenancy::actAs($tenant->id);
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    $worker = Worker::factory()->withIcon('heart')->create(['tenant_id' => $tenant->id, 'internal_team_id' => $team->id]);
    WorkerDeviceSession::bindRememberedWorker($team, $worker);

    WorkerIconGuard::recordFailedAttempt($team);
    WorkerIconGuard::recordFailedAttempt($team);
    expect(WorkerIconGuard::isBlocked($team))->toBeTrue()
        ->and($worker->refresh()->field_icon_locked_at)->not->toBeNull();

    app(UnlockWorkerAction::class)->handle($worker, (int) $tenant->id);

    expect(WorkerIconGuard::isBlocked($team))->toBeFalse()
        ->and(WorkerIconGuard::remainingAttempts($team))->toBe(WorkerIconGuard::MAX_FAILED_ATTEMPTS);
});

it('geeft standaard na 5 minuten vanzelf vrij en schrijft een auditregel', function () {
    [$tenant] = tenantWithAdmin();
    expect($tenant->fresh()->workerLockoutRelease())->toBe(\App\Enums\WorkerLockoutRelease::FiveMinutes);
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    $recent = unlockWorkersLocked($tenant, $team, ['field_icon_locked_at' => now()->subMinutes(4), 'field_icon_slug' => 'heart']);
    $old = unlockWorkersLocked($tenant, $team, ['field_icon_locked_at' => now()->subMinutes(6), 'field_icon_slug' => 'heart']);

    $this->artisan('winprox:workers-release-expired-lockouts')->assertSuccessful();

    expect($recent->refresh()->field_icon_locked_at)->not->toBeNull()
        ->and($old->refresh()->field_icon_locked_at)->toBeNull()
        ->and($old->field_icon_failed_attempts)->toBe(0)
        ->and($old->field_icon_slug)->toBe('heart')
        ->and(AuditLog::query()->where('action', 'worker.lockout_expired')->where('model_id', $old->id)->exists())->toBeTrue();
});

it('geeft niet vanzelf vrij als de organisatie Nooit kiest', function () {
    [$tenant] = tenantWithAdmin();
    $tenant->update(['worker_lockout_release_minutes' => 0]);
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    $worker = unlockWorkersLocked($tenant, $team, ['field_icon_locked_at' => now()->subDay()]);

    app(\App\Actions\Workers\ReleaseExpiredWorkerLockoutsAction::class)->handle();

    expect($worker->refresh()->field_icon_locked_at)->not->toBeNull();
});

it('volgt de ingestelde tijd per organisatie', function () {
    [$tenant] = tenantWithAdmin();
    $tenant->update(['worker_lockout_release_minutes' => 15]);
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    $worker = unlockWorkersLocked($tenant, $team, ['field_icon_locked_at' => now()->subMinutes(10)]);

    app(\App\Actions\Workers\ReleaseExpiredWorkerLockoutsAction::class)->handle();
    expect($worker->refresh()->field_icon_locked_at)->not->toBeNull();

    app(\App\Actions\Workers\ReleaseExpiredWorkerLockoutsAction::class)->handle(now()->addMinutes(6));
    expect($worker->refresh()->field_icon_locked_at)->toBeNull();
});

it('laat een geblokkeerde uitvoerder na de wachttijd opnieuw proberen, met icoon en pincode gelijk', function () {
    $tenant = Tenant::factory()->create();
    Tenancy::actAs($tenant->id);
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    $worker = Worker::factory()->withIcon('heart')->create(['tenant_id' => $tenant->id, 'internal_team_id' => $team->id]);
    WorkerDeviceSession::bindRememberedWorker($team, $worker);

    WorkerIconGuard::recordFailedAttempt($team);
    WorkerIconGuard::recordFailedAttempt($team);
    expect(WorkerIconGuard::isBlocked($team))->toBeTrue();

    $this->travel(4)->minutes();
    expect(WorkerIconGuard::isBlocked($team))->toBeTrue();

    $this->travel(2)->minutes();
    expect(WorkerIconGuard::isBlocked($team))->toBeFalse()
        ->and(WorkerIconGuard::remainingAttempts($team))->toBe(WorkerIconGuard::MAX_FAILED_ATTEMPTS)
        ->and($worker->refresh()->field_icon_locked_at)->toBeNull();

    // Na vrijgave opnieuw 2 kansen: één foute poging blokkeert nog niet.
    WorkerIconGuard::recordFailedAttempt($team);
    expect(WorkerIconGuard::isBlocked($team))->toBeFalse();
});

it('laat ook een onbekend toestel na de wachttijd opnieuw proberen', function () {
    $tenant = Tenant::factory()->create();
    Tenancy::actAs($tenant->id);
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);

    WorkerIconGuard::recordFailedAttempt($team);
    WorkerIconGuard::recordFailedAttempt($team);
    expect(WorkerIconGuard::isBlocked($team))->toBeTrue();

    $this->travel(6)->minutes();
    expect(WorkerIconGuard::isBlocked($team))->toBeFalse();
});

it('bewaart de wachttijd via de instellingen', function () {
    $tenant = Tenant::factory()->create(['has_time_module' => true]);
    Tenancy::actAs($tenant->id);
    $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id]);

    Livewire::actingAs($admin)
        ->test(\App\Livewire\Pages\Settings::class)
        ->assertSet('timeWorkerLockoutRelease', '5')
        ->assertSee(__('settings.time_clock.lockout_release'))
        ->set('timeWorkerLockoutRelease', '60')
        ->call('saveTimeClockSecurity')
        ->assertHasNoErrors();

    expect($tenant->fresh()->workerLockoutRelease())->toBe(\App\Enums\WorkerLockoutRelease::OneHour);

    Livewire::actingAs($admin)
        ->test(\App\Livewire\Pages\Settings::class)
        ->set('timeWorkerLockoutRelease', '7')
        ->call('saveTimeClockSecurity')
        ->assertHasErrors('worker_lockout_release_minutes');
});
