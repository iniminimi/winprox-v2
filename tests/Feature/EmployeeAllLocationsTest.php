<?php

use App\Actions\Locations\SyncUserLocationsAction;
use App\Livewire\Pages\Team;
use App\Models\Location;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy;
use Livewire\Livewire;

afterEach(fn () => Tenancy::forget());

it('geeft een medewerker ofwel alle locaties ofwel minstens één, nooit geen', function () {
    $tenant = Tenant::factory()->create();
    Tenancy::actAs($tenant->id);
    $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id]);
    $employee = User::factory()->employee()->create(['tenant_id' => $tenant->id]);
    $here = Location::factory()->create(['tenant_id' => $tenant->id]);
    Location::factory()->create(['tenant_id' => $tenant->id]);

    // Standaard: alle locaties.
    expect($employee->accessibleLocationIds())->toBeNull();

    $sync = app(SyncUserLocationsAction::class);
    $sync->handle($employee, [$here->id], $admin->id, false);
    expect($employee->fresh()->accessibleLocationIds())->toBe([$here->id])
        ->and($employee->fresh()->sees_all_locations)->toBeFalse();

    // Geen vinkje en geen locatie: geweigerd.
    expect(fn () => $sync->handle($employee->fresh(), [], $admin->id, false))
        ->toThrow(InvalidArgumentException::class, 'location_required');

    $sync->handle($employee->fresh(), [$here->id], $admin->id, true);
    expect($employee->fresh()->accessibleLocationIds())->toBeNull()
        ->and($employee->fresh()->locations()->count())->toBe(0);

    // Het formulier: vinkje uit zonder locatie geeft een fout.
    Livewire::actingAs($admin)
        ->test(Team::class)
        ->call('openEditColleague', $employee->id)
        ->assertSet('colleagueAllLocations', true)
        ->set('colleagueAllLocations', false)
        ->set('colleagueLocationIds', [])
        ->call('saveColleague')
        ->assertHasErrors(['colleagueLocationIds' => __('team.colleagues.modal.locations_required')]);

    Livewire::actingAs($admin)
        ->test(Team::class)
        ->call('openEditColleague', $employee->id)
        ->set('colleagueAllLocations', false)
        ->set('colleagueLocationIds', [$here->id])
        ->call('saveColleague')
        ->assertHasNoErrors();

    expect($employee->fresh()->accessibleLocationIds())->toBe([$here->id]);

    // Een medewerker zonder vinkje en zonder locatie (mag niet bestaan) ziet niets.
    $employee->locations()->sync([]);
    expect($employee->fresh()->accessibleLocationIds())->toBe([]);
});
