<?php

declare(strict_types=1);

use App\Actions\Time\CancelAbsenceRequestAction;
use App\Actions\Time\CollectAbsenceClockInAttentionAction;
use App\Actions\Time\CompareRosterAttendanceAction;
use App\Actions\Time\DecideAbsenceRequestAction;
use App\Actions\Time\RequestAbsenceAction;
use App\Actions\Time\ResolvePlannedShiftMinutesAction;
use App\Actions\Time\SavePlannedDayAction;
use App\Actions\Time\WorkerLeaveBalanceAction;
use App\Actions\Time\WorkerRecupBalanceAction;
use App\Data\Time\DecideAbsenceRequestData;
use App\Data\Time\RequestAbsenceData;
use App\Data\Time\SavePlannedDayData;
use App\Enums\PlannedShiftStatus;
use App\Enums\RosterAttendanceStatus;
use App\Enums\ShiftTypeKind;
use App\Models\AbsenceRequest;
use App\Models\ClockPoint;
use App\Models\InternalTeam;
use App\Models\PlannedShift;
use App\Models\ShiftType;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Worker;
use App\Models\WorkShift;
use App\Support\Tenancy;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

afterEach(function () {
    Carbon::setTestNow();
    Tenancy::forget();
});

/** Maandag 9 november 2026, 07:00: één uitvoerder, een verloftype en een vaste dienst 08:00–16:00. */
function halfDayWorld(): array
{
    Carbon::setTestNow(Carbon::parse('2026-11-09 07:00:00'));

    $tenant = Tenant::factory()->create(['has_time_module' => true]);
    Tenancy::actAs($tenant->id);
    $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id]);
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    $worker = Worker::factory()->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $team->id,
        'is_active' => true,
        'weekly_contract_minutes' => 2400,
    ]);
    $leave = ShiftType::factory()->create([
        'tenant_id' => $tenant->id,
        'code' => 'VL',
        'label' => 'Verlof',
        'kind' => ShiftTypeKind::Leave,
        'start_time' => null,
        'end_time' => null,
        'break_minutes' => 0,
        'is_active' => true,
    ]);

    return [$tenant, $admin, $worker, $leave];
}

function halfDayWork(Tenant $tenant, Worker $worker, string $date, array $extra = []): PlannedShift
{
    return PlannedShift::query()->create([
        'tenant_id' => $tenant->id,
        'worker_id' => $worker->id,
        'work_date' => $date,
        'kind' => ShiftTypeKind::Work,
        'status' => PlannedShiftStatus::Published,
        'start_time' => '08:00',
        'end_time' => '16:00',
        'break_minutes' => 0,
        ...$extra,
    ]);
}

function halfDayLeaveBlock(Tenant $tenant, Worker $worker, ShiftType $leave, string $date, ?float $portion = 0.5): PlannedShift
{
    return PlannedShift::query()->create([
        'tenant_id' => $tenant->id,
        'worker_id' => $worker->id,
        'work_date' => $date,
        'shift_type_id' => $leave->id,
        'kind' => ShiftTypeKind::Leave,
        'status' => PlannedShiftStatus::Published,
        'break_minutes' => 0,
        'day_portion' => $portion,
    ]);
}

function halfDayApprove(Tenant $tenant, User $admin, Worker $worker, string $date): AbsenceRequest
{
    $request = app(RequestAbsenceAction::class)->handle(
        $tenant,
        $worker,
        new RequestAbsenceData(ShiftTypeKind::Leave, $date, $date, null, true),
    );

    return app(DecideAbsenceRequestAction::class)->handle($tenant, $request, new DecideAbsenceRequestData(true, ''), $admin);
}

function halfDayClocked(Tenant $tenant, Worker $worker, string $in, ?string $out): WorkShift
{
    $clockPoint = ClockPoint::factory()->create(['tenant_id' => $tenant->id]);

    $attributes = [
        'tenant_id' => $tenant->id,
        'worker_id' => $worker->id,
        'internal_team_id' => $worker->internal_team_id,
        'clock_in_clock_point_id' => $clockPoint->id,
        'clock_in_at' => Carbon::parse($in),
        'clock_out_at' => $out !== null ? Carbon::parse($out) : null,
        'total_break_minutes' => 0,
    ];

    return $out !== null
        ? WorkShift::factory()->closed()->create([...$attributes, 'clock_out_clock_point_id' => $clockPoint->id])
        : WorkShift::factory()->create($attributes);
}

it('laat de werkdienst staan bij een goedgekeurde halve dag en zet het verlof ernaast', function () {
    [$tenant, $admin, $worker] = halfDayWorld();
    $work = halfDayWork($tenant, $worker, '2026-11-09');

    $request = halfDayApprove($tenant, $admin, $worker, '2026-11-09');

    $rows = PlannedShift::query()->where('worker_id', $worker->id)->whereDate('work_date', '2026-11-09')->get();
    $leaveRow = $rows->firstWhere('kind', ShiftTypeKind::Leave);

    expect($rows)->toHaveCount(2)
        ->and($rows->contains('id', $work->id))->toBeTrue()
        ->and($leaveRow?->isHalfDayLeave())->toBeTrue()
        ->and($request->replaced_shifts)->toBe([]);

    $balance = app(WorkerLeaveBalanceAction::class)->handle($tenant, [(int) $worker->id], 2026)[(int) $worker->id];
    expect($balance->approvedHalves)->toBe(1);
});

it('vervangt bij een hele dag verlof nog altijd de werkdienst', function () {
    [$tenant, $admin, $worker] = halfDayWorld();
    halfDayWork($tenant, $worker, '2026-11-09');

    $request = app(RequestAbsenceAction::class)->handle(
        $tenant,
        $worker,
        new RequestAbsenceData(ShiftTypeKind::Leave, '2026-11-09', '2026-11-09'),
    );
    app(DecideAbsenceRequestAction::class)->handle($tenant, $request, new DecideAbsenceRequestData(true, ''), $admin);

    $rows = PlannedShift::query()->where('worker_id', $worker->id)->whereDate('work_date', '2026-11-09')->get();
    expect($rows)->toHaveCount(1)
        ->and($rows->first()->kind)->toBe(ShiftTypeKind::Leave)
        ->and($rows->first()->day_portion)->toBeNull();
});

it('geeft een dagsaldo van 0 bij een gewerkte voormiddag en een halve dag verlof', function () {
    [$tenant, $admin, $worker] = halfDayWorld();
    halfDayWork($tenant, $worker, '2026-11-09');
    halfDayApprove($tenant, $admin, $worker, '2026-11-09');
    halfDayClocked($tenant, $worker, '2026-11-09 08:00:00', '2026-11-09 12:00:00');

    $days = app(WorkerRecupBalanceAction::class)->days(
        $tenant,
        $worker,
        11,
        CarbonImmutable::parse('2026-11-09 18:00:00'),
    )['days'];
    $day = collect($days)->firstWhere('date', '2026-11-09');

    expect($day['worked'])->toBe(240)
        ->and($day['planned'])->toBe(-240)
        ->and($day['net'])->toBe(0);
});

it('telt bij een glijdienst met een halve dag verlof de helft van de te presteren minuten', function () {
    [$tenant, , $worker, $leave] = halfDayWorld();
    $glide = halfDayWork($tenant, $worker, '2026-11-10', [
        'start_time' => '07:00',
        'end_time' => '19:00',
        'break_minutes' => 30,
        'glide_in_start' => '07:00',
        'glide_in_end' => '09:00',
        'glide_break_start' => '11:30',
        'glide_break_end' => '14:00',
        'glide_out_start' => '15:00',
        'glide_out_end' => '19:00',
        'planned_minutes' => 456,
    ]);
    halfDayLeaveBlock($tenant, $worker, $leave, '2026-11-10');

    $rows = PlannedShift::query()
        ->where('worker_id', $worker->id)
        ->get(['id', ...ResolvePlannedShiftMinutesAction::COLUMNS])
        ->keyBy('id');

    expect(app(ResolvePlannedShiftMinutesAction::class)->handle((int) $tenant->id, $rows)[$glide->id])->toBe(228);
});

it('telt een vaste dienst helemaal bij een hele dag verlof ernaast en zonder verlof', function () {
    [$tenant, , $worker, $leave] = halfDayWorld();
    $alone = halfDayWork($tenant, $worker, '2026-11-10');
    $withFull = halfDayWork($tenant, $worker, '2026-11-11');
    halfDayLeaveBlock($tenant, $worker, $leave, '2026-11-11', null);

    $rows = PlannedShift::query()
        ->where('worker_id', $worker->id)
        ->get(['id', ...ResolvePlannedShiftMinutesAction::COLUMNS])
        ->keyBy('id');
    $resolved = app(ResolvePlannedShiftMinutesAction::class)->handle((int) $tenant->id, $rows);

    expect($resolved[$alone->id])->toBe(480)
        ->and($resolved[$withFull->id])->toBe(480);
});

it('zet bij intrekken alleen het verlof weg en houdt de werkdienst één keer', function () {
    [$tenant, $admin, $worker] = halfDayWorld();
    $work = halfDayWork($tenant, $worker, '2026-11-10');
    $request = halfDayApprove($tenant, $admin, $worker, '2026-11-10');

    app(CancelAbsenceRequestAction::class)->handle($tenant, $worker, $request);

    $rows = PlannedShift::query()->where('worker_id', $worker->id)->whereDate('work_date', '2026-11-10')->get();
    expect($rows)->toHaveCount(1)
        ->and($rows->first()->id)->toBe($work->id)
        ->and($rows->first()->kind)->toBe(ShiftTypeKind::Work);

    $balance = app(WorkerLeaveBalanceAction::class)->handle($tenant, [(int) $worker->id], 2026)[(int) $worker->id];
    expect($balance->approvedHalves)->toBe(0);
});

it('bewaart het vinkje Halve dag uit de dageditor alleen bij verlof', function () {
    [$tenant, $admin, $worker, $leave] = halfDayWorld();

    app(SavePlannedDayAction::class)->handle(
        $tenant,
        new SavePlannedDayData($worker->id, '2026-11-12', [
            ['shift_type_id' => null, 'start_time' => '08:00', 'end_time' => '12:00', 'half_day' => true],
            ['shift_type_id' => $leave->id, 'half_day' => true],
        ]),
        $admin->id,
    );

    $rows = PlannedShift::query()->where('worker_id', $worker->id)->whereDate('work_date', '2026-11-12')->get();
    $leaveRow = $rows->firstWhere('kind', ShiftTypeKind::Leave);
    $workRow = $rows->firstWhere('kind', ShiftTypeKind::Work);
    expect($leaveRow->isHalfDayLeave())->toBeTrue()
        ->and($workRow->day_portion)->toBeNull();

    // Een save die het vinkje niet meestuurt, laat de halve dag staan.
    app(SavePlannedDayAction::class)->handle(
        $tenant,
        new SavePlannedDayData($worker->id, '2026-11-12', [
            ['id' => $workRow->id, 'shift_type_id' => null, 'start_time' => '08:00', 'end_time' => '12:00'],
            ['id' => $leaveRow->id, 'shift_type_id' => $leave->id],
        ]),
        $admin->id,
    );
    expect($leaveRow->fresh()->isHalfDayLeave())->toBeTrue();

    // Vinkje uit: weer een hele dag.
    app(SavePlannedDayAction::class)->handle(
        $tenant,
        new SavePlannedDayData($worker->id, '2026-11-12', [
            ['id' => $workRow->id, 'shift_type_id' => null, 'start_time' => '08:00', 'end_time' => '12:00'],
            ['id' => $leaveRow->id, 'shift_type_id' => $leave->id, 'half_day' => false],
        ]),
        $admin->id,
    );
    expect($leaveRow->fresh()->day_portion)->toBeNull();
});

it('meldt geen inklok tijdens verlof bij een halve dag, wel bij een hele dag', function () {
    [$tenant, , $worker, $leave] = halfDayWorld();
    Carbon::setTestNow(Carbon::parse('2026-11-09 09:00:00'));
    halfDayWork($tenant, $worker, '2026-11-09');
    $block = halfDayLeaveBlock($tenant, $worker, $leave, '2026-11-09');
    $open = halfDayClocked($tenant, $worker, '2026-11-09 08:00:00', null);

    $collect = app(CollectAbsenceClockInAttentionAction::class);
    expect($collect->handle((int) $tenant->id, collect([$open])))->toHaveCount(0);

    $block->update(['day_portion' => null]);
    expect($collect->handle((int) $tenant->id, collect([$open])))->toHaveCount(1);
});

it('toont geen te vroeg vertrokken in het uurrooster bij een halve dag verlof', function () {
    [$tenant, , $worker, $leave] = halfDayWorld();
    $work = halfDayWork($tenant, $worker, '2026-11-09');
    halfDayClocked($tenant, $worker, '2026-11-09 08:00:00', '2026-11-09 12:00:00');
    $now = Carbon::parse('2026-11-09 18:00:00');
    $compare = app(CompareRosterAttendanceAction::class);
    $key = $worker->id.':2026-11-09';

    $without = $compare->handle((int) $tenant->id, new Collection([$work]), [(int) $worker->id], ['2026-11-09'], $now);
    expect($without[$key]['status'])->toBe(RosterAttendanceStatus::Deviation->value);

    $leaveRow = halfDayLeaveBlock($tenant, $worker, $leave, '2026-11-09');
    $with = $compare->handle((int) $tenant->id, new Collection([$work, $leaveRow]), [(int) $worker->id], ['2026-11-09'], $now);
    expect($with[$key]['status'])->toBe(RosterAttendanceStatus::Ok->value);
});
