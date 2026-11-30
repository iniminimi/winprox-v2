<?php

declare(strict_types=1);

use App\Actions\Settings\UpdateTenantCameraPhotosStaffAction;
use App\Livewire\Pages\Settings;
use App\Models\Camera;
use App\Models\ClockPoint;
use App\Models\Location;
use App\Models\Tenant;
use App\Models\Unit;
use App\Models\User;
use App\Support\Tenancy;
use Livewire\Livewire;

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

it('laat een medewerker de beelden van haar locatie zien', function () {
    $tenant = Tenant::factory()->create(['camera_photos_staff_enabled' => true]);
    $employee = User::factory()->employee()->create(['tenant_id' => $tenant->id]);
    seedTenantPastOnboarding($tenant);
    Tenancy::actAs($tenant->id);

    $hal = Location::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Hoofdgebouw']);
    $tuin = Location::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Tuin']);
    $employee->locations()->attach($hal->id);
    $unit = Unit::factory()->create([
        'tenant_id' => $tenant->id,
        'location_id' => $hal->id,
        'name' => 'Inkomhal',
    ]);
    $point = ClockPoint::factory()->forLocation($tuin)->create(['name' => 'Poort']);
    $here = Camera::query()->create([
        'tenant_id' => $tenant->id,
        'unit_id' => $unit->id,
    ]);
    $away = Camera::query()->create([
        'tenant_id' => $tenant->id,
        'unit_id' => null,
        'clock_point_id' => $point->id,
    ]);

    $this->actingAs($employee)
        ->get(route('cameras.index'))
        ->assertOk()
        ->assertSee('Inkomhal')
        ->assertDontSee('Poort')
        ->assertSee(route('cameras.images', $here), false)
        ->assertDontSee(route('cameras.show', $unit), false);

    $this->actingAs($employee)->get(route('cameras.show', $unit))->assertForbidden();
    $this->actingAs($employee)->get(route('cameras.images', $here))->assertOk()->assertDontSee(__('camera.code.issue'));
    $this->actingAs($employee)->get(route('cameras.images', $away))->assertForbidden();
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

it('toont een camera van een prikklok niet nog eens bij het lokaal', function () {
    $tenant = Tenant::factory()->create();
    $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id]);
    seedTenantPastOnboarding($tenant);
    Tenancy::actAs($tenant->id);

    $location = Location::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Hoofdgebouw']);
    $unit = Unit::factory()->create([
        'tenant_id' => $tenant->id,
        'location_id' => $location->id,
        'name' => 'Groep 1',
    ]);
    $point = ClockPoint::factory()->forLocation($location)->create([
        'name' => 'Prikklok Groep 1',
        'unit_id' => $unit->id,
    ]);
    Camera::query()->create([
        'tenant_id' => $tenant->id,
        'clock_point_id' => $point->id,
        'device_hint' => 'E072A1FB4AE4',
        'paired_at' => now(),
        'token_hash' => hash('sha256', 'wpcam_clock'),
        'token_prefix' => 'wpcam_clock',
    ]);
    Camera::query()->create([
        'tenant_id' => $tenant->id,
        'unit_id' => $unit->id,
        'device_hint' => 'E0:72:A1:FB:4A:E4',
        'paired_at' => now(),
        'token_hash' => hash('sha256', 'wpcam_unit'),
        'token_prefix' => 'wpcam_unit',
    ]);

    $this->actingAs($admin)
        ->get(route('cameras.index'))
        ->assertOk()
        ->assertSee('Prikklok Groep 1')
        ->assertSee(route('time.clock-displays.pair', $point), false)
        ->assertDontSee(route('cameras.show', $unit), false);
});

it('zet bij de organisatie aan dat medewerkers camerabeelden zien', function () {
    $tenant = Tenant::factory()->create(['camera_photos_staff_enabled' => false]);
    Tenancy::actAs($tenant->id);
    $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id]);

    Livewire::actingAs($admin)
        ->test(Settings::class)
        ->assertSee('wire:model.live="cameraPhotosStaffEnabled"', false)
        ->set('cameraPhotosStaffEnabled', true);

    expect($tenant->fresh()->cameraPhotosStaffEnabled())->toBeTrue();
});

it('weigert die instelling in Checkmate', function () {
    $tenant = Tenant::factory()->create(['checkmate_mode' => true]);
    Tenancy::actAs($tenant->id);
    $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id]);

    Livewire::actingAs($admin)
        ->test(Settings::class)
        ->assertDontSee('wire:model.live="cameraPhotosStaffEnabled"', false);

    expect(fn () => app(UpdateTenantCameraPhotosStaffAction::class)->handle($tenant, true, (int) $admin->id))
        ->toThrow(InvalidArgumentException::class, 'checkmate');
});
