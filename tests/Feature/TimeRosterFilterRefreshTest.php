<?php

declare(strict_types=1);

use App\Livewire\Time\RosterIndex;
use App\Models\InternalTeam;
use App\Models\Location;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Worker;
use App\Support\Tenancy;
use Livewire\Livewire;

afterEach(fn () => Tenancy::forget());

function filterRefreshTenant(): array
{
    $tenant = Tenant::factory()->create(['has_time_module' => true]);
    Tenancy::actAs($tenant->id);
    $admin = User::factory()->create([
        'tenant_id' => $tenant->id,
        'role' => User::ROLE_ADMIN,
    ]);
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    Worker::factory()->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $team->id,
        'is_active' => true,
    ]);

    return [$tenant, $admin, $team];
}

it('stuurt de nieuwe grid mee bij elke filterwijziging', function (string $property, mixed $value, callable $check) {
    [$tenant, $admin, $team] = filterRefreshTenant();
    $location = Location::factory()->create(['tenant_id' => $tenant->id]);

    $resolved = match ($value) {
        'team' => $team->id,
        'location' => $location->id,
        default => $value,
    };

    Livewire::actingAs($admin)
        ->test(RosterIndex::class)
        ->set($property, $resolved)
        ->assertDispatched('roster-week-changed', function (string $name, array $params) use ($check) {
            return isset($params['payload']['dates']) && $check($params['payload']);
        });
})->with([
    'weekends' => ['showWeekends', true, fn (array $p) => count($p['dates']) === 7],
    'statistieken' => ['showStats', false, fn (array $p) => true],
    'team' => ['teamFilter', 'team', fn (array $p) => true],
    'locatie' => ['locationFilter', 'location', fn (array $p) => true],
]);

it('stuurt de maandgrid mee bij Week/Maand en de maandnavigatie', function () {
    [, $admin] = filterRefreshTenant();

    $component = Livewire::actingAs($admin)
        ->test(RosterIndex::class)
        ->call('setView', 'month')
        ->assertDispatched('roster-week-changed', fn (string $name, array $params) => ($params['payload']['period'] ?? null) === 'month');

    $component->call('nextWeek')
        ->assertDispatched('roster-week-changed', fn (string $name, array $params) => ($params['payload']['period'] ?? null) === 'month'
            && ($params['payload']['dates'][0] ?? null) === now()->addMonthNoOverflow()->startOfMonth()->toDateString());
});

it('laat een team of locatie vallen die de keuzelijst niet toont', function () {
    [$tenant, $admin, $team] = filterRefreshTenant();
    $location = Location::factory()->create(['tenant_id' => $tenant->id]);
    $inactiveTeam = InternalTeam::factory()->create(['tenant_id' => $tenant->id, 'is_active' => false]);
    $otherTenant = Tenant::factory()->create(['has_time_module' => true]);
    $foreignLocation = Location::factory()->create(['tenant_id' => $otherTenant->id]);
    Tenancy::actAs($tenant->id);

    Livewire::withQueryParams(['team' => $inactiveTeam->id, 'location' => $foreignLocation->id])
        ->actingAs($admin)
        ->test(RosterIndex::class)
        ->assertSet('teamFilter', null)
        ->assertSet('locationFilter', null)
        ->assertSee(__('time.schedule.pick_filter'), false);

    // Een oud team mag na het kiezen van een locatie niet stil blijven filteren.
    Livewire::withQueryParams(['team' => $inactiveTeam->id])
        ->actingAs($admin)
        ->test(RosterIndex::class)
        ->set('teamFilter', $inactiveTeam->id)
        ->assertSet('teamFilter', null)
        ->set('locationFilter', $location->id)
        ->assertSet('locationFilter', $location->id)
        ->assertSet('teamFilter', null);

    Livewire::actingAs($admin)
        ->test(RosterIndex::class)
        ->set('teamFilter', $team->id)
        ->assertSet('teamFilter', $team->id);
});
