<?php

declare(strict_types=1);

use App\Actions\Time\CompareRosterAttendanceAction;
use App\Actions\Time\ResolveWorkerPortalRosterAlertsAction;
use App\Actions\Time\SavePlannedShiftsAction;
use App\Actions\Time\SaveShiftTypeAction;
use App\Actions\Time\WorkerRecupBalanceAction;
use App\Data\Time\SavePlannedShiftsData;
use App\Data\Time\SaveShiftTypeData;
use App\Enums\BreakType;
use App\Enums\PlannedShiftStatus;
use App\Enums\PortalRosterClockAlert;
use App\Enums\RosterAttendanceStatus;
use App\Enums\ShiftTypeColor;
use App\Exceptions\RosterValidationException;
use App\Livewire\Time\ShiftTypesIndex;
use App\Models\ClockPoint;
use App\Models\PlannedShift;
use App\Models\ShiftType;
use App\Models\WorkBreak;
use App\Models\WorkShift;
use App\Support\Tenancy;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Livewire\Livewire;

afterEach(function () {
    Carbon::setTestNow();
    Tenancy::forget();
});

function glideTypeData(array $windows = []): SaveShiftTypeData
{
    $value = function (string $key, string $default) use ($windows): ?string {
        return array_key_exists($key, $windows) ? $windows[$key] : $default;
    };

    return new SaveShiftTypeData(
        code: 'G',
        label: 'Glijdag',
        startTime: '08:00',
        endTime: '16:30',
        breakMinutes: 30,
        color: ShiftTypeColor::Green,
        glideInStart: $value('in_start', '07:30'),
        glideInEnd: $value('in_end', '09:00'),
        glideBreakStart: $value('break_start', '11:30'),
        glideBreakEnd: $value('break_end', '14:00'),
        glideOutStart: $value('out_start', '16:00'),
        glideOutEnd: $value('out_end', '18:00'),
        plannedMinutes: 480,
    );
}

it('bewaart glijvensters op een werktype en laat de geplande uren staan', function () {
    [$tenant] = scheduleTenant();

    $type = app(SaveShiftTypeAction::class)->handle($tenant, glideTypeData(), null);

    expect($type->start_time)->toBe('08:00')
        ->and($type->end_time)->toBe('16:30')
        ->and($type->break_minutes)->toBe(30)
        ->and($type->hasGlide())->toBeTrue()
        ->and($type->glide_in_start)->toBe('07:30')
        ->and($type->glide_out_end)->toBe('18:00');
});

it('weigert een half ingevuld glijvenster en een startuur buiten het venster', function () {
    [$tenant] = scheduleTenant();
    $save = app(SaveShiftTypeAction::class);

    expect(fn () => $save->handle($tenant, glideTypeData(['out_start' => null, 'out_end' => null]), null))
        ->toThrow(RosterValidationException::class, 'time.schedule.errors.glide_incomplete');

    expect(fn () => $save->handle($tenant, glideTypeData(['in_start' => '08:30', 'in_end' => '09:00']), null))
        ->toThrow(RosterValidationException::class, 'time.schedule.errors.glide_start_outside');
});

it('kopieert de vensters naar de dag en laat een latere typewijziging die dag staan', function () {
    [$tenant, $admin, , $worker] = scheduleTenant();
    $this->travelTo(Carbon::parse('2026-09-13'));
    $type = app(SaveShiftTypeAction::class)->handle($tenant, glideTypeData(), $admin->id);
    $week = scheduleWeekStart();

    app(SavePlannedShiftsAction::class)->handle(
        $tenant,
        new SavePlannedShiftsData($week, [$worker->id], scheduleCells([$worker], $week, [
            $worker->id.':'.$week => 'G',
        ])),
        $admin->id,
    );

    $shift = PlannedShift::query()->first();
    expect($shift->glide_in_start)->toBe('07:30')
        ->and($shift->start_time)->toBe('08:00')
        ->and($shift->break_minutes)->toBe(30);

    app(SaveShiftTypeAction::class)->handle(
        $tenant,
        glideTypeData(['in_start' => '07:00', 'in_end' => '09:00']),
        $admin->id,
        $type->id,
    );

    expect($shift->fresh()->glide_in_start)->toBe('07:30')
        ->and($type->fresh()->glide_in_start)->toBe('07:00');

    app(SavePlannedShiftsAction::class)->handle(
        $tenant,
        new SavePlannedShiftsData($week, [$worker->id], scheduleCells([$worker], $week, [
            $worker->id.':'.$week => '',
        ])),
        $admin->id,
    );
    app(SavePlannedShiftsAction::class)->handle(
        $tenant,
        new SavePlannedShiftsData($week, [$worker->id], scheduleCells([$worker], $week, [
            $worker->id.':'.$week => 'G',
        ])),
        $admin->id,
    );

    expect(PlannedShift::query()->first()->glide_in_start)->toBe('07:00');
});

it('weigert een tweede werkblok op een glijdag', function () {
    [$tenant, $admin, , $worker] = scheduleTenant();
    $this->travelTo(Carbon::parse('2026-09-13'));
    app(SaveShiftTypeAction::class)->handle($tenant, glideTypeData(), $admin->id);
    $week = scheduleWeekStart();

    expect(fn () => app(SavePlannedShiftsAction::class)->handle(
        $tenant,
        new SavePlannedShiftsData($week, [$worker->id], scheduleCells([$worker], $week, [
            $worker->id.':'.$week => 'G · 18:00-20:00',
        ])),
        $admin->id,
    ))->toThrow(RosterValidationException::class);
});

it('rekent een prik binnen het venster als in orde en een prik ervoor als afwijking', function () {
    [$tenant, , , $worker] = scheduleTenant();
    $date = '2026-09-15';
    $planned = PlannedShift::factory()->create([
        'tenant_id' => $tenant->id,
        'worker_id' => $worker->id,
        'work_date' => $date,
        'status' => PlannedShiftStatus::Published,
        'start_time' => '08:00',
        'end_time' => '16:30',
        'break_minutes' => 30,
        'glide_in_start' => '07:30',
        'glide_in_end' => '09:00',
        'glide_break_start' => '11:30',
        'glide_break_end' => '14:00',
        'glide_out_start' => '16:00',
        'glide_out_end' => '18:00',
    ]);
    $now = Carbon::parse('2026-09-15 18:30:00');

    $inside = WorkShift::factory()->closed()->create([
        'tenant_id' => $tenant->id,
        'worker_id' => $worker->id,
        'internal_team_id' => $worker->internal_team_id,
        'clock_in_at' => Carbon::parse('2026-09-15 07:30:00'),
        'clock_out_at' => Carbon::parse('2026-09-15 16:00:00'),
    ]);
    WorkBreak::query()->create([
        'tenant_id' => $tenant->id,
        'work_shift_id' => $inside->id,
        'started_at' => Carbon::parse('2026-09-15 12:00:00'),
        'ended_at' => Carbon::parse('2026-09-15 12:30:00'),
        'break_type' => BreakType::Break,
    ]);

    $compare = app(CompareRosterAttendanceAction::class);
    $ok = $compare->handle((int) $tenant->id, new Collection([$planned]), [(int) $worker->id], [$date], $now);
    expect($ok[$worker->id.':'.$date]['status'])->toBe(RosterAttendanceStatus::Ok->value);

    $inside->update([
        'clock_in_at' => Carbon::parse('2026-09-15 07:29:00'),
    ]);
    $early = $compare->handle((int) $tenant->id, new Collection([$planned->fresh()]), [(int) $worker->id], [$date], $now);
    expect($early[$worker->id.':'.$date]['blocks'][$planned->id])->toBe(RosterAttendanceStatus::Deviation->value);

    $inside->update([
        'clock_in_at' => Carbon::parse('2026-09-15 08:00:00'),
        'clock_out_at' => Carbon::parse('2026-09-15 16:30:00'),
    ]);
    WorkBreak::query()->where('work_shift_id', $inside->id)->update([
        'started_at' => Carbon::parse('2026-09-15 11:00:00'),
        'ended_at' => Carbon::parse('2026-09-15 11:30:00'),
    ]);
    $break = $compare->handle((int) $tenant->id, new Collection([$planned->fresh()]), [(int) $worker->id], [$date], $now);
    expect($break[$worker->id.':'.$date]['blocks'][$planned->id])->toBe(RosterAttendanceStatus::Deviation->value)
        ->and($inside->fresh()->clock_in_at->format('H:i'))->toBe('08:00')
        ->and($planned->fresh()->start_time)->toBe('08:00');
});

it('laat het overurensaldo het verschil tussen geklokt en gepland zien', function () {
    Carbon::setTestNow(Carbon::parse('2026-09-22 10:00:00'));
    [$tenant, , , $worker] = scheduleTenant();
    $clockPoint = ClockPoint::factory()->create(['tenant_id' => $tenant->id]);
    PlannedShift::factory()->create([
        'tenant_id' => $tenant->id,
        'worker_id' => $worker->id,
        'work_date' => '2026-09-21',
        'status' => PlannedShiftStatus::Published,
        'start_time' => '08:00',
        'end_time' => '16:30',
        'break_minutes' => 30,
        'glide_in_start' => '07:30',
        'glide_in_end' => '09:00',
        'glide_break_start' => '11:30',
        'glide_break_end' => '14:00',
        'glide_out_start' => '16:00',
        'glide_out_end' => '18:00',
        'planned_minutes' => 480,
    ]);
    WorkShift::factory()->closed()->create([
        'tenant_id' => $tenant->id,
        'worker_id' => $worker->id,
        'internal_team_id' => $worker->internal_team_id,
        'clock_in_clock_point_id' => $clockPoint->id,
        'clock_out_clock_point_id' => $clockPoint->id,
        'clock_in_at' => Carbon::parse('2026-09-21 07:30:00'),
        'clock_out_at' => Carbon::parse('2026-09-21 18:00:00'),
        'total_break_minutes' => 30,
    ]);

    expect(app(WorkerRecupBalanceAction::class)->handle($tenant, $worker))->toBe(120);
});

it('markeert op het portaal pas te laat als het inklokvenster voorbij is', function () {
    [$tenant, , , $worker] = scheduleTenant();
    $date = '2026-09-15';
    PlannedShift::factory()->create([
        'tenant_id' => $tenant->id,
        'worker_id' => $worker->id,
        'work_date' => $date,
        'status' => PlannedShiftStatus::Published,
        'start_time' => '08:00',
        'end_time' => '16:30',
        'break_minutes' => 30,
        'glide_in_start' => '07:30',
        'glide_in_end' => '09:00',
        'glide_break_start' => '11:30',
        'glide_break_end' => '14:00',
        'glide_out_start' => '16:00',
        'glide_out_end' => '18:00',
    ]);

    $alerts = app(ResolveWorkerPortalRosterAlertsAction::class);
    $during = $alerts->handle($worker, (int) $tenant->id, [$date], Carbon::parse('2026-09-15 08:15:00'));
    expect($during[$date] ?? [])->toBe([]);

    $after = $alerts->handle($worker, (int) $tenant->id, [$date], Carbon::parse('2026-09-15 09:00:00'));
    expect($after[$date][0])->toBe(PortalRosterClockAlert::Absent);
});

it('vult de glijvensters zodra Glijdende uren aanstaat', function () {
    [$tenant, $admin] = scheduleTenant();

    Livewire::actingAs($admin)
        ->test(ShiftTypesIndex::class)
        ->call('openCreate')
        ->assertDontSee('id="type-glide-in-start"', false)
        ->set('typeGlide', true)
        ->assertSet('typeGlideInStart', '07:30')
        ->assertSet('typeGlideInEnd', '09:00')
        ->assertSet('typeGlideBreakStart', '11:30')
        ->assertSet('typeGlideBreakEnd', '14:00')
        ->assertSet('typeGlideOutStart', '16:00')
        ->assertSet('typeGlideOutEnd', '18:00')
        ->assertSet('typeStart', '07:30')
        ->assertSet('typeEnd', '18:00')
        ->assertSee('wp-input--time', false)
        ->set('typeCode', 'G')
        ->set('typeLabel', 'Glijdag')
        ->set('typeStart', '08:00')
        ->set('typeEnd', '16:30')
        ->set('typeBreak', 30)
        ->set('typePlannedHours', '8:00')
        ->call('save')
        ->call('confirmSave')
        ->assertHasNoErrors();

    $type = ShiftType::query()->where('tenant_id', $tenant->id)->where('code', 'G')->first();
    expect($type->glide_in_start)->toBe('07:30')
        ->and($type->glide_out_end)->toBe('18:00');

    Livewire::actingAs($admin)
        ->test(ShiftTypesIndex::class)
        ->call('openEdit', $type->id)
        ->assertSet('typeGlide', true)
        ->assertSet('typeGlideInStart', '07:30')
        ->set('typeGlide', false)
        ->assertSet('typeGlideInStart', '')
        ->call('save')
        ->call('confirmSave')
        ->assertHasNoErrors();

    expect($type->fresh()->glide_in_start)->toBeNull();
});

it('zet start en einde op het begin en het einde van de glijuren', function () {
    [, $admin] = scheduleTenant();

    Livewire::actingAs($admin)
        ->test(ShiftTypesIndex::class)
        ->call('openCreate')
        ->assertSet('typeStart', '07:00')
        ->assertSet('typeEnd', '15:00')
        ->set('typeGlide', true)
        ->assertSet('typeStart', '07:30')
        ->assertSet('typeEnd', '18:00')
        ->set('typeGlideInStart', '08:00')
        ->assertSet('typeStart', '08:00')
        ->set('typeGlideOutEnd', '17:30')
        ->assertSet('typeEnd', '17:30')
        ->set('typeGlide', false)
        ->assertSet('typeStart', '07:00')
        ->assertSet('typeEnd', '15:00')
        ->assertSet('typeGlideInStart', '');
});

it('zet een ongeldige tijd bij het eigen veld, niet bovenaan bij de code', function (string $field, string $value) {
    [, $admin] = scheduleTenant();

    Livewire::actingAs($admin)
        ->test(ShiftTypesIndex::class)
        ->call('openCreate')
        ->set('typeGlide', str_starts_with($field, 'typeGlide'))
        ->set('typeCode', 'G')
        ->set('typeLabel', 'Glijdag')
        ->set('typePlannedHours', '8:00')
        ->set($field, $value)
        ->call('save')
        ->assertHasErrors([$field => 'regex'])
        ->assertHasNoErrors(['typeCode'])
        ->assertSee('aria-invalid="true"', false)
        ->assertSee(__('time.schedule.errors.invalid_time'))
        ->assertDontSee('wp-flash wp-flash--warning', false);
})->with([
    'start' => ['typeStart', '25:00'],
    'einde' => ['typeEnd', 'abc'],
    'inklokken van' => ['typeGlideInStart', '7:3'],
    'inklokken tot' => ['typeGlideInEnd', '9h'],
    'pauze van' => ['typeGlideBreakStart', '11:75'],
    'pauze tot' => ['typeGlideBreakEnd', 'x'],
    'uitklokken van' => ['typeGlideOutStart', '16-00'],
    'uitklokken tot' => ['typeGlideOutEnd', '24:00'],
]);

it('zet een omgekeerd of onvolledig glijvenster bij het betrokken veld', function (array $values, string $field) {
    [, $admin] = scheduleTenant();

    $test = Livewire::actingAs($admin)
        ->test(ShiftTypesIndex::class)
        ->call('openCreate')
        ->set('typeGlide', true)
        ->set('typeCode', 'G')
        ->set('typeLabel', 'Glijdag')
        ->set('typePlannedHours', '8:00');
    foreach ($values as $key => $value) {
        $test->set($key, $value);
    }

    $test->call('save')
        ->assertHasErrors([$field])
        ->assertHasNoErrors(['typeCode'])
        ->assertDontSee('wp-flash wp-flash--warning', false);
})->with([
    'pauze omgekeerd' => [['typeGlideBreakStart' => '14:00', 'typeGlideBreakEnd' => '11:30'], 'typeGlideBreakEnd'],
    'pauze leeg' => [['typeGlideBreakEnd' => ''], 'typeGlideBreakEnd'],
    'pauze buiten de vensters' => [['typeGlideBreakStart' => '08:30'], 'typeGlideBreakStart'],
]);
