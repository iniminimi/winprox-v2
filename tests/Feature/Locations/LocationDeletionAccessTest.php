<?php

use App\Actions\Locations\DeleteLocationAction;
use App\Models\ClockPoint;
use App\Models\Location;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Worker;
use App\Support\Locations\LocationDeletionGuard;
use App\Support\Tenancy;

it('wist de laatste vestiging van een beperkte medewerker niet', function () {
    $tenant = Tenant::factory()->create();
    Tenancy::actAs($tenant->id);
    $a = Location::factory()->create(['tenant_id' => $tenant->id]);
    Location::factory()->create(['tenant_id' => $tenant->id]);
    $employee = User::factory()->employee()->create(['tenant_id' => $tenant->id]);
    $employee->locations()->sync([$a->id]);

    expect(fn () => app(DeleteLocationAction::class)->handle($a->fresh()))
        ->toThrow(InvalidArgumentException::class, LocationDeletionGuard::BLOCK_ONLY_LOCATION_OF_USER);

    expect($employee->fresh()->accessibleLocationIds())->toBe([(int) $a->id]);
});

it('wist een vestiging wel als de medewerker nog een andere vestiging heeft', function () {
    $tenant = Tenant::factory()->create();
    Tenancy::actAs($tenant->id);
    $a = Location::factory()->create(['tenant_id' => $tenant->id]);
    $b = Location::factory()->create(['tenant_id' => $tenant->id]);
    $employee = User::factory()->employee()->create(['tenant_id' => $tenant->id]);
    $employee->locations()->sync([$a->id, $b->id]);

    app(DeleteLocationAction::class)->handle($a->fresh());

    expect($employee->fresh()->accessibleLocationIds())->toBe([(int) $b->id]);
});

it('wist geen vestiging met een Clock Point', function () {
    $tenant = Tenant::factory()->create(['has_time_module' => true]);
    Tenancy::actAs($tenant->id);
    $a = Location::factory()->create(['tenant_id' => $tenant->id]);
    $point = ClockPoint::factory()->create(['tenant_id' => $tenant->id, 'location_id' => $a->id]);

    expect(fn () => app(DeleteLocationAction::class)->handle($a->fresh()))
        ->toThrow(InvalidArgumentException::class, LocationDeletionGuard::BLOCK_HAS_CLOCK_POINTS);

    expect($point->fresh()->location_id)->toBe((int) $a->id);
});

it('wist de laatste vestiging van een uitvoerder zonder overal-vlag niet', function () {
    $tenant = Tenant::factory()->create();
    Tenancy::actAs($tenant->id);
    $a = Location::factory()->create(['tenant_id' => $tenant->id]);
    $worker = Worker::factory()->create(['tenant_id' => $tenant->id]);
    $worker->forceFill(['clocks_all_locations' => false])->save();
    $worker->locations()->sync([$a->id]);

    expect(LocationDeletionGuard::blockReason($a->fresh()))
        ->toBe(LocationDeletionGuard::BLOCK_ONLY_LOCATION_OF_WORKER);

    $worker->forceFill(['clocks_all_locations' => true])->save();

    expect(LocationDeletionGuard::canDelete($a->fresh()))->toBeTrue();
});
