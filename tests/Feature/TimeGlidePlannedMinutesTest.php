<?php

declare(strict_types=1);

use App\Actions\Time\CancelAbsenceRequestAction;
use App\Actions\Time\DecideAbsenceRequestAction;
use App\Actions\Time\RequestAbsenceAction;
use App\Actions\Time\ResolvePlannedShiftMinutesAction;
use App\Actions\Time\SaveShiftTypeAction;
use App\Actions\Time\SummarizeWorkerMonthFactsAction;
use App\Actions\Time\SummarizeWorkerWeekHoursAction;
use App\Actions\Time\WorkerRecupBalanceAction;
use App\Data\Time\DecideAbsenceRequestData;
use App\Data\Time\RequestAbsenceData;
use App\Data\Time\SaveShiftTypeData;
use App\Enums\PlannedShiftStatus;
use App\Enums\ShiftTypeColor;
use App\Enums\ShiftTypeKind;
use App\Exceptions\RosterValidationException;
use App\Livewire\Time\ShiftTypesIndex;
use App\Models\PlannedShift;
use App\Models\ShiftType;
use App\Models\Tenant;
use App\Models\Worker;
use App\Models\WorkerWeekdayMinute;
use App\Support\Tenancy;
use Carbon\Carbon;
use Livewire\Livewire;

afterEach(function () {
    Carbon::setTestNow();
    Tenancy::forget();
});

/** Maandag 21 september 2026: een glijdag 07:00–19:00 met 30 minuten pauze. */
function glidePlanned(Tenant $tenant, Worker $worker, ?int $plannedMinutes, string $date = '2026-09-21'): PlannedShift
{
    return PlannedShift::factory()->create([
        'tenant_id' => $tenant->id,
        'worker_id' => $worker->id,
        'work_date' => $date,
        'kind' => ShiftTypeKind::Work,
        'status' => PlannedShiftStatus::Published,
        'start_time' => '07:00',
        'end_time' => '19:00',
        'break_minutes' => 30,
        'glide_in_start' => '07:00',
        'glide_in_end' => '09:00',
        'glide_break_start' => '11:30',
        'glide_break_end' => '14:00',
        'glide_out_start' => '15:00',
        'glide_out_end' => '19:00',
        'planned_minutes' => $plannedMinutes,
    ]);
}

function glideDurationData(?int $plannedMinutes): SaveShiftTypeData
{
    return new SaveShiftTypeData(
        code: 'GL',
        label: 'Glijdag',
        startTime: '07:00',
        endTime: '19:00',
        breakMinutes: 30,
        color: ShiftTypeColor::Green,
        glideInStart: '07:00',
        glideInEnd: '09:00',
        glideBreakStart: '11:30',
        glideBreakEnd: '14:00',
        glideOutStart: '15:00',
        glideOutEnd: '19:00',
        plannedMinutes: $plannedMinutes,
    );
}

/** Geplande minuten van één blok, gelezen met alle blokken van die uitvoerder op die dag. */
function resolvedMinutes(Tenant $tenant, PlannedShift $shift): ?int
{
    $rows = PlannedShift::query()
        ->where('worker_id', $shift->worker_id)
        ->whereDate('work_date', $shift->work_date->toDateString())
        ->get(['id', ...ResolvePlannedShiftMinutesAction::COLUMNS])
        ->keyBy('id');

    return app(ResolvePlannedShiftMinutesAction::class)->handle((int) $tenant->id, $rows)[$shift->id];
}

it('telt bij een glijdienst 07–19 de te presteren 7u36 en niet het venster', function () {
    Carbon::setTestNow(Carbon::parse('2026-09-22 10:00:00'));
    [$tenant, , , $worker] = scheduleTenant();
    $shift = glidePlanned($tenant, $worker, 456);

    expect(resolvedMinutes($tenant, $shift))->toBe(456)
        ->and(app(WorkerRecupBalanceAction::class)->handle($tenant, $worker))->toBe(-456);
});

it('telt bij een glijdienst zonder duur de dagnorm uit het patroon, anders het contract', function () {
    Carbon::setTestNow(Carbon::parse('2026-09-22 10:00:00'));
    [$tenant, , , $worker] = scheduleTenant();
    $worker->update(['weekly_contract_minutes' => 2280]);
    $shift = glidePlanned($tenant, $worker, null);

    expect(resolvedMinutes($tenant, $shift))->toBe(456);

    WorkerWeekdayMinute::query()->create([
        'tenant_id' => $tenant->id,
        'worker_id' => $worker->id,
        'weekday' => 1,
        'minutes' => 300,
    ]);

    expect(resolvedMinutes($tenant, $shift))->toBe(300)
        ->and(app(WorkerRecupBalanceAction::class)->handle($tenant, $worker))->toBe(-300);
});

it('telt een glijdienst zonder duur, patroon en contract als onbekend, nooit als venster', function () {
    [$tenant, , , $worker] = scheduleTenant();
    $worker->update(['weekly_contract_minutes' => null]);
    $shift = glidePlanned($tenant, $worker, null);

    expect(resolvedMinutes($tenant, $shift))->toBeNull();

    $week = app(SummarizeWorkerWeekHoursAction::class)->handle((int) $tenant->id, [$worker->id], '2026-09-21')[$worker->id];
    expect($week->plannedMinutes)->toBe(0)
        ->and($week->incompleteBlocks)->toBe(1);
});

it('trekt een getimede recup op dezelfde glijdag af van de duur, minimum 0', function () {
    Carbon::setTestNow(Carbon::parse('2026-09-22 10:00:00'));
    [$tenant, , , $worker] = scheduleTenant();
    $shift = glidePlanned($tenant, $worker, 456);
    PlannedShift::factory()->create([
        'tenant_id' => $tenant->id,
        'worker_id' => $worker->id,
        'work_date' => '2026-09-21',
        'kind' => ShiftTypeKind::Recup,
        'status' => PlannedShiftStatus::Published,
        'start_time' => '15:00',
        'end_time' => '17:00',
        'break_minutes' => 0,
    ]);

    expect(resolvedMinutes($tenant, $shift))->toBe(336)
        // 336 gepland + 120 recup: de dag telt 456, niet dubbel.
        ->and(app(WorkerRecupBalanceAction::class)->handle($tenant, $worker))->toBe(-456);

    $shift->update(['planned_minutes' => 100]);
    expect(resolvedMinutes($tenant, $shift))->toBe(0);
});

it('laat een dienst zonder glijvensters ongewijzigd: einde min start min pauze', function () {
    [$tenant, , , $worker] = scheduleTenant();
    $shift = PlannedShift::factory()->create([
        'tenant_id' => $tenant->id,
        'worker_id' => $worker->id,
        'work_date' => '2026-09-21',
        'kind' => ShiftTypeKind::Work,
        'status' => PlannedShiftStatus::Published,
        'start_time' => '08:00',
        'end_time' => '16:30',
        'break_minutes' => 30,
        'planned_minutes' => 100,
    ]);

    expect(resolvedMinutes($tenant, $shift))->toBe(480);
});

it('gebruikt dezelfde geplande minuten in de week- en maanduren', function () {
    [$tenant, , , $worker] = scheduleTenant();
    glidePlanned($tenant, $worker, 456);
    glidePlanned($tenant, $worker, 400, '2026-09-22');

    $week = app(SummarizeWorkerWeekHoursAction::class)->handle((int) $tenant->id, [$worker->id], '2026-09-21')[$worker->id];
    $month = app(SummarizeWorkerMonthFactsAction::class)->handle((int) $tenant->id, [$worker->id], '2026-09-01')[$worker->id];

    expect($week->plannedMinutes)->toBe(856)
        ->and($month->plannedMinutes)->toBe(856)
        ->and($week->incompleteBlocks)->toBe(0);
});

it('vraagt te presteren uren bij glijdende uren, niet langer dan venster min pauze', function () {
    [$tenant] = scheduleTenant();
    $save = app(SaveShiftTypeAction::class);

    expect(fn () => $save->handle($tenant, glideDurationData(null), null))
        ->toThrow(RosterValidationException::class, 'time.schedule.errors.glide_planned_required');
    // Venster 07:00–19:00 min 30 minuten pauze = 690.
    expect(fn () => $save->handle($tenant, glideDurationData(691), null))
        ->toThrow(RosterValidationException::class, 'time.schedule.errors.glide_planned_too_long');

    $type = $save->handle($tenant, glideDurationData(456), null);
    expect($type->planned_minutes)->toBe(456)
        ->and($type->glideSnapshot()['planned_minutes'])->toBe(456);
});

it('toont het veld Te presteren uren en bewaart het als minuten', function () {
    [$tenant, $admin] = scheduleTenant();

    Livewire::actingAs($admin)
        ->test(ShiftTypesIndex::class)
        ->call('openCreate')
        ->assertDontSee('id="type-planned-hours"', false)
        ->set('typeGlide', true)
        ->assertSee('id="type-planned-hours"', false)
        ->set('typeCode', 'GL')
        ->set('typeLabel', 'Glijdag')
        ->set('typeBreak', 30)
        ->call('save')
        ->call('confirmSave')
        ->assertHasErrors(['typePlannedHours'])
        ->set('typePlannedHours', '7:36')
        ->call('save')
        ->call('confirmSave')
        ->assertHasNoErrors();

    $type = ShiftType::query()->where('tenant_id', $tenant->id)->where('code', 'GL')->firstOrFail();
    expect($type->planned_minutes)->toBe(456);

    Livewire::actingAs($admin)
        ->test(ShiftTypesIndex::class)
        ->call('openEdit', $type->id)
        ->assertSet('typePlannedHours', '7:36');
});

it('zet bij het intrekken van een afwezigheid de glijdienst met vensters en duur terug', function () {
    [$tenant, $admin, , $worker] = absenceTenant();
    glidePlanned($tenant, $worker, 456, '2026-09-23');

    $request = app(RequestAbsenceAction::class)->handle(
        $tenant,
        $worker,
        new RequestAbsenceData(ShiftTypeKind::Leave, '2026-09-23', '2026-09-23'),
    );
    app(DecideAbsenceRequestAction::class)->handle($tenant, $request, new DecideAbsenceRequestData(true, ''), $admin);

    expect(PlannedShift::query()->where('worker_id', $worker->id)->first()->hasGlide())->toBeFalse();

    app(CancelAbsenceRequestAction::class)->handle($tenant, $worker, $request->fresh());

    $restored = PlannedShift::query()->where('worker_id', $worker->id)->whereDate('work_date', '2026-09-23')->firstOrFail();
    expect($restored->kind)->toBe(ShiftTypeKind::Work)
        ->and($restored->hasGlide())->toBeTrue()
        ->and($restored->glide_in_start)->toBe('07:00')
        ->and($restored->glide_out_end)->toBe('19:00')
        ->and($restored->planned_minutes)->toBe(456);
});
