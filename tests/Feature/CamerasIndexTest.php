<?php

declare(strict_types=1);

use App\Models\Camera;
use App\Models\ClockPoint;
use App\Models\Location;
use App\Models\Tenant;
use App\Models\Unit;
use App\Models\User;
use App\Support\Tenancy;

afterEach(fn () => Tenancy::forget());

it('toont camera\'s van lokalen en prikklokken en filtert op locatie', function () {
    $tenant = Tenant::factory()->create();
    $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id]);
    seedTenantPastOnboarding($tenant);
    Tenancy::actAs($tenant->id);

    $hal = Location::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Hoofdgebouw']);
    $tuin = Location::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Tuin']);
    $unit = Unit::factory()->create([
        'tenant_id' => $tenant->id,
        'location_id' => $hal->id,
        'name' => 'Inkomhal',
    ]);
    $point = ClockPoint::factory()->forLocation($tuin)->create(['name' => 'Poort']);

    Camera::query()->create([
        'tenant_id' => $tenant->id,
        'unit_id' => $unit->id,
    ]);
    Camera::query()->create([
        'tenant_id' => $tenant->id,
        'unit_id' => null,
        'clock_point_id' => $point->id,
        'paired_at' => now(),
        'token_hash' => hash('sha256', 'wpcam_test'),
    ]);

    $this->actingAs($admin)
        ->get(route('cameras.index'))
        ->assertOk()
        ->assertSee('Inkomhal')
        ->assertSee('Poort')
        ->assertSee(route('cameras.show', $unit), false)
        ->assertSee(route('time.clock-displays.pair', $point), false)
        ->assertSee(__('camera.index.title'));

    $this->actingAs($admin)
        ->get(route('cameras.index', ['location' => $hal->id]))
        ->assertOk()
        ->assertSee('Inkomhal')
        ->assertDontSee('Poort');
});

it('verbergt de cameralijst voor een medewerker en voor checkmate', function () {
    $tenant = Tenant::factory()->create();
    $employee = User::factory()->employee()->create(['tenant_id' => $tenant->id]);
    seedTenantPastOnboarding($tenant);

    $this->actingAs($employee)->get(route('cameras.index'))->assertForbidden();

    $checkmate = Tenant::factory()->create(['checkmate_mode' => true]);
    $checkAdmin = User::factory()->admin()->create(['tenant_id' => $checkmate->id]);
    seedTenantPastOnboarding($checkmate);

    $this->actingAs($checkAdmin)->get(route('cameras.index'))->assertNotFound();
});
