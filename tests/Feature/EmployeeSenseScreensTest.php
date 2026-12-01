<?php

declare(strict_types=1);

use App\Actions\Screens\EnableSenseOnScreenAction;
use App\Actions\Screens\EnsureClockScreenAction;
use App\Actions\Sense\CreateSensePointAction;
use App\Actions\Settings\UpdateTenantEmployeesMayManageScreensAction;
use App\Actions\Settings\UpdateTenantEmployeesMayViewSenseAction;
use App\Models\ClockPoint;
use App\Models\Location;
use App\Models\Tenant;
use App\Models\Unit;
use App\Models\User;
use App\Support\Tenancy;

afterEach(fn () => Tenancy::forget());

function employeeSenseUnit(Tenant $tenant, Location $location, string $name): Unit
{
    $unit = Unit::factory()->create([
        'tenant_id' => $tenant->id,
        'location_id' => $location->id,
        'name' => $name,
    ]);
    linkUnitScreen($unit);

    return $unit;
}

it('zet beide schakelaars standaard aan', function () {
    $tenant = Tenant::factory()->create()->fresh();

    expect($tenant->employeesMayViewSense())->toBeTrue()
        ->and($tenant->employeesMayManageScreens())->toBeTrue();
});

it('toont een medewerker alleen de metingen van haar locaties', function () {
    $tenant = Tenant::factory()->create();
    $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id]);
    $employee = User::factory()->employee()->create(['tenant_id' => $tenant->id]);
    seedTenantPastOnboarding($tenant);
    Tenancy::actAs($tenant->id);
    $here = Location::factory()->create(['tenant_id' => $tenant->id]);
    $away = Location::factory()->create(['tenant_id' => $tenant->id]);
    $employee->locations()->attach($here->id);
    $mine = employeeSenseUnit($tenant, $here, 'Babylokaal');
    $other = employeeSenseUnit($tenant, $away, 'Peuterlokaal');
    app(CreateSensePointAction::class)->handle((int) $mine->id, (int) $tenant->id, (int) $admin->id);
    app(CreateSensePointAction::class)->handle((int) $other->id, (int) $tenant->id, (int) $admin->id);

    $this->actingAs($employee)
        ->get(route('screens.sense', $mine))
        ->assertOk()
        ->assertSee('Babylokaal')
        ->assertDontSee('Peuterlokaal');

    $this->actingAs($employee)->get(route('screens.sense', $other))->assertNotFound();

    $tenant->update(['employees_may_view_sense' => false, 'employees_may_manage_screens' => false]);
    $this->actingAs($employee)->get(route('screens.sense', $mine))->assertForbidden();
});

it('laat een medewerker een scherm instellen tot de organisatie het uitzet', function () {
    $tenant = Tenant::factory()->create();
    $employee = User::factory()->employee()->create(['tenant_id' => $tenant->id]);
    seedTenantPastOnboarding($tenant);
    $location = Location::factory()->create(['tenant_id' => $tenant->id]);
    $unit = employeeSenseUnit($tenant, $location, 'Babylokaal');

    $this->actingAs($employee)->get(route('screens.pair', $unit))->assertOk();

    $tenant->update(['employees_may_manage_screens' => false]);
    $this->actingAs($employee)->get(route('screens.pair', $unit))->assertForbidden();
});

it('opent het klokscherm met sense voor een medewerker zonder fout', function () {
    $tenant = Tenant::factory()->create(['has_time_module' => true]);
    $employee = User::factory()->employee()->create(['tenant_id' => $tenant->id]);
    seedTenantPastOnboarding($tenant);
    Tenancy::actAs($tenant->id);
    $location = Location::factory()->create(['tenant_id' => $tenant->id]);
    $point = ClockPoint::factory()->forLocation($location)->create(['name' => 'Inkom']);
    $code = app(\App\Actions\Time\IssueClockDisplayPairingCodeAction::class)->handle($point, $tenant->id, null);
    $claim = app(\App\Actions\Time\SubmitClockDisplayClaimAction::class)->handle($code, 'esp32-inkom', null);
    app(\App\Actions\Time\ConfirmClockDisplayClaimAction::class)->handle($claim, $tenant->id, null);
    $point = $point->fresh();
    $screen = app(EnsureClockScreenAction::class)->handle($point);
    app(EnableSenseOnScreenAction::class)->handle($screen, (int) $tenant->id);

    $this->actingAs($employee)
        ->get(route('time.clock-displays.pair', $point))
        ->assertOk()
        ->assertSee(route('time.clock-displays.sense', $point), false);

    $tenant->update(['employees_may_manage_screens' => false]);
    $this->actingAs($employee)->get(route('time.clock-displays.pair', $point))->assertForbidden();
});

it('houdt de twee schakelaars samen', function () {
    $tenant = Tenant::factory()->create();
    $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id]);

    $off = app(UpdateTenantEmployeesMayViewSenseAction::class)->handle($tenant, false, (int) $admin->id);
    expect($off->employeesMayViewSense())->toBeFalse()
        ->and($off->employeesMayManageScreens())->toBeFalse();

    $on = app(UpdateTenantEmployeesMayManageScreensAction::class)->handle($off, true, (int) $admin->id);
    expect($on->employeesMayViewSense())->toBeTrue()
        ->and($on->employeesMayManageScreens())->toBeTrue();
});
