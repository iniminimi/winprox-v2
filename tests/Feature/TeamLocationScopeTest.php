<?php

use App\Livewire\Pages\Team;
use App\Models\InternalTeam;
use App\Models\Location;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Worker;
use App\Support\Tenancy;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

afterEach(fn () => Tenancy::forget());

it('laat een medewerker met beperkte vestigingen alleen teams van haar vestigingen bewerken', function () {
    $tenant = Tenant::factory()->create();
    Tenancy::actAs($tenant->id);

    $here = Location::factory()->create(['tenant_id' => $tenant->id]);
    $away = Location::factory()->create(['tenant_id' => $tenant->id]);
    $employee = User::factory()->employee()->create(['tenant_id' => $tenant->id]);
    $employee->locations()->sync([$here->id]);
    $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id]);

    $teamHere = InternalTeam::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Team Hier', 'clocks_all_locations' => false]);
    $teamAway = InternalTeam::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Team Ginder', 'clocks_all_locations' => false]);
    $teamEverywhere = InternalTeam::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Team Overal', 'clocks_all_locations' => true]);
    $teamEmpty = InternalTeam::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Team Nieuw', 'clocks_all_locations' => false]);

    Worker::factory()->onlyAtLinkedLocations()->create(['tenant_id' => $tenant->id, 'internal_team_id' => $teamHere->id])
        ->locations()->sync([$here->id]);
    Worker::factory()->onlyAtLinkedLocations()->create(['tenant_id' => $tenant->id, 'internal_team_id' => $teamAway->id])
        ->locations()->sync([$away->id]);
    Worker::factory()->onlyAtLinkedLocations()->create(['tenant_id' => $tenant->id, 'internal_team_id' => $teamEverywhere->id])
        ->locations()->sync([$away->id]);

    expect(Gate::forUser($employee)->allows('update', $teamHere))->toBeTrue()
        ->and(Gate::forUser($employee)->allows('update', $teamEverywhere))->toBeTrue()
        ->and(Gate::forUser($employee)->allows('update', $teamEmpty))->toBeTrue()
        ->and(Gate::forUser($employee)->allows('update', $teamAway))->toBeFalse()
        ->and(Gate::forUser($employee)->allows('view', $teamAway))->toBeFalse()
        ->and(Gate::forUser($admin)->allows('update', $teamAway))->toBeTrue();

    Livewire::actingAs($employee)
        ->test(Team::class)
        ->assertSee('Team Hier')
        ->assertSee('Team Overal')
        ->assertSee('Team Nieuw')
        ->assertDontSee('Team Ginder');

    Livewire::actingAs($employee)
        ->test(Team::class)
        ->call('openEditTeam', $teamAway->id)
        ->assertForbidden();
});
