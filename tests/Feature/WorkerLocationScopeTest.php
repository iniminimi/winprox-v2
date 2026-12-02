<?php

use App\Actions\Team\CreateWorkerAction;
use App\Actions\Team\UpdateWorkerAction;
use App\Actions\Time\ListClockDisplayWorkersAction;
use App\Actions\Workers\ImportWorkersAction;
use App\Data\Workers\ImportWorkersData;
use App\Livewire\Pages\Team;
use App\Models\AuditLog;
use App\Models\ClockPoint;
use App\Models\InternalTeam;
use App\Models\Location;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Worker;
use App\Support\Tenancy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

afterEach(fn () => Tenancy::forget());

/**
 * @return array{0: Tenant, 1: Location, 2: Location, 3: InternalTeam, 4: User, 5: User}
 */
function scopeTenant(): array
{
    $tenant = Tenant::factory()->create();
    Tenancy::actAs($tenant->id);
    $a = Location::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Vestiging A']);
    $b = Location::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Vestiging B']);
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Ploeg']);
    $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id]);
    $employee = User::factory()->employee()->create(['tenant_id' => $tenant->id]);
    $employee->locations()->sync([$a->id]);

    return [$tenant, $a, $b, $team, $admin, $employee];
}

function scopeWorker(Tenant $tenant, InternalTeam $team, string $name, bool $everywhere, array $locationIds = []): Worker
{
    $worker = Worker::factory()->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $team->id,
        'first_name' => $name,
        'last_name' => 'Test',
        'clocks_all_locations' => $everywhere,
    ]);
    $worker->locations()->sync($locationIds);

    return $worker->fresh();
}

function scopeCsv(array $rows): string
{
    $path = tempnam(sys_get_temp_dir(), 'scope_workers_').'.csv';
    $handle = fopen($path, 'w');
    foreach ($rows as $row) {
        fputcsv($handle, $row);
    }
    fclose($handle);

    return $path;
}

it('toont een medewerker van A de uitvoerders van A en wie overal inklokt, niet die van B', function () {
    [$tenant, $a, $b, $team, $admin, $employee] = scopeTenant();
    $atA = scopeWorker($tenant, $team, 'Anna', false, [$a->id]);
    $atB = scopeWorker($tenant, $team, 'Bert', false, [$b->id]);
    $everywhere = scopeWorker($tenant, $team, 'Olga', true);

    $visible = Worker::query()->visibleTo($employee)->pluck('id')->all();

    expect($visible)->toContain($atA->id, $everywhere->id)
        ->not->toContain($atB->id)
        ->and($atA->isVisibleTo($employee))->toBeTrue()
        ->and($everywhere->isVisibleTo($employee))->toBeTrue()
        ->and($atB->isVisibleTo($employee))->toBeFalse()
        ->and(Gate::forUser($employee)->allows('view', $atB))->toBeFalse()
        ->and(Worker::query()->visibleTo($admin)->count())->toBe(3);

    $floaterTeam = InternalTeam::factory()->create(['tenant_id' => $tenant->id, 'clocks_all_locations' => true]);
    $teamFloater = scopeWorker($tenant, $floaterTeam, 'Ivo', false, [$b->id]);
    expect($teamFloater->isVisibleTo($employee))->toBeTrue()
        ->and(Worker::query()->visibleTo($employee)->pluck('id')->all())->toContain($teamFloater->id);
});

it('laat inklokken volgens vlag en koppeling, zowel in canClockAt als op het Clock Point', function () {
    [$tenant, $a, $b, $team] = scopeTenant();
    $atA = scopeWorker($tenant, $team, 'Anna', false, [$a->id]);
    $everywhere = scopeWorker($tenant, $team, 'Olga', true);
    $nowhere = scopeWorker($tenant, $team, 'Nina', false);

    expect($atA->canClockAt($a->id))->toBeTrue()
        ->and($atA->canClockAt($b->id))->toBeFalse()
        ->and($everywhere->canClockAt($b->id))->toBeTrue()
        ->and($nowhere->canClockAt($a->id))->toBeFalse()
        // Punt zonder vestiging: iedereen.
        ->and($nowhere->canClockAt(null))->toBeTrue();

    $pointB = ClockPoint::factory()->create(['tenant_id' => $tenant->id, 'location_id' => $b->id]);
    $pointFree = ClockPoint::factory()->create(['tenant_id' => $tenant->id, 'location_id' => null]);
    $scoped = app(ListClockDisplayWorkersAction::class);

    expect($scoped->scopedQuery($pointB)->pluck('id')->all())->toEqualCanonicalizing([$everywhere->id])
        ->and($scoped->scopedQuery($pointFree)->pluck('id')->all())
        ->toEqualCanonicalizing([$atA->id, $everywhere->id, $nowhere->id]);
});

it('geeft bestaande uitvoerders zonder vestiging de overal-vlag bij de migratie', function () {
    [$tenant, $a, $b, $team] = scopeTenant();
    $migration = require base_path('database/migrations/2026_12_02_220000_add_clocks_all_locations_to_workers.php');
    $migration->down();

    $linked = DB::table('workers')->insertGetId([
        'tenant_id' => $tenant->id, 'internal_team_id' => $team->id,
        'first_name' => 'Gekoppeld', 'last_name' => 'X', 'is_active' => true,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $free = DB::table('workers')->insertGetId([
        'tenant_id' => $tenant->id, 'internal_team_id' => $team->id,
        'first_name' => 'Vrij', 'last_name' => 'X', 'is_active' => true,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('location_worker')->insert([
        'location_id' => $a->id, 'worker_id' => $linked, 'created_at' => now(), 'updated_at' => now(),
    ]);

    $migration->up();

    expect((bool) DB::table('workers')->where('id', $linked)->value('clocks_all_locations'))->toBeFalse()
        ->and((bool) DB::table('workers')->where('id', $free)->value('clocks_all_locations'))->toBeTrue()
        ->and(Worker::find($free)->canClockAt($b->id))->toBeTrue()
        ->and(Worker::find($linked)->canClockAt($b->id))->toBeFalse();
});

it('kiest bij aanmaken standaard de vestigingen van een beperkte medewerker en anders overal', function () {
    [$tenant, $a, $b, $team, $admin, $employee] = scopeTenant();

    $byEmployee = app(CreateWorkerAction::class)->handle($team, ['first_name' => 'Eva', 'last_name' => 'Test'], $employee->id);
    $byAdmin = app(CreateWorkerAction::class)->handle($team, ['first_name' => 'Adam', 'last_name' => 'Test'], $admin->id);

    expect($byEmployee->clocks_all_locations)->toBeFalse()
        ->and($byEmployee->assignedLocationIds())->toBe([$a->id])
        ->and($byEmployee->isVisibleTo($employee))->toBeTrue()
        ->and($byAdmin->clocks_all_locations)->toBeTrue()
        ->and($byAdmin->assignedLocationIds())->toBe([]);

    Livewire::actingAs($employee)
        ->test(Team::class)
        ->call('openAddWorker', $team->id)
        ->assertSet('workerClocksAllLocations', false)
        ->assertSet('selectedWorkerLocationIds', [$a->id])
        ->assertSee(__('team.workers.modal.locations_all_admin_only'));

    Livewire::actingAs($admin)
        ->test(Team::class)
        ->call('openAddWorker', $team->id)
        ->assertSet('workerClocksAllLocations', true)
        ->assertSet('selectedWorkerLocationIds', [])
        ->assertSee(__('team.workers.modal.locations_summary_all'));
});

it('maakt een uitvoerder van een beperkte medewerker die hij daarna nog ziet', function () {
    [$tenant, $a, $b, $team, $admin, $employee] = scopeTenant();

    Livewire::actingAs($employee)
        ->test(Team::class)
        ->call('openAddWorker', $team->id)
        ->set('workerFirstName', 'Nieuw')
        ->set('workerLastName', 'Persoon')
        ->set('workerClocksAllLocations', true)
        ->call('saveWorker')
        ->assertHasNoErrors();

    $worker = Worker::query()->where('first_name', 'Nieuw')->firstOrFail();

    expect($worker->clocks_all_locations)->toBeFalse()
        ->and($worker->assignedLocationIds())->toBe([$a->id])
        ->and($worker->isVisibleTo($employee))->toBeTrue();
});

it('laat een beperkte medewerker de vlag niet wijzigen en geen vestiging B wegnemen', function () {
    [$tenant, $a, $b, $team, $admin, $employee] = scopeTenant();
    $both = scopeWorker($tenant, $team, 'Beide', false, [$a->id, $b->id]);
    $everywhere = scopeWorker($tenant, $team, 'Olga', true);

    $updated = app(UpdateWorkerAction::class)->handle($both, [
        'first_name' => 'Beide', 'last_name' => 'Test',
        'clocks_all_locations' => true,
        'location_ids' => [],
    ], $employee->id);

    expect($updated->clocks_all_locations)->toBeFalse()
        ->and($updated->assignedLocationIds())->toBe([$b->id]);

    $stillEverywhere = app(UpdateWorkerAction::class)->handle($everywhere, [
        'first_name' => 'Olga', 'last_name' => 'Test',
        'clocks_all_locations' => false,
        'location_ids' => [$a->id],
    ], $employee->id);

    expect($stillEverywhere->clocks_all_locations)->toBeTrue()
        ->and($stillEverywhere->assignedLocationIds())->toBe([]);

    $byAdmin = app(UpdateWorkerAction::class)->handle($both->fresh(), [
        'first_name' => 'Beide', 'last_name' => 'Test',
        'clocks_all_locations' => true,
    ], $admin->id);

    expect($byAdmin->clocks_all_locations)->toBeTrue()
        ->and($byAdmin->assignedLocationIds())->toBe([])
        ->and(AuditLog::query()->where('action', 'worker.location_scope_updated')->where('model_id', $both->id)->exists())->toBeTrue();
});

it('vraagt minstens één vestiging als overal uit staat, behalve zonder vestigingen', function () {
    [$tenant, $a, $b, $team, $admin] = scopeTenant();

    expect(fn () => app(CreateWorkerAction::class)->handle($team, [
        'first_name' => 'Leeg', 'last_name' => 'Test',
        'clocks_all_locations' => false,
        'location_ids' => [],
    ], $admin->id))->toThrow(ValidationException::class);
    expect(Worker::query()->where('first_name', 'Leeg')->exists())->toBeFalse();

    $bare = Tenant::factory()->create();
    Tenancy::actAs($bare->id);
    $bareTeam = InternalTeam::factory()->create(['tenant_id' => $bare->id]);
    $bareAdmin = User::factory()->admin()->create(['tenant_id' => $bare->id]);
    $worker = app(CreateWorkerAction::class)->handle($bareTeam, [
        'first_name' => 'Zonder', 'last_name' => 'Vestiging',
        'clocks_all_locations' => false,
        'location_ids' => [],
    ], $bareAdmin->id);

    expect($worker->clocks_all_locations)->toBeTrue();
});

it('geeft bij import zonder vestigingskolom de standaard van de gebruiker', function () {
    [$tenant, $a, $b, $team, $admin, $employee] = scopeTenant();

    $byEmployee = app(ImportWorkersAction::class)->handle(new ImportWorkersData(
        filePath: scopeCsv([['team_name', 'first_name', 'last_name'], ['Ploeg', 'Imp', 'Medewerker']]),
        originalName: 'workers.csv',
    ), $tenant->id, $employee->id);
    $byAdmin = app(ImportWorkersAction::class)->handle(new ImportWorkersData(
        filePath: scopeCsv([['team_name', 'first_name', 'last_name'], ['Ploeg', 'Imp', 'Beheerder']]),
        originalName: 'workers.csv',
    ), $tenant->id, $admin->id);

    expect($byEmployee['success'])->toBeTrue()
        ->and($byAdmin['success'])->toBeTrue();

    $fromEmployee = Worker::query()->where('last_name', 'Medewerker')->firstOrFail();
    $fromAdmin = Worker::query()->where('last_name', 'Beheerder')->firstOrFail();

    expect($fromEmployee->clocks_all_locations)->toBeFalse()
        ->and($fromEmployee->assignedLocationIds())->toBe([$a->id])
        ->and($fromAdmin->clocks_all_locations)->toBeTrue()
        ->and($fromAdmin->assignedLocationIds())->toBe([]);

    $outside = app(ImportWorkersAction::class)->handle(new ImportWorkersData(
        filePath: scopeCsv([['team_name', 'first_name', 'last_name', 'location_names'], ['Ploeg', 'Imp', 'Buiten', 'Vestiging B']]),
        originalName: 'workers.csv',
    ), $tenant->id, $employee->id);

    expect($outside['success'])->toBeFalse();
});
