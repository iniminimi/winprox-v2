<?php

declare(strict_types=1);

use App\Actions\Time\ApplyShiftTypeHoursToPlannedShiftsAction;
use App\Enums\PlannedShiftStatus;
use App\Enums\RosterRestorePointSource;
use App\Enums\ShiftTypeKind;
use App\Exceptions\RosterValidationException;
use App\Livewire\Time\ShiftTypesIndex;
use App\Models\AuditLog;
use App\Models\InternalTeam;
use App\Models\Location;
use App\Models\PlannedShift;
use App\Models\RosterRestorePoint;
use App\Models\ShiftType;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Worker;
use App\Support\Tenancy;
use Carbon\Carbon;
use Livewire\Livewire;

afterEach(fn () => Tenancy::forget());

/**
 * @return array{0: Tenant, 1: User, 2: ShiftType, 3: InternalTeam}
 */
function applyPlannedSetup(): array
{
    $tenant = Tenant::factory()->create(['has_time_module' => true]);
    Tenancy::actAs($tenant->id);
    $admin = User::factory()->create(['tenant_id' => $tenant->id, 'role' => User::ROLE_ADMIN]);
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    $type = ShiftType::factory()->create([
        'tenant_id' => $tenant->id,
        'code' => 'V1',
        'label' => 'Vroegen 1',
        'kind' => ShiftTypeKind::Work,
        'start_time' => '07:30',
        'end_time' => '15:30',
        'break_minutes' => 30,
        'is_active' => true,
    ]);

    return [$tenant, $admin, $type, $team];
}

function applyPlannedWorker(Tenant $tenant, InternalTeam $team, string $first = 'Jana'): Worker
{
    return Worker::factory()->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $team->id,
        'first_name' => $first,
        'last_name' => 'Pintelon',
        'is_active' => true,
    ]);
}

/**
 * @param  array<string, mixed>  $extra
 */
function applyPlannedShift(Tenant $tenant, Worker $worker, ?ShiftType $type, string $date, array $extra = []): PlannedShift
{
    return PlannedShift::query()->create([
        'tenant_id' => $tenant->id,
        'worker_id' => $worker->id,
        'work_date' => $date,
        'status' => PlannedShiftStatus::Published,
        'kind' => ShiftTypeKind::Work,
        'shift_type_id' => $type?->id,
        'start_time' => '07:30',
        'end_time' => '15:30',
        'break_minutes' => 30,
        ...$extra,
    ]);
}

function applyPlannedNewHours(ShiftType $type): ShiftType
{
    $type->forceFill(['start_time' => '06:30', 'end_time' => '15:30', 'break_minutes' => 45])->save();

    return $type->fresh();
}

it('past diensten vanaf de gekozen datum aan; ervoor en het verleden blijven ongewijzigd', function () {
    [$tenant, $admin, $type, $team] = applyPlannedSetup();
    $worker = applyPlannedWorker($tenant, $team);
    $past = applyPlannedShift($tenant, $worker, $type, Carbon::yesterday()->toDateString());
    $before = applyPlannedShift($tenant, $worker, $type, now()->addDays(1)->toDateString());
    $on = applyPlannedShift($tenant, $worker, $type, now()->addDays(3)->toDateString(), [
        'description' => 'Sleutel ophalen',
    ]);
    $after = applyPlannedShift($tenant, $worker, $type, now()->addDays(6)->toDateString());

    $result = app(ApplyShiftTypeHoursToPlannedShiftsAction::class)->handle(
        $tenant,
        applyPlannedNewHours($type),
        now()->addDays(3)->toDateString(),
        $admin->id,
    );

    expect($result['updated'])->toBe(2)
        ->and($result['days'])->toBe(2)
        ->and($result['workers'])->toBe(1)
        ->and($result['skipped'])->toBe([]);

    foreach ([$on, $after] as $shift) {
        $fresh = $shift->fresh();
        expect(ShiftType::formatTime($fresh->start_time))->toBe('06:30')
            ->and((int) $fresh->break_minutes)->toBe(45)
            ->and($fresh->status)->toBe(PlannedShiftStatus::Draft);
    }
    expect($on->fresh()->description)->toBe('Sleutel ophalen');
    foreach ([$past, $before] as $shift) {
        $fresh = $shift->fresh();
        expect(ShiftType::formatTime($fresh->start_time))->toBe('07:30')
            ->and($fresh->status)->toBe(PlannedShiftStatus::Published);
    }
});

it('weigert een datum in het verleden', function () {
    [$tenant, $admin, $type, $team] = applyPlannedSetup();
    applyPlannedShift($tenant, applyPlannedWorker($tenant, $team), $type, Carbon::yesterday()->toDateString());

    expect(fn () => app(ApplyShiftTypeHoursToPlannedShiftsAction::class)->handle(
        $tenant,
        applyPlannedNewHours($type),
        Carbon::yesterday()->toDateString(),
        $admin->id,
    ))->toThrow(RosterValidationException::class);

    expect(ShiftType::formatTime(PlannedShift::query()->first()->start_time))->toBe('07:30');
});

it('neemt een herstelpunt met de oude uren en logt de bulkwijziging', function () {
    [$tenant, $admin, $type, $team] = applyPlannedSetup();
    $worker = applyPlannedWorker($tenant, $team);
    $date = now()->addDays(2)->toDateString();
    $shift = applyPlannedShift($tenant, $worker, $type, $date);

    $result = app(ApplyShiftTypeHoursToPlannedShiftsAction::class)->handle(
        $tenant,
        applyPlannedNewHours($type),
        now()->toDateString(),
        $admin->id,
    );

    $point = RosterRestorePoint::query()->findOrFail($result['restore_point_id']);
    expect($point->source)->toBe(RosterRestorePointSource::ShiftType)
        ->and($point->scope)->toBe([['worker_id' => $worker->id, 'date' => $date]])
        ->and($point->shifts[0]['planned_shift_id'])->toBe($shift->id)
        ->and($point->shifts[0]['start_time'])->toBe('07:30')
        ->and($point->shifts[0]['status'])->toBe(PlannedShiftStatus::Published->value);

    $log = AuditLog::query()->where('action', 'time.shift_type.hours_applied')->first();
    expect($log)->not->toBeNull()
        ->and((int) $log->user_id)->toBe($admin->id)
        ->and((int) $log->model_id)->toBe($type->id)
        ->and($log->payload['count'])->toBe(1);
});

it('slaat een dienst over die met de nieuwe uren een ander blok raakt', function () {
    [$tenant, $admin, $type, $team] = applyPlannedSetup();
    $jana = applyPlannedWorker($tenant, $team, 'Jana');
    $piet = applyPlannedWorker($tenant, $team, 'Piet');
    $date = now()->addDays(2);
    $clash = applyPlannedShift($tenant, $jana, $type, $date->toDateString());
    // Los blok 06:00–07:30: raakt 07:30 niet, wel de nieuwe start 06:30.
    applyPlannedShift($tenant, $jana, null, $date->toDateString(), ['start_time' => '06:00', 'end_time' => '07:30', 'break_minutes' => 0]);
    $free = applyPlannedShift($tenant, $piet, $type, $date->toDateString());

    $result = app(ApplyShiftTypeHoursToPlannedShiftsAction::class)->handle(
        $tenant,
        applyPlannedNewHours($type),
        now()->toDateString(),
        $admin->id,
    );

    expect($result['updated'])->toBe(1)
        ->and($result['skipped'])->toBe([[
            'worker_id' => $jana->id,
            'worker' => 'Jana Pintelon',
            'date' => $date->toDateString(),
        ]]);
    expect(ShiftType::formatTime($clash->fresh()->start_time))->toBe('07:30')
        ->and($clash->fresh()->status)->toBe(PlannedShiftStatus::Published)
        ->and(ShiftType::formatTime($free->fresh()->start_time))->toBe('06:30');
});

it('raakt bij een beperkte medewerker enkel uitvoerders van diens locaties', function () {
    [$tenant, $admin, $type, $team] = applyPlannedSetup();
    $here = Location::factory()->create(['tenant_id' => $tenant->id]);
    $there = Location::factory()->create(['tenant_id' => $tenant->id]);
    $mine = applyPlannedWorker($tenant, $team, 'Mine');
    $mine->forceFill(['clocks_all_locations' => false])->save();
    $mine->locations()->attach($here->id);
    $other = applyPlannedWorker($tenant, $team, 'Other');
    $other->forceFill(['clocks_all_locations' => false])->save();
    $other->locations()->attach($there->id);
    $date = now()->addDays(2)->toDateString();
    $mineShift = applyPlannedShift($tenant, $mine, $type, $date);
    $otherShift = applyPlannedShift($tenant, $other, $type, $date);

    $result = app(ApplyShiftTypeHoursToPlannedShiftsAction::class)->handle(
        $tenant,
        applyPlannedNewHours($type),
        now()->toDateString(),
        $admin->id,
        [$here->id],
    );

    expect($result['updated'])->toBe(1)
        ->and(ShiftType::formatTime($mineShift->fresh()->start_time))->toBe('06:30')
        ->and(ShiftType::formatTime($otherShift->fresh()->start_time))->toBe('07:30');
});

it('zonder vinkje blijven de diensten ongewijzigd', function () {
    [$tenant, $admin, $type, $team] = applyPlannedSetup();
    $shift = applyPlannedShift($tenant, applyPlannedWorker($tenant, $team), $type, now()->addDays(2)->toDateString());

    Livewire::actingAs($admin)
        ->test(ShiftTypesIndex::class)
        ->call('openEdit', $type->id)
        ->set('typeStart', '06:30')
        ->assertSeeHtml('data-wp-type-apply-planned')
        ->call('save')
        ->call('confirmSave')
        ->assertSet('showModal', false);

    expect(ShiftType::formatTime($shift->fresh()->start_time))->toBe('07:30')
        ->and($shift->fresh()->status)->toBe(PlannedShiftStatus::Published)
        ->and(RosterRestorePoint::query()->count())->toBe(0);
});

it('met vinkje toont het venster de telling en past opslaan de diensten aan', function () {
    [$tenant, $admin, $type, $team] = applyPlannedSetup();
    $worker = applyPlannedWorker($tenant, $team);
    $early = applyPlannedShift($tenant, $worker, $type, now()->addDays(1)->toDateString());
    $from = now()->addDays(3);
    $late = applyPlannedShift($tenant, $worker, $type, $from->toDateString());
    applyPlannedShift($tenant, $worker, $type, now()->addDays(5)->toDateString());

    $count = trans_choice('time.schedule.types.apply_count', 2, [
        'date' => $from->format('d/m'),
        'shifts' => trans_choice('time.schedule.types.planned_shifts', 2, ['count' => 2]),
        'days' => trans_choice('time.schedule.types.planned_days', 2, ['count' => 2]),
        'workers' => trans_choice('time.schedule.types.planned_workers', 1, ['count' => 1]),
        'hours' => '06:30–15:30',
    ]);
    $done = __('time.schedule.types.saved').' '.trans_choice('time.schedule.types.apply_done', 2, [
        'shifts' => trans_choice('time.schedule.types.planned_shifts', 2, ['count' => 2]),
        'days' => trans_choice('time.schedule.types.planned_days', 2, ['count' => 2]),
        'date' => $from->format('d/m'),
    ]);

    Livewire::actingAs($admin)
        ->test(ShiftTypesIndex::class)
        ->call('openEdit', $type->id)
        ->set('typeStart', '06:30')
        ->set('applyToPlanned', true)
        ->assertSet('applyFrom', now()->toDateString())
        ->set('applyFrom', $from->toDateString())
        ->assertSee($count)
        ->call('save')
        ->call('confirmSave')
        ->assertSet('showModal', false)
        ->assertSee($done);

    expect(ShiftType::formatTime($early->fresh()->start_time))->toBe('07:30')
        ->and(ShiftType::formatTime($late->fresh()->start_time))->toBe('06:30')
        ->and($late->fresh()->status)->toBe(PlannedShiftStatus::Draft);
});

it('weigert in het venster een vanaf-datum in het verleden', function () {
    [$tenant, $admin, $type, $team] = applyPlannedSetup();
    $shift = applyPlannedShift($tenant, applyPlannedWorker($tenant, $team), $type, now()->addDays(2)->toDateString());

    Livewire::actingAs($admin)
        ->test(ShiftTypesIndex::class)
        ->call('openEdit', $type->id)
        ->set('typeStart', '06:30')
        ->set('applyToPlanned', true)
        ->set('applyFrom', Carbon::yesterday()->toDateString())
        ->assertHasErrors('applyFrom')
        ->call('confirmSave')
        ->assertSet('showModal', true);

    expect(ShiftType::formatTime($type->fresh()->start_time))->toBe('07:30')
        ->and(ShiftType::formatTime($shift->fresh()->start_time))->toBe('07:30');
});

it('past via de API met apply_to_planned_from ook de geplande diensten aan', function () {
    [$tenant, $admin, $type, $team] = applyPlannedSetup();
    $shift = applyPlannedShift($tenant, applyPlannedWorker($tenant, $team), $type, now()->addDays(2)->toDateString());
    Tenancy::forget();
    $token = $admin->createToken('test', ['time:write'])->plainTextToken;

    $this->withToken($token)
        ->patchJson('/api/v1/time/shift-types/'.$type->id, [
            'code' => 'V1',
            'label' => 'Vroegen 1',
            'kind' => 'work',
            'start_time' => '06:30',
            'end_time' => '15:30',
            'break_minutes' => 30,
            'color' => $type->color->value,
            'apply_to_planned_from' => now()->toDateString(),
        ])
        ->assertOk()
        ->assertJsonPath('data.planned.updated', 1)
        ->assertJsonPath('data.planned.skipped', []);

    Tenancy::actAs($tenant->id);
    expect(ShiftType::formatTime($shift->fresh()->start_time))->toBe('06:30')
        ->and($shift->fresh()->status)->toBe(PlannedShiftStatus::Draft);
});
