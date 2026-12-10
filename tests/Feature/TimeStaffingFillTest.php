<?php

declare(strict_types=1);

use App\Actions\Time\FillStaffingGapAction;
use App\Actions\Time\ListLocationStaffingShortfallsAction;
use App\Actions\Time\SuggestStaffingFillAction;
use App\Data\Time\FillStaffingGapData;
use App\Enums\AbsenceRequestStatus;
use App\Enums\PlannedShiftStatus;
use App\Enums\ShiftTypeKind;
use App\Enums\StaffingFillReason;
use App\Exceptions\RosterValidationException;
use App\Livewire\Time\RosterIndex;
use App\Models\AbsenceRequest;
use App\Models\InternalTeam;
use App\Models\Location;
use App\Models\PlannedShift;
use App\Models\ShiftType;
use App\Models\Tenant;
use App\Models\Unit;
use App\Models\User;
use App\Models\Worker;
use App\Models\WorkerWeekdayMinute;
use App\Support\Tenancy;
use Carbon\Carbon;
use Livewire\Livewire;

afterEach(fn () => Tenancy::forget());

/**
 * Crèche-opstelling: één locatie met groep GR1, diensttype V met minimum 2.
 *
 * @return array{0: Tenant, 1: User, 2: InternalTeam, 3: Location, 4: Unit, 5: ShiftType, 6: string}
 */
function fillSetup(): array
{
    $tenant = Tenant::factory()->create(['has_time_module' => true]);
    Tenancy::actAs($tenant->id);
    $admin = User::factory()->create(['tenant_id' => $tenant->id, 'role' => User::ROLE_ADMIN]);
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    $location = Location::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Crèche']);
    $unit = Unit::factory()->create([
        'tenant_id' => $tenant->id,
        'location_id' => $location->id,
        'roster_code' => 'GR1',
        'is_active' => true,
    ]);
    $type = ShiftType::factory()->create([
        'tenant_id' => $tenant->id,
        'code' => 'V',
        'start_time' => '07:00',
        'end_time' => '15:00',
        'break_minutes' => 30,
    ]);
    $location->update(['min_staffing' => [(string) $type->id => 2]]);
    // Een woensdag in de toekomst.
    $date = now()->addWeeks(2)->startOfWeek(Carbon::MONDAY)->addDays(2)->toDateString();

    return [$tenant, $admin, $team, $location, $unit, $type, $date];
}

function fillWorker(Tenant $tenant, InternalTeam $team, Location $location, ?Unit $unit = null, array $attributes = []): Worker
{
    $worker = Worker::factory()->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $team->id,
        'is_active' => true,
        'clocks_all_locations' => false,
        'default_unit_id' => $unit?->id,
        ...$attributes,
    ]);
    $worker->locations()->sync([$location->id]);

    return $worker;
}

it('stelt alleen vrije uitvoerders voor, de vaste groep eerst', function () {
    [$tenant, , $team, $location, $unit, $type, $date] = fillSetup();

    $own = fillWorker($tenant, $team, $location, $unit, ['first_name' => 'Zoë']);
    $assigned = fillWorker($tenant, $team, $location, null, ['first_name' => 'Anna']);
    $busy = fillWorker($tenant, $team, $location, $unit);
    $onLeave = fillWorker($tenant, $team, $location, $unit);
    $pending = fillWorker($tenant, $team, $location, $unit);
    $zeroDay = fillWorker($tenant, $team, $location, $unit);
    $elsewhere = Location::factory()->create(['tenant_id' => $tenant->id]);
    $notAllowed = Worker::factory()->create(['tenant_id' => $tenant->id, 'internal_team_id' => $team->id, 'is_active' => true, 'clocks_all_locations' => false]);
    $notAllowed->locations()->sync([$elsewhere->id]);
    $outOfScope = fillWorker($tenant, $team, $location, $unit);

    PlannedShift::factory()->create([
        'tenant_id' => $tenant->id, 'worker_id' => $busy->id, 'work_date' => $date,
        'kind' => ShiftTypeKind::Work, 'start_time' => '12:00', 'end_time' => '18:00', 'status' => PlannedShiftStatus::Draft,
    ]);
    AbsenceRequest::factory()->create([
        'tenant_id' => $tenant->id, 'worker_id' => $onLeave->id, 'kind' => ShiftTypeKind::Leave,
        'date_from' => $date, 'date_to' => $date, 'status' => AbsenceRequestStatus::Approved,
    ]);
    AbsenceRequest::factory()->create([
        'tenant_id' => $tenant->id, 'worker_id' => $pending->id, 'kind' => ShiftTypeKind::Leave,
        'date_from' => $date, 'date_to' => $date, 'status' => AbsenceRequestStatus::Pending,
    ]);
    WorkerWeekdayMinute::query()->create([
        'tenant_id' => $tenant->id, 'worker_id' => $zeroDay->id, 'weekday' => 3, 'minutes' => 0,
    ]);

    $scope = [$own->id, $assigned->id, $busy->id, $onLeave->id, $pending->id, $zeroDay->id, $notAllowed->id];
    $result = app(SuggestStaffingFillAction::class)->handle($tenant, $date, $location->id, $type->id, $scope);

    expect($result['reason'])->toBeNull()
        ->and(array_column($result['candidates'], 'worker_id'))->toBe([$own->id, $assigned->id])
        ->and($result['candidates'][0]['tier'])->toBe(1)
        ->and($result['candidates'][0]['unit_code'])->toBe('GR1')
        ->and($result['candidates'][1]['tier'])->toBe(2)
        ->and(in_array($outOfScope->id, array_column($result['candidates'], 'worker_id'), true))->toBeFalse();
});

it('rangschikt binnen dezelfde groep op resterende weekuren', function () {
    [$tenant, , $team, $location, $unit, $type, $date] = fillSetup();

    $full = fillWorker($tenant, $team, $location, $unit, ['first_name' => 'Aline', 'weekly_contract_minutes' => 1200]);
    $room = fillWorker($tenant, $team, $location, $unit, ['first_name' => 'Bram', 'weekly_contract_minutes' => 2280]);

    $monday = Carbon::parse($date)->startOfWeek(Carbon::MONDAY)->toDateString();
    PlannedShift::factory()->create([
        'tenant_id' => $tenant->id, 'worker_id' => $full->id, 'work_date' => $monday,
        'kind' => ShiftTypeKind::Work, 'start_time' => '07:00', 'end_time' => '15:00', 'break_minutes' => 0,
        'status' => PlannedShiftStatus::Draft,
    ]);

    $result = app(SuggestStaffingFillAction::class)->handle($tenant, $date, $location->id, $type->id, [$full->id, $room->id]);

    expect(array_column($result['candidates'], 'worker_id'))->toBe([$room->id, $full->id])
        ->and($result['candidates'][1]['remaining_minutes'])->toBe(1200 - 480);
});

it('telt verlof niet als beschikbare ruimte in het weekdoel', function () {
    [$tenant, , $team, $location, $unit, $type, $date] = fillSetup();

    $worker = fillWorker($tenant, $team, $location, $unit);
    foreach ([1, 2, 3, 4, 5] as $weekday) {
        WorkerWeekdayMinute::query()->create([
            'tenant_id' => $tenant->id, 'worker_id' => $worker->id, 'weekday' => $weekday, 'minutes' => 456,
        ]);
    }
    $monday = Carbon::parse($date)->startOfWeek(Carbon::MONDAY)->toDateString();
    PlannedShift::factory()->create([
        'tenant_id' => $tenant->id, 'worker_id' => $worker->id, 'work_date' => $monday,
        'kind' => ShiftTypeKind::Leave, 'start_time' => null, 'end_time' => null, 'status' => PlannedShiftStatus::Draft,
    ]);

    $result = app(SuggestStaffingFillAction::class)->handle($tenant, $date, $location->id, $type->id, [$worker->id]);

    expect($result['candidates'][0]['remaining_minutes'])->toBe(4 * 456);
});

it('zegt waarom er niemand is', function () {
    [$tenant, , $team, $location, $unit, $type, $date] = fillSetup();
    $worker = fillWorker($tenant, $team, $location, $unit);
    PlannedShift::factory()->create([
        'tenant_id' => $tenant->id, 'worker_id' => $worker->id, 'work_date' => $date,
        'kind' => ShiftTypeKind::Work, 'start_time' => '07:00', 'end_time' => '15:00', 'status' => PlannedShiftStatus::Draft,
    ]);

    $busy = app(SuggestStaffingFillAction::class)->handle($tenant, $date, $location->id, $type->id, [$worker->id]);
    $past = app(SuggestStaffingFillAction::class)->handle($tenant, now()->subDay()->toDateString(), $location->id, $type->id, [$worker->id]);
    $nobody = app(SuggestStaffingFillAction::class)->handle($tenant, $date, $location->id, $type->id, []);

    expect($busy['reason'])->toBe(StaffingFillReason::NobodyFree)
        ->and($past['reason'])->toBe(StaffingFillReason::Locked)
        ->and($nobody['reason'])->toBe(StaffingFillReason::NobodyAllowed)
        ->and(__(StaffingFillReason::NobodyFree->translationKey()))->not->toBe(StaffingFillReason::NobodyFree->translationKey());
});

it('vult een tekort aan met een concept-dienst in de groep van de locatie', function () {
    [$tenant, $admin, $team, $location, $unit, $type, $date] = fillSetup();
    $worker = fillWorker($tenant, $team, $location, $unit);
    $flyer = Worker::factory()->create(['tenant_id' => $tenant->id, 'internal_team_id' => $team->id, 'is_active' => true, 'clocks_all_locations' => false]);
    $flyer->locations()->sync([$location->id, Location::factory()->create(['tenant_id' => $tenant->id])->id]);

    foreach ([$worker, $flyer] as $person) {
        app(FillStaffingGapAction::class)->handle(
            $tenant,
            new FillStaffingGapData($date, $location->id, $type->id, $person->id, [$worker->id, $flyer->id]),
            $admin->id,
        );
    }

    // Eigen vaste groep op de locatie: geen groep bijgezet in de cel.
    $own = PlannedShift::query()->where('worker_id', $worker->id)->sole();
    expect($own->unit_id)->toBeNull();

    // Werkt op meerdere locaties: de groep is nodig om op deze locatie te tellen.
    $shift = PlannedShift::query()->where('worker_id', $flyer->id)->sole();
    expect($shift->status)->toBe(PlannedShiftStatus::Draft)
        ->and($shift->shift_type_id)->toBe($type->id)
        ->and($shift->unit_id)->toBe($unit->id)
        ->and($shift->location_id)->toBe($location->id)
        ->and($shift->start_time)->toStartWith('07:00');

    $shortfalls = app(ListLocationStaffingShortfallsAction::class)->handle((int) $tenant->id, [$date]);
    expect($shortfalls['total'])->toBe(0);
});

it('weigert een uitvoerder die intussen niet meer vrij is', function () {
    [$tenant, $admin, $team, $location, $unit, $type, $date] = fillSetup();
    $worker = fillWorker($tenant, $team, $location, $unit);
    $existing = PlannedShift::factory()->create([
        'tenant_id' => $tenant->id, 'worker_id' => $worker->id, 'work_date' => $date,
        'kind' => ShiftTypeKind::Work, 'start_time' => '16:00', 'end_time' => '18:00', 'status' => PlannedShiftStatus::Draft,
    ]);

    expect(fn () => app(FillStaffingGapAction::class)->handle(
        $tenant,
        new FillStaffingGapData($date, $location->id, $type->id, $worker->id, [$worker->id]),
        $admin->id,
    ))->toThrow(RosterValidationException::class);

    expect(PlannedShift::query()->where('worker_id', $worker->id)->pluck('id')->all())->toBe([$existing->id]);
});

it('opent vanuit het rooster de tekorten van een dag en vult ze aan', function () {
    [$tenant, $admin, $team, $location, $unit, $type, $date] = fillSetup();
    $first = fillWorker($tenant, $team, $location, $unit, ['first_name' => 'Iris']);
    $second = fillWorker($tenant, $team, $location, $unit, ['first_name' => 'Emelie']);

    $component = Livewire::actingAs($admin)
        ->withQueryParams(['week' => Carbon::parse($date)->startOfWeek(Carbon::MONDAY)->toDateString(), 'team' => $team->id])
        ->test(RosterIndex::class)
        ->call('openStaffingDay', $date)
        ->assertSet('showStaffingModal', true)
        ->assertSee(__('time.schedule.fill.gap_line', ['code' => 'V', 'actual' => 0, 'required' => 2]), false)
        ->call('selectStaffingGap', $location->id, $type->id)
        ->assertSee($first->displayName(), false)
        ->call('fillStaffingGap', $first->id)
        ->assertSet('staffingError', '')
        ->assertSee(__('time.schedule.fill.gap_line', ['code' => 'V', 'actual' => 1, 'required' => 2]), false)
        ->call('fillStaffingGap', $second->id)
        ->assertSee(__('time.schedule.fill.none_left'), false);

    expect(PlannedShift::query()->whereDate('work_date', $date)->count())->toBe(2);
});

it('biedt kandidaten en aanvullen ook via de API', function () {
    [$tenant, $admin, $team, $location, $unit, $type, $date] = fillSetup();
    $worker = fillWorker($tenant, $team, $location, $unit);
    $query = [
        'date' => $date,
        'location_id' => $location->id,
        'shift_type_id' => $type->id,
        'worker_ids' => [$worker->id],
    ];

    $this->withToken($admin->createToken('fill', ['time:read', 'time:write'])->plainTextToken)
        ->getJson('/api/v1/time/schedule/fill-candidates?'.http_build_query($query))
        ->assertOk()
        ->assertJsonPath('data.candidates.0.worker_id', $worker->id);

    $this->withToken($admin->createToken('fill-write', ['time:read', 'time:write'])->plainTextToken)
        ->postJson('/api/v1/time/schedule/fill', [...$query, 'worker_id' => $worker->id])
        ->assertOk();

    expect(PlannedShift::query()->where('worker_id', $worker->id)->whereDate('work_date', $date)->exists())->toBeTrue();
});
