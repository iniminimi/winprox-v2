<?php

use App\Actions\Time\ListShiftTypesAction;
use App\Actions\Time\LoadRosterDayEditorAction;
use App\Actions\Time\SavePlannedShiftsAction;
use App\Actions\Time\SaveShiftTypeAction;
use App\Data\Time\SavePlannedShiftsData;
use App\Data\Time\SaveShiftTypeData;
use App\Enums\ShiftTypeColor;
use App\Enums\ShiftTypeKind;
use App\Exceptions\RosterValidationException;
use App\Livewire\Time\ShiftTypesIndex;
use App\Models\InternalTeam;
use App\Models\Location;
use App\Models\PlannedShift;
use App\Models\ShiftType;
use App\Models\Tenant;
use App\Models\Unit;
use App\Models\User;
use App\Models\Worker;
use App\Support\Tenancy;
use Carbon\Carbon;
use Livewire\Livewire;

afterEach(fn () => Tenancy::forget());

function locTypesTenant(): array
{
    $tenant = Tenant::factory()->create(['has_time_module' => true]);
    Tenancy::actAs($tenant->id);
    $admin = User::factory()->create(['tenant_id' => $tenant->id, 'role' => User::ROLE_ADMIN]);
    $gent = Location::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Gent']);
    $brugge = Location::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Brugge']);

    return [$tenant, $admin, $gent, $brugge];
}

function locTypeData(string $code, string $start, string $end, ?bool $all = null, ?array $locations = null, ShiftTypeKind $kind = ShiftTypeKind::Work): SaveShiftTypeData
{
    return new SaveShiftTypeData(
        code: $code,
        label: $code.' dienst',
        startTime: $kind->isWork() ? $start : null,
        endTime: $kind->isWork() ? $end : null,
        breakMinutes: 0,
        color: ShiftTypeColor::default(),
        kind: $kind,
        allLocations: $all,
        locationIds: $locations,
    );
}

function locWorker(Tenant $tenant, array $locationIds, ?int $defaultUnitId = null, bool $clocksAll = false): Worker
{
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id, 'clocks_all_locations' => false]);
    $worker = Worker::factory()->create([
        'clocks_all_locations' => $clocksAll,
        'tenant_id' => $tenant->id,
        'internal_team_id' => $team->id,
        'is_active' => true,
        'default_unit_id' => $defaultUnitId,
    ]);
    $worker->locations()->sync($locationIds);

    return $worker;
}

function locWeek(): string
{
    return Carbon::now()->addWeeks(2)->startOfWeek(Carbon::MONDAY)->toDateString();
}

function locCells(Worker $worker, string $week, string $raw): array
{
    $cells = [];
    for ($i = 0; $i < 7; $i++) {
        $date = Carbon::parse($week)->addDays($i)->toDateString();
        $cells[] = ['worker_id' => $worker->id, 'date' => $date, 'raw' => $i === 0 ? $raw : ''];
    }

    return $cells;
}

it('laat dezelfde code met andere uren op een andere locatie toe', function () {
    [$tenant, $admin, $gent, $brugge] = locTypesTenant();
    $save = app(SaveShiftTypeAction::class);

    $a = $save->handle($tenant, locTypeData('V', '07:00', '15:00', false, [$gent->id]), $admin->id);
    $b = $save->handle($tenant, locTypeData('V', '07:30', '15:30', false, [$brugge->id]), $admin->id);

    expect($a->id)->not->toBe($b->id)
        ->and($a->locationIds())->toBe([$gent->id])
        ->and($b->locationIds())->toBe([$brugge->id])
        ->and($a->all_locations)->toBeFalse();
});

it('deelt een shift met dezelfde code en uren in plaats van een kopie', function () {
    [$tenant, $admin, $gent, $brugge] = locTypesTenant();
    $save = app(SaveShiftTypeAction::class);

    $first = $save->handle($tenant, locTypeData('L', '14:00', '18:00', false, [$gent->id]), $admin->id);
    $second = $save->handle($tenant, locTypeData('L', '14:00', '18:00', false, [$brugge->id]), $admin->id);

    expect($second->id)->toBe($first->id)
        ->and(ShiftType::query()->where('code', 'L')->count())->toBe(1)
        ->and(collect($second->locationIds())->sort()->values()->all())
        ->toBe(collect([$gent->id, $brugge->id])->sort()->values()->all());
});

it('weigert dezelfde code twee keer op dezelfde locatie of naast een algemene code', function () {
    [$tenant, $admin, $gent, $brugge] = locTypesTenant();
    $save = app(SaveShiftTypeAction::class);
    $save->handle($tenant, locTypeData('V', '07:00', '15:00', false, [$gent->id]), $admin->id);
    $save->handle($tenant, locTypeData('A', '07:00', '15:00', true), $admin->id);

    expect(fn () => $save->handle($tenant, locTypeData('V', '08:00', '16:00', false, [$gent->id, $brugge->id]), $admin->id))
        ->toThrow(RosterValidationException::class, 'time.schedule.errors.code_taken_location');
    expect(fn () => $save->handle($tenant, locTypeData('A', '08:00', '16:00', false, [$brugge->id]), $admin->id))
        ->toThrow(RosterValidationException::class, 'time.schedule.errors.code_taken');
    expect(fn () => $save->handle($tenant, locTypeData('V', '08:00', '16:00', true), $admin->id))
        ->toThrow(RosterValidationException::class, 'time.schedule.errors.code_taken');
});

it('houdt afwezigheid altijd voor alle locaties', function () {
    [$tenant, $admin, $gent] = locTypesTenant();

    $type = app(SaveShiftTypeAction::class)->handle(
        $tenant,
        locTypeData('Z', '', '', false, [$gent->id], ShiftTypeKind::Sick),
        $admin->id,
    );

    expect($type->all_locations)->toBeTrue()->and($type->locationIds())->toBe([]);
});

it('geeft een beperkte medewerker standaard de eigen locatie en geen andere', function () {
    [$tenant, $admin, $gent, $brugge] = locTypesTenant();
    $save = app(SaveShiftTypeAction::class);

    $type = $save->handle($tenant, locTypeData('M', '09:00', '13:00'), $admin->id, null, [$gent->id]);
    expect($type->all_locations)->toBeFalse()->and($type->locationIds())->toBe([$gent->id]);

    expect(fn () => $save->handle($tenant, locTypeData('N', '09:00', '13:00', false, [$brugge->id]), $admin->id, null, [$gent->id]))
        ->toThrow(RosterValidationException::class, 'time.schedule.errors.type_location_outside_scope');
    expect(fn () => $save->handle($tenant, locTypeData('O', '09:00', '13:00', true), $admin->id, null, [$gent->id]))
        ->toThrow(RosterValidationException::class, 'time.schedule.errors.type_location_outside_scope');
});

it('laat een beperkte medewerker alleen types van de eigen locaties wijzigen', function () {
    [$tenant, $admin, $gent, $brugge] = locTypesTenant();
    $employee = User::factory()->create([
        'tenant_id' => $tenant->id,
        'role' => User::ROLE_EMPLOYEE,
        'sees_all_locations' => false,
    ]);
    $employee->locations()->sync([$gent->id]);
    $save = app(SaveShiftTypeAction::class);
    $own = $save->handle($tenant, locTypeData('G', '07:00', '15:00', false, [$gent->id]), $admin->id);
    $shared = $save->handle($tenant, locTypeData('S', '07:00', '15:00', false, [$gent->id, $brugge->id]), $admin->id);
    $global = $save->handle($tenant, locTypeData('X', '07:00', '15:00', true), $admin->id);

    expect($employee->can('update', $own))->toBeTrue()
        ->and($employee->can('update', $global))->toBeTrue()
        ->and($employee->can('update', $shared))->toBeFalse();
});

it('kiest bij dezelfde code de uren van de standaardgroep van de uitvoerder', function () {
    [$tenant, $admin, $gent, $brugge] = locTypesTenant();
    $save = app(SaveShiftTypeAction::class);
    $save->handle($tenant, locTypeData('V', '07:00', '15:00', false, [$gent->id]), $admin->id);
    $save->handle($tenant, locTypeData('V', '07:30', '15:30', false, [$brugge->id]), $admin->id);
    $bruggeGroup = Unit::factory()->create(['tenant_id' => $tenant->id, 'location_id' => $brugge->id, 'roster_code' => 'B1', 'is_active' => true]);
    $worker = locWorker($tenant, [$gent->id, $brugge->id], $bruggeGroup->id);
    $week = locWeek();

    app(SavePlannedShiftsAction::class)->handle($tenant, new SavePlannedShiftsData($week, [$worker->id], locCells($worker, $week, 'V')), $admin->id);

    expect(PlannedShift::query()->sole()->start_time)->toBe('07:30');
});

it('volgt de groep in de cel en het locatiefilter', function () {
    [$tenant, $admin, $gent, $brugge] = locTypesTenant();
    $save = app(SaveShiftTypeAction::class);
    $save->handle($tenant, locTypeData('V', '07:00', '15:00', false, [$gent->id]), $admin->id);
    $save->handle($tenant, locTypeData('V', '07:30', '15:30', false, [$brugge->id]), $admin->id);
    Unit::factory()->create(['tenant_id' => $tenant->id, 'location_id' => $gent->id, 'roster_code' => 'G1', 'is_active' => true]);
    $worker = locWorker($tenant, [$gent->id, $brugge->id]);
    $week = locWeek();
    $action = app(SavePlannedShiftsAction::class);

    $action->handle($tenant, new SavePlannedShiftsData($week, [$worker->id], locCells($worker, $week, 'V/G1')), $admin->id);
    expect(PlannedShift::query()->sole()->start_time)->toBe('07:00');

    $action->handle($tenant, new SavePlannedShiftsData($week, [$worker->id], locCells($worker, $week, 'V'), locationId: $brugge->id), $admin->id);
    expect(PlannedShift::query()->sole()->start_time)->toBe('07:30');
});

it('weigert een code van een andere locatie in het rooster', function () {
    [$tenant, $admin, $gent, $brugge] = locTypesTenant();
    app(SaveShiftTypeAction::class)->handle($tenant, locTypeData('BR', '07:30', '15:30', false, [$brugge->id]), $admin->id);
    $worker = locWorker($tenant, [$gent->id]);
    $week = locWeek();

    try {
        app(SavePlannedShiftsAction::class)->handle($tenant, new SavePlannedShiftsData($week, [$worker->id], locCells($worker, $week, 'BR')), $admin->id);
        $this->fail('Verwacht een fout');
    } catch (RosterValidationException $e) {
        expect(collect($e->cells)->pluck('error')->all())->toContain('time.schedule.errors.code_not_at_location');
    }
    expect(PlannedShift::query()->count())->toBe(0);
});

it('laat een uitvoerder die overal inklokt elke code gebruiken zolang ze niet dubbelzinnig is', function () {
    [$tenant, $admin, $gent, $brugge] = locTypesTenant();
    $save = app(SaveShiftTypeAction::class);
    $save->handle($tenant, locTypeData('BR', '07:30', '15:30', false, [$brugge->id]), $admin->id);
    $save->handle($tenant, locTypeData('V', '07:00', '15:00', false, [$gent->id]), $admin->id);
    $save->handle($tenant, locTypeData('V', '07:30', '15:30', false, [$brugge->id]), $admin->id);
    $worker = locWorker($tenant, [$gent->id], clocksAll: true);
    $week = locWeek();
    $action = app(SavePlannedShiftsAction::class);

    $action->handle($tenant, new SavePlannedShiftsData($week, [$worker->id], locCells($worker, $week, 'BR')), $admin->id);
    expect(PlannedShift::query()->sole()->start_time)->toBe('07:30');

    // V bestaat op Gent (eigen locatie) en Brugge: Gent gaat voor.
    $action->handle($tenant, new SavePlannedShiftsData($week, [$worker->id], locCells($worker, $week, 'V')), $admin->id);
    expect(PlannedShift::query()->sole()->start_time)->toBe('07:00');
});

it('toont in Dag bewerken alleen types van de locaties van de uitvoerder', function () {
    [$tenant, $admin, $gent, $brugge] = locTypesTenant();
    $save = app(SaveShiftTypeAction::class);
    $save->handle($tenant, locTypeData('GE', '07:00', '15:00', false, [$gent->id]), $admin->id);
    $save->handle($tenant, locTypeData('BR', '07:00', '15:00', false, [$brugge->id]), $admin->id);
    $save->handle($tenant, locTypeData('AL', '07:00', '15:00', true), $admin->id);
    $worker = locWorker($tenant, [$gent->id]);

    $context = app(LoadRosterDayEditorAction::class)->handle($tenant->id, $worker->id, locWeek());

    expect(collect($context['types'])->pluck('code')->sort()->values()->all())->toBe(['AL', 'GE']);
});

it('filtert de lijst van shifttypes per locatie', function () {
    [$tenant, $admin, $gent, $brugge] = locTypesTenant();
    $save = app(SaveShiftTypeAction::class);
    $save->handle($tenant, locTypeData('GE', '07:00', '15:00', false, [$gent->id]), $admin->id);
    $save->handle($tenant, locTypeData('AL', '07:00', '15:00', true), $admin->id);

    $codes = collect(app(ListShiftTypesAction::class)->handle($tenant->id, false, [$brugge->id]))->pluck('code')->all();

    expect($codes)->toBe(['AL']);
});

it('bewaart locaties vanuit het scherm Shifttypes', function () {
    [$tenant, $admin, $gent, $brugge] = locTypesTenant();

    Livewire::actingAs($admin)
        ->test(ShiftTypesIndex::class)
        ->call('openCreate')
        ->assertSet('typeAllLocations', false)
        ->set('typeCode', 'V')
        ->set('typeLabel', 'Vroeg')
        ->set('typeLocationIds', [$brugge->id])
        ->call('save')
        ->assertSet('showOrgConfirm', true)
        ->assertSee('Brugge')
        ->call('confirmSave')
        ->assertHasNoErrors();

    $type = ShiftType::query()->where('code', 'V')->sole();
    expect($type->all_locations)->toBeFalse()->and($type->locationIds())->toBe([$brugge->id]);
});

it('toont de locaties compact in twee kolommen, met scroll bij een lange lijst', function () {
    [$tenant, $admin] = locTypesTenant();

    Livewire::actingAs($admin)
        ->test(ShiftTypesIndex::class)
        ->call('openCreate')
        ->assertSet('typeAllLocations', false)
        ->assertSeeHtml('wp-form-grid-2 wp-check-grid')
        ->assertSeeHtml('aria-labelledby="type-locations-label"')
        ->assertSeeHtml('wire:model="typeLocationIds"')
        ->assertDontSeeHtml('wp-check-grid--scroll');

    Location::factory()->count(7)->create(['tenant_id' => $tenant->id]);

    Livewire::actingAs($admin)
        ->test(ShiftTypesIndex::class)
        ->call('openCreate')
        ->assertSeeHtml('wp-check-grid--scroll');
});

it('geeft locaties door via de API', function () {
    [$tenant, $admin, $gent, $brugge] = locTypesTenant();
    $token = $admin->createToken('test', ['time:read', 'time:write'])->plainTextToken;

    $this->withToken($token)
        ->postJson('/api/v1/time/shift-types', [
            'code' => 'V',
            'label' => 'Vroeg',
            'kind' => 'work',
            'start_time' => '07:00',
            'end_time' => '15:00',
            'break_minutes' => 0,
            'color' => ShiftTypeColor::default()->value,
            'all_locations' => false,
            'location_ids' => [$gent->id],
        ])
        ->assertCreated();

    $this->withToken($token)
        ->getJson('/api/v1/time/shift-types?location_id='.$brugge->id)
        ->assertOk()
        ->assertJsonCount(0, 'data');

    $this->withToken($token)
        ->getJson('/api/v1/time/shift-types')
        ->assertOk()
        ->assertJsonPath('data.0.all_locations', false)
        ->assertJsonPath('data.0.location_ids', [$gent->id]);
});
