<?php

use App\Actions\Public\SubmitReportAction;
use App\Models\Category;
use App\Models\Location;
use App\Models\Tenant;
use App\Models\Unit;
use App\Support\Tenancy;

function workMenuSwitchUnit(Tenant $tenant): Unit
{
    $category = Category::factory()->create([
        'tenant_id' => $tenant->id,
        'is_reservable' => true,
        'allow_unit_measurements' => true,
    ]);
    $location = Location::factory()->create(['tenant_id' => $tenant->id]);

    return Unit::factory()->create([
        'tenant_id' => $tenant->id,
        'location_id' => $location->id,
        'category_id' => $category->id,
        'allow_reservations' => true,
        'allow_unit_measurements' => true,
    ]);
}

it('laat reservaties en metingen op de unit los als het werkmenu ze uitzet', function () {
    $tenant = Tenant::factory()->create();
    Tenancy::actAs($tenant->id);
    $unit = workMenuSwitchUnit($tenant);

    expect($unit->fresh()->isReservable())->toBeTrue()
        ->and($unit->fresh()->allowsUnitMeasurements())->toBeTrue();

    $tenant->forceFill([
        'work_menu_reservations_enabled' => false,
        'work_menu_unit_measurements_enabled' => false,
    ])->save();

    expect($unit->fresh()->isReservable())->toBeFalse()
        ->and($unit->fresh()->allowsUnitMeasurements())->toBeFalse();
});

it('maakt geen melding als meldingen en taken uit staan', function () {
    $tenant = Tenant::factory()->create();
    Tenancy::actAs($tenant->id);
    $unit = workMenuSwitchUnit($tenant);
    $tenant->forceFill(['work_menu_issues_tasks_enabled' => false])->save();

    expect(fn () => app(SubmitReportAction::class)->handle($unit->fresh(), ['description' => 'Lamp stuk']))
        ->toThrow(InvalidArgumentException::class, 'issues_tasks_disabled');
});
