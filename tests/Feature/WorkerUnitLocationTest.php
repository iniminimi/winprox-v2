<?php

declare(strict_types=1);

use App\Livewire\Public\UnitPortal;
use App\Models\Category;
use App\Models\InternalTeam;
use App\Models\Location;
use App\Models\Tenant;
use App\Models\Unit;
use App\Models\UnitMeasureField;
use App\Models\UnitMeasurement;
use App\Models\Worker;
use App\Support\Portal\WorkerDeviceSession;
use App\Support\Portal\WorkerVerification;
use App\Support\Tenancy;
use Livewire\Livewire;

afterEach(fn () => Tenancy::forget());

/** Unit in vestiging B; uitvoerder alleen gekoppeld aan vestiging A. */
function workerUnitLocationFixture(bool $workerEverywhere = false): array
{
    $tenant = Tenant::factory()->create();
    Tenancy::actAs($tenant->id);

    $here = Location::factory()->create(['tenant_id' => $tenant->id, 'is_active' => true]);
    $away = Location::factory()->create(['tenant_id' => $tenant->id, 'is_active' => true]);
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id, 'is_active' => true, 'clocks_all_locations' => false]);
    $category = Category::factory()->create(['tenant_id' => $tenant->id, 'allow_unit_measurements' => true]);
    $category->teams()->sync([$team->id]);

    $unit = Unit::factory()->withQrToken('unit-token')->create([
        'tenant_id' => $tenant->id,
        'location_id' => $away->id,
        'category_id' => $category->id,
        'is_active' => true,
        'allow_unit_measurements' => true,
    ]);
    $field = UnitMeasureField::factory()->numeric('km')->create(['tenant_id' => $tenant->id, 'name' => 'Kilometerstand']);
    $unit->measureFields()->sync([$field->id]);

    $worker = Worker::factory()->withIcon('star')->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $team->id,
        'first_name' => 'Sam',
        'last_name' => 'Hier',
        'clocks_all_locations' => $workerEverywhere,
    ]);
    $worker->locations()->sync([$here->id]);

    return compact('tenant', 'here', 'away', 'team', 'unit', 'field', 'worker');
}

it('laat een uitvoerder niet werken op een unit van een andere vestiging', function () {
    ['team' => $team, 'unit' => $unit, 'field' => $field, 'worker' => $worker] = workerUnitLocationFixture();

    expect(WorkerDeviceSession::workerCanActOnUnit($worker, $unit))->toBeFalse();

    WorkerVerification::markVerified($team, $worker);

    Livewire::test(UnitPortal::class, ['token' => 'unit-token'])
        ->call('openSection', 'measure')
        ->set('measureValues.'.$field->id, '250')
        ->call('submitMeasurements');

    // Hooguit als bezoeker bewaard, nooit op naam van de uitvoerder.
    expect(UnitMeasurement::query()->where('worker_id', $worker->id)->exists())->toBeFalse();

    // Aanmelding elders blijft geldig.
    expect(WorkerVerification::verifiedWorker($team)?->id)->toBe($worker->id);
});

it('legt uit waarom aanmelden op een unit van een andere vestiging niet lukt', function () {
    workerUnitLocationFixture();

    Livewire::test(UnitPortal::class, ['token' => 'unit-token'])
        ->set('first_name', 'Sam')
        ->set('last_name', 'Hier')
        ->call('identifyWorker')
        ->assertHasErrors(['identify' => __('portal.worker.errors.not_your_location')]);
});

it('laat een uitvoerder die overal mag inklokken op elke unit werken', function () {
    ['team' => $team, 'unit' => $unit, 'field' => $field, 'worker' => $worker] = workerUnitLocationFixture(workerEverywhere: true);

    expect(WorkerDeviceSession::workerCanActOnUnit($worker, $unit))->toBeTrue();

    WorkerVerification::markVerified($team, $worker);

    Livewire::test(UnitPortal::class, ['token' => 'unit-token'])
        ->call('openSection', 'measure')
        ->set('measureValues.'.$field->id, '250')
        ->call('submitMeasurements')
        ->assertHasNoErrors();

    expect(UnitMeasurement::query()->first()?->worker_id)->toBe($worker->id);
});
