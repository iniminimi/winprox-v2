<?php

declare(strict_types=1);

use App\Actions\Time\CopyRosterWeeksAction;
use App\Actions\Time\ListRosterCopySourceAbsencesAction;
use App\Data\Time\CopyRosterWeeksData;
use App\Enums\AbsenceRequestStatus;
use App\Enums\PlannedShiftStatus;
use App\Enums\ShiftTypeKind;
use App\Http\Requests\Time\CopyWeekRequest;
use App\Livewire\Time\RosterIndex;
use App\Models\AbsenceRequest;
use App\Models\InternalTeam;
use App\Models\PlannedShift;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Worker;
use App\Support\Tenancy;
use Carbon\Carbon;
use Illuminate\Support\Facades\Validator;
use Livewire\Livewire;

afterEach(fn () => Tenancy::forget());

function copyRangeTenant(): array
{
    $tenant = Tenant::factory()->create(['has_time_module' => true]);
    Tenancy::actAs($tenant->id);
    $admin = User::factory()->create([
        'tenant_id' => $tenant->id,
        'role' => User::ROLE_ADMIN,
    ]);
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    $worker = Worker::factory()->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $team->id,
        'is_active' => true,
    ]);

    return [$tenant, $admin, $worker];
}

function copyRangeBlock(
    Tenant $tenant,
    Worker $worker,
    string $date,
    string $start = '07:00',
    string $end = '15:00',
    ShiftTypeKind $kind = ShiftTypeKind::Work,
): PlannedShift {
    return PlannedShift::query()->create([
        'tenant_id' => $tenant->id,
        'worker_id' => $worker->id,
        'work_date' => $date,
        'status' => PlannedShiftStatus::Published,
        'kind' => $kind,
        'start_time' => $kind === ShiftTypeKind::Work ? $start : null,
        'end_time' => $kind === ShiftTypeKind::Work ? $end : null,
        'break_minutes' => 0,
    ]);
}

it('kopieert een bronweek naar meerdere opeenvolgende weken', function () {
    [$tenant, $admin, $worker] = copyRangeTenant();
    $week = now()->addWeek()->startOfWeek(Carbon::MONDAY)->toDateString();
    $target = Carbon::parse($week)->addWeek()->toDateString();

    $noted = copyRangeBlock($tenant, $worker, $week);
    $noted->update(['description' => 'Mag niet meekopiëren']);
    copyRangeBlock($tenant, $worker, Carbon::parse($week)->addDays(2)->toDateString(), '18:00', '20:00');
    copyRangeBlock($tenant, $worker, Carbon::parse($week)->addDay()->toDateString(), '00:00', '00:00', ShiftTypeKind::Sick);

    $report = app(CopyRosterWeeksAction::class)->handle(
        $tenant,
        new CopyRosterWeeksData($week, $target, 3, [$worker->id]),
        $admin->id,
    );

    expect($report['created_total'])->toBe(6)
        ->and(array_column($report['weeks'], 'status'))->toBe([
            CopyRosterWeeksAction::STATUS_OK,
            CopyRosterWeeksAction::STATUS_OK,
            CopyRosterWeeksAction::STATUS_OK,
        ]);

    for ($i = 1; $i <= 3; $i++) {
        $weekStart = Carbon::parse($week)->addWeeks($i);
        expect(
            PlannedShift::where('worker_id', $worker->id)
                ->where('kind', ShiftTypeKind::Work->value)
                ->whereBetween('work_date', [$weekStart->toDateString(), $weekStart->copy()->addDays(6)->toDateString()])
                ->where('status', PlannedShiftStatus::Draft->value)
                ->count(),
        )->toBe(2);
        expect(
            PlannedShift::where('worker_id', $worker->id)
                ->where('kind', ShiftTypeKind::Sick->value)
                ->whereBetween('work_date', [$weekStart->toDateString(), $weekStart->copy()->addDays(6)->toDateString()])
                ->count(),
        )->toBe(0);
    }

    // Notities zijn datumgebonden en worden niet meegekopieerd.
    expect(
        PlannedShift::where('worker_id', $worker->id)
            ->whereDate('work_date', $target)
            ->value('description'),
    )->toBeNull();
});

it('slaat een niet-lege doelweek over zonder de andere weken te blokkeren', function () {
    [$tenant, $admin, $worker] = copyRangeTenant();
    $week = now()->addWeek()->startOfWeek(Carbon::MONDAY)->toDateString();
    $target = Carbon::parse($week)->addWeek()->toDateString();

    copyRangeBlock($tenant, $worker, $week);
    copyRangeBlock($tenant, $worker, Carbon::parse($week)->addWeek()->toDateString());

    $report = app(CopyRosterWeeksAction::class)->handle(
        $tenant,
        new CopyRosterWeeksData($week, $target, 2, [$worker->id]),
        $admin->id,
    );

    expect($report['weeks'][0]['status'])->toBe(CopyRosterWeeksAction::STATUS_OCCUPIED)
        ->and($report['weeks'][0]['created'])->toBe(0)
        ->and($report['weeks'][1]['status'])->toBe(CopyRosterWeeksAction::STATUS_OK)
        ->and($report['weeks'][1]['created'])->toBe(1)
        ->and($report['created_total'])->toBe(1);
});

it('slaat shifts over die op een goedgekeurde afwezigheidsdag vallen', function () {
    [$tenant, $admin, $worker] = copyRangeTenant();
    $week = now()->addWeek()->startOfWeek(Carbon::MONDAY)->toDateString();
    $target = Carbon::parse($week)->addWeek()->toDateString();
    $wednesday = Carbon::parse($week)->addDays(2)->toDateString();

    copyRangeBlock($tenant, $worker, $week);
    copyRangeBlock($tenant, $worker, $wednesday, '18:00', '20:00');

    AbsenceRequest::factory()->create([
        'tenant_id' => $tenant->id,
        'worker_id' => $worker->id,
        'kind' => ShiftTypeKind::Leave,
        'date_from' => Carbon::parse($wednesday)->addWeek()->toDateString(),
        'date_to' => Carbon::parse($wednesday)->addWeek()->toDateString(),
        'status' => AbsenceRequestStatus::Approved,
    ]);

    $report = app(CopyRosterWeeksAction::class)->handle(
        $tenant,
        new CopyRosterWeeksData($week, $target, 1, [$worker->id]),
        $admin->id,
    );

    $weekReport = $report['weeks'][0];
    expect($weekReport['status'])->toBe(CopyRosterWeeksAction::STATUS_OK)
        ->and($weekReport['created'])->toBe(1)
        ->and($weekReport['skipped'])->toHaveCount(1)
        ->and($weekReport['skipped'][0]['reason'])->toBe('absence')
        ->and($weekReport['skipped'][0]['date'])->toBe(Carbon::parse($wednesday)->addWeek()->toDateString())
        ->and($weekReport['skipped'][0]['label'])->toBe('18:00-20:00');
});

it('rapporteert de bronweek als doelweek', function () {
    [$tenant, $admin, $worker] = copyRangeTenant();
    $week = now()->addWeek()->startOfWeek(Carbon::MONDAY)->toDateString();
    copyRangeBlock($tenant, $worker, $week);

    $report = app(CopyRosterWeeksAction::class)->handle(
        $tenant,
        new CopyRosterWeeksData($week, $week, 2, [$worker->id]),
        $admin->id,
    );

    expect($report['weeks'][0]['status'])->toBe(CopyRosterWeeksAction::STATUS_SAME_WEEK)
        ->and($report['weeks'][1]['status'])->toBe(CopyRosterWeeksAction::STATUS_OK)
        ->and($report['created_total'])->toBe(1);
});

it('herhaalt een cyclus van meerdere bronweken in volgorde', function () {
    [$tenant, $admin, $worker] = copyRangeTenant();
    $week = now()->addWeek()->startOfWeek(Carbon::MONDAY)->toDateString();

    // Cyclus van 3 weken: vroeg, laat, dag (telkens op maandag).
    copyRangeBlock($tenant, $worker, $week, '06:00', '14:00');
    copyRangeBlock($tenant, $worker, Carbon::parse($week)->addWeek()->toDateString(), '12:00', '20:00');
    copyRangeBlock($tenant, $worker, Carbon::parse($week)->addWeeks(2)->toDateString(), '08:00', '16:00');

    $target = Carbon::parse($week)->addWeeks(3)->toDateString();
    $report = app(CopyRosterWeeksAction::class)->handle(
        $tenant,
        new CopyRosterWeeksData($week, $target, 6, [$worker->id], 3),
        $admin->id,
    );

    expect($report['created_total'])->toBe(6);

    $starts = [];
    for ($i = 3; $i < 9; $i++) {
        $starts[] = substr((string) PlannedShift::where('worker_id', $worker->id)
            ->whereDate('work_date', Carbon::parse($week)->addWeeks($i)->toDateString())
            ->value('start_time'), 0, 5);
    }

    expect($starts)->toBe(['06:00', '12:00', '08:00', '06:00', '12:00', '08:00']);
});

it('houdt de fase van de cyclus aan als de doelweek later begint', function () {
    [$tenant, $admin, $worker] = copyRangeTenant();
    $week = now()->addWeek()->startOfWeek(Carbon::MONDAY)->toDateString();

    copyRangeBlock($tenant, $worker, $week, '06:00', '14:00');
    copyRangeBlock($tenant, $worker, Carbon::parse($week)->addWeek()->toDateString(), '12:00', '20:00');

    // Week 5 na de start valt in de cyclus van 2 op de tweede bronweek.
    $target = Carbon::parse($week)->addWeeks(5)->toDateString();
    app(CopyRosterWeeksAction::class)->handle(
        $tenant,
        new CopyRosterWeeksData($week, $target, 1, [$worker->id], 2),
        $admin->id,
    );

    expect(substr((string) PlannedShift::where('worker_id', $worker->id)
        ->whereDate('work_date', $target)
        ->value('start_time'), 0, 5))->toBe('12:00');
});

it('slaat doelweken binnen de bronweken over', function () {
    [$tenant, $admin, $worker] = copyRangeTenant();
    $week = now()->addWeek()->startOfWeek(Carbon::MONDAY)->toDateString();

    copyRangeBlock($tenant, $worker, $week);

    $report = app(CopyRosterWeeksAction::class)->handle(
        $tenant,
        new CopyRosterWeeksData($week, Carbon::parse($week)->addWeek()->toDateString(), 2, [$worker->id], 2),
        $admin->id,
    );

    // Week 2 hoort bij de cyclus, week 3 is weer bronweek 1.
    expect(array_column($report['weeks'], 'status'))->toBe([
        CopyRosterWeeksAction::STATUS_SAME_WEEK,
        CopyRosterWeeksAction::STATUS_OK,
    ])
        ->and(PlannedShift::where('worker_id', $worker->id)->count())->toBe(2);
});

it('kopieert per uitvoerder zijn eigen rij in een cyclus', function () {
    [$tenant, $admin, $worker] = copyRangeTenant();
    $other = Worker::factory()->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $worker->internal_team_id,
        'is_active' => true,
    ]);
    $week = now()->addWeek()->startOfWeek(Carbon::MONDAY)->toDateString();

    // Deeltijder werkt alleen op dinsdag; de andere op maandag.
    copyRangeBlock($tenant, $worker, $week, '06:00', '14:00');
    copyRangeBlock($tenant, $other, Carbon::parse($week)->addDay()->toDateString(), '12:00', '20:00');
    copyRangeBlock($tenant, $worker, Carbon::parse($week)->addWeek()->toDateString(), '12:00', '20:00');
    copyRangeBlock($tenant, $other, Carbon::parse($week)->addWeek()->addDay()->toDateString(), '06:00', '14:00');

    $target = Carbon::parse($week)->addWeeks(2);
    app(CopyRosterWeeksAction::class)->handle(
        $tenant,
        new CopyRosterWeeksData($week, $target->toDateString(), 2, [$worker->id, $other->id], 2),
        $admin->id,
    );

    expect(PlannedShift::where('worker_id', $other->id)->whereDate('work_date', $target->toDateString())->exists())->toBeFalse()
        ->and(substr((string) PlannedShift::where('worker_id', $other->id)
            ->whereDate('work_date', $target->copy()->addDay()->toDateString())->value('start_time'), 0, 5))->toBe('12:00')
        ->and(substr((string) PlannedShift::where('worker_id', $worker->id)
            ->whereDate('work_date', $target->copy()->addWeek()->toDateString())->value('start_time'), 0, 5))->toBe('12:00');
});

it('toont afwezigheid in de bronweken die leeg blijft in elke herhaling', function () {
    [$tenant, $admin, $worker] = copyRangeTenant();
    $week = now()->addWeek()->startOfWeek(Carbon::MONDAY)->toDateString();

    copyRangeBlock($tenant, $worker, $week);
    copyRangeBlock($tenant, $worker, Carbon::parse($week)->addWeek()->addDays(2)->toDateString(), kind: ShiftTypeKind::Leave);
    // Buiten de cyclus van 2 weken: telt niet.
    copyRangeBlock($tenant, $worker, Carbon::parse($week)->addWeeks(2)->toDateString(), kind: ShiftTypeKind::Leave);

    $result = app(ListRosterCopySourceAbsencesAction::class)->handle((int) $tenant->id, $week, 2, [$worker->id]);

    expect($result['total'])->toBe(1)
        ->and($result['items'][0]['date'])->toBe(Carbon::parse($week)->addWeek()->addDays(2)->toDateString())
        ->and($result['items'][0]['code'])->toBe('LEAVE');
});

it('weigert een cyclus langer dan 12 weken', function () {
    $validator = Validator::make([
        'source_week_start' => '2027-01-04',
        'target_week_start' => '2027-03-29',
        'weeks' => 4,
        'cycle_weeks' => 13,
        'worker_ids' => [1],
    ], CopyWeekRequest::rulesFor());

    expect($validator->fails())->toBeTrue()
        ->and($validator->errors()->has('cycle_weeks'))->toBeTrue();
});

it('toont in het venster de bronweken van de cyclus en kopieert met die cyclus', function () {
    [$tenant, $admin, $worker] = copyRangeTenant();
    $week = now()->addWeek()->startOfWeek(Carbon::MONDAY)->toDateString();

    copyRangeBlock($tenant, $worker, $week, '06:00', '14:00');
    copyRangeBlock($tenant, $worker, Carbon::parse($week)->addWeek()->toDateString(), '12:00', '20:00');
    copyRangeBlock($tenant, $worker, Carbon::parse($week)->addWeek()->addDay()->toDateString(), kind: ShiftTypeKind::Leave);

    $component = Livewire::actingAs($admin)
        ->withQueryParams(['week' => $week, 'team' => $worker->internal_team_id])
        ->test(RosterIndex::class)
        ->call('openCopyModal')
        ->assertSet('copyCycleWeeks', 1)
        ->assertSet('copyTargetWeek', Carbon::parse($week)->addWeek()->toDateString())
        ->set('copyCycleWeeks', 2)
        ->assertSet('copyTargetWeek', Carbon::parse($week)->addWeeks(2)->toDateString())
        ->assertSet('copySourceTo', Carbon::parse($week)->addWeeks(2)->subDay()->toDateString())
        ->assertSee(__('time.schedule.copy.source_absence_intro'), false)
        ->set('copyWeekCount', 2)
        ->call('copyWeeks')
        ->assertSet('copyError', '');

    expect(substr((string) PlannedShift::where('worker_id', $worker->id)
        ->whereDate('work_date', Carbon::parse($week)->addWeeks(3)->toDateString())
        ->value('start_time'), 0, 5))->toBe('12:00');
});

it('biedt werkcyclus herhalen ook in de maandweergave, vanaf de eerste volledige week', function () {
    [$tenant, $admin, $worker] = copyRangeTenant();
    // De bron is de eerste volledige week van de getoonde maand.
    $month = now()->addMonth()->startOfMonth();
    $firstMonday = $month->copy()->startOfWeek(Carbon::MONDAY);
    if ($firstMonday->lt($month)) {
        $firstMonday->addWeek();
    }
    copyRangeBlock($tenant, $worker, $firstMonday->toDateString(), '06:00', '14:00');

    $target = $firstMonday->copy()->addWeek()->toDateString();

    Livewire::actingAs($admin)
        ->withQueryParams(['week' => $month->toDateString(), 'view' => 'month', 'team' => $worker->internal_team_id])
        ->test(RosterIndex::class)
        ->assertSee(__('time.schedule.copy.button'), false)
        ->call('openCopyModal')
        ->assertSet('showCopyModal', true)
        ->assertSet('copySourceWeek', $firstMonday->toDateString())
        ->assertSet('copyTargetWeek', $target)
        ->set('copySourceWeek', $firstMonday->copy()->addDays(2)->toDateString())
        ->assertSet('copySourceWeek', $firstMonday->toDateString())
        ->call('copyWeeks')
        ->assertSet('copyError', '');

    expect(PlannedShift::where('worker_id', $worker->id)->whereDate('work_date', $target)->exists())->toBeTrue();
});
