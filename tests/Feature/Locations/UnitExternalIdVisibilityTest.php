<?php

use App\Livewire\Locations\Show;
use App\Models\Location;
use App\Models\Tenant;
use App\Models\Unit;
use App\Models\User;
use App\Support\Platform\SupportTenantContext;
use App\Support\Tenancy;
use Livewire\Livewire;

afterEach(function () {
    Tenancy::forget();
    SupportTenantContext::stop();
});

it('verbergt de externe id voor de beheerder en bewaart het nummer', function () {
    $tenant = Tenant::factory()->create([
        'billing_plan' => 'corporate',
        'billing_active_until' => now()->addMonth(),
        'trial_ends_at' => now()->subDay(),
    ]);
    Tenancy::actAs($tenant->id);
    $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id]);
    $location = Location::factory()->create(['tenant_id' => $tenant->id]);
    $unit = Unit::factory()->create([
        'tenant_id' => $tenant->id,
        'location_id' => $location->id,
        'name' => 'Ketel',
        'external_id' => 'ROOM-42',
    ]);

    Livewire::actingAs($admin)
        ->test(Show::class, ['location' => $location])
        ->call('openEditUnit', $unit->id)
        ->assertDontSee(__('locations.units.external_id_hint'))
        ->set('unitExternalId', 'HACK')
        ->set('unitName', 'Ketel 2')
        ->call('saveUnit')
        ->assertHasNoErrors();

    expect($unit->fresh()->external_id)->toBe('ROOM-42')
        ->and($unit->fresh()->name)->toBe('Ketel 2');
});

it('laat de superuser in support de externe id invullen', function () {
    $tenant = Tenant::factory()->create([
        'billing_plan' => 'corporate',
        'billing_active_until' => now()->addMonth(),
        'trial_ends_at' => now()->subDay(),
    ]);
    Tenancy::actAs($tenant->id);
    SupportTenantContext::start($tenant->id);
    $superuser = User::factory()->superuser()->create();
    $location = Location::factory()->create(['tenant_id' => $tenant->id]);
    $unit = Unit::factory()->create([
        'tenant_id' => $tenant->id,
        'location_id' => $location->id,
        'name' => 'Ketel',
        'external_id' => 'ROOM-42',
    ]);

    Livewire::actingAs($superuser)
        ->test(Show::class, ['location' => $location])
        ->call('openEditUnit', $unit->id)
        ->assertSee(__('locations.units.external_id_hint'))
        ->set('unitExternalId', 'ROOM-99')
        ->call('saveUnit')
        ->assertHasNoErrors();

    expect($unit->fresh()->external_id)->toBe('ROOM-99');
});
