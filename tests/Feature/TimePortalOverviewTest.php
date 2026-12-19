<?php

declare(strict_types=1);

use App\Actions\Time\ShowWorkerOverviewAction;
use App\Actions\Time\WorkerRecupBalanceAction;
use App\Enums\BalanceCheckpointReason;
use App\Enums\PlannedShiftStatus;
use App\Enums\ShiftTypeKind;
use App\Livewire\Public\TimePortal;
use App\Models\ClockPoint;
use App\Models\InternalTeam;
use App\Models\PlannedShift;
use App\Models\ShiftType;
use App\Models\Tenant;
use App\Models\Worker;
use App\Models\WorkerBalanceCheckpoint;
use App\Models\WorkerLeaveEntitlement;
use App\Models\WorkShift;
use App\Support\Tenancy;
use App\Support\Time\WorkDurationFormatter;
use Carbon\Carbon;
use Livewire\Livewire;

beforeEach(fn () => Carbon::setTestNow(Carbon::parse('2026-12-19 10:00:00')));

afterEach(function () {
    Carbon::setTestNow();
    Tenancy::forget();
});

/** De cijfers van het voorbeeld: ijkpunt 14-12, drie gewerkte dagen, 4 uur recup op 22-12. */
function overviewSetup(): array
{
    $tenant = Tenant::factory()->create(['has_time_module' => true]);
    Tenancy::actAs($tenant->id);
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id, 'clocks_all_locations' => true]);
    $clockPoint = ClockPoint::factory()->create(['tenant_id' => $tenant->id, 'qr_token' => 'overview-'.$tenant->id]);
    $worker = Worker::factory()->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $team->id,
        'first_name' => 'Jan',
        'last_name' => 'Janssen',
        'field_icon_slug' => 'heart',
    ]);
    WorkerBalanceCheckpoint::factory()->create([
        'tenant_id' => $tenant->id,
        'worker_id' => $worker->id,
        'reason' => BalanceCheckpointReason::Start,
    ]);
    foreach (['2026-12-16' => '16:20', '2026-12-17' => '16:03', '2026-12-18' => '21:02'] as $date => $out) {
        overviewPlan($worker, $date, ShiftTypeKind::Work, ['start_time' => '08:00', 'end_time' => '16:00']);
        WorkShift::factory()->closed()->create([
            'tenant_id' => $tenant->id,
            'worker_id' => $worker->id,
            'internal_team_id' => $team->id,
            'clock_in_clock_point_id' => $clockPoint->id,
            'clock_out_clock_point_id' => $clockPoint->id,
            'clock_in_at' => Carbon::parse($date.' 08:00'),
            'clock_out_at' => Carbon::parse($date.' '.$out),
            'total_break_minutes' => 0,
        ]);
    }
    overviewPlan($worker, '2026-12-22', ShiftTypeKind::Recup, ['start_time' => '08:00', 'end_time' => '12:00']);

    return [$tenant, $worker, $clockPoint];
}

function overviewPlan(Worker $worker, string $date, ShiftTypeKind $kind, array $extra = []): void
{
    PlannedShift::factory()->create([
        'tenant_id' => $worker->tenant_id,
        'worker_id' => $worker->id,
        'work_date' => $date,
        'kind' => $kind,
        'start_time' => null,
        'end_time' => null,
        'break_minutes' => 0,
        'status' => PlannedShiftStatus::Published,
        ...$extra,
    ]);
}

function signInOverviewWorker(ClockPoint $clockPoint): mixed
{
    return Livewire::test(TimePortal::class, ['token' => $clockPoint->qr_token])
        ->set('first_name', 'Jan')
        ->set('last_name', 'Janssen')
        ->call('identifyWorker')
        ->set('sign_in_icon_slug', 'heart')
        ->call('signInWithIcon');
}

it('toont dezelfde uren en recup als Vandaag en Totaal bij Overuren', function () {
    [$tenant, $worker] = overviewSetup();

    $overview = app(ShowWorkerOverviewAction::class)->handle($tenant, $worker);
    $desktop = app(WorkerRecupBalanceAction::class)->overview($tenant, [$worker->id])[$worker->id];

    expect($overview->overtime['today'])->toBe(325)->toBe($desktop['today'])
        ->and($overview->overtime['future'])->toBe(-240)
        ->and($overview->overtime['total'])->toBe(85)->toBe($desktop['total']);
});

it('telt ziekte en andere afwezigheden van dit jaar, per datum hoogstens één dag', function () {
    [$tenant, $worker] = overviewSetup();
    $type = ShiftType::factory()->create(['tenant_id' => $tenant->id, 'kind' => ShiftTypeKind::Other, 'label' => 'Klein verlet']);
    $colleague = Worker::factory()->create(['tenant_id' => $tenant->id, 'internal_team_id' => $worker->internal_team_id]);

    overviewPlan($worker, '2025-12-31', ShiftTypeKind::Sick);
    overviewPlan($worker, '2026-03-06', ShiftTypeKind::Sick);
    overviewPlan($worker, '2026-03-07', ShiftTypeKind::Sick);
    overviewPlan($worker, '2026-03-07', ShiftTypeKind::Sick, ['start_time' => '08:00', 'end_time' => '12:00']);
    overviewPlan($worker, '2026-03-09', ShiftTypeKind::Sick, ['start_time' => '08:00', 'end_time' => '12:00']);
    overviewPlan($worker, '2026-03-10', ShiftTypeKind::Sick, ['status' => PlannedShiftStatus::Draft]);
    overviewPlan($worker, '2026-04-01', ShiftTypeKind::Other, ['shift_type_id' => $type->id]);
    overviewPlan($colleague, '2026-03-11', ShiftTypeKind::Sick);

    $overview = app(ShowWorkerOverviewAction::class)->handle($tenant, $worker);

    expect($overview->sickHalves)->toBe(5)
        ->and($overview->others)->toBe([['label' => 'Klein verlet', 'halves' => 2]]);
});

it('weigert een uitvoerder van een andere organisatie', function () {
    [, $worker] = overviewSetup();
    $other = Tenant::factory()->create(['has_time_module' => true]);

    app(ShowWorkerOverviewAction::class)->handle($other, $worker);
})->throws(InvalidArgumentException::class, 'worker_tenant_mismatch');

it('toont de kaders en de opbouw op het portaal', function () {
    [$tenant, $worker, $clockPoint] = overviewSetup();
    WorkerLeaveEntitlement::query()->create(['tenant_id' => $tenant->id, 'worker_id' => $worker->id, 'year' => 2026, 'days' => 20]);
    overviewPlan($worker, '2026-05-04', ShiftTypeKind::Leave);
    overviewPlan($worker, '2026-05-05', ShiftTypeKind::Sick);

    signInOverviewWorker($clockPoint)
        ->assertSee(__('time.portal.overview.title'))
        ->call('openHoursBreakdown')
        ->assertSet('hoursBreakdownOpen', false)
        ->call('openHours')
        ->assertSeeInOrder([
            '+'.WorkDurationFormatter::signed(325),
            __('time.portal.overview.days', ['days' => '19']),
            WorkDurationFormatter::signed(85),
            __('time.portal.overview.recup_planned', ['hours' => WorkDurationFormatter::format(240)]),
            __('time.portal.overview.day', ['days' => '1']),
            __('time.portal.overview.clocked_title'),
            '18-12-2026',
        ])
        ->call('openHoursBreakdown')
        ->assertSeeInOrder([
            '14-12',
            WorkDurationFormatter::format(500), '+20min',
            WorkDurationFormatter::format(483), '+3min', '23min',
            WorkDurationFormatter::format(782), '+'.WorkDurationFormatter::format(302),
            __('time.portal.overview.future'), WorkDurationFormatter::format(240),
            __('time.portal.overview.total'), WorkDurationFormatter::signed(85),
        ])
        ->assertDontSee(__('time.portal.overview.clocked_title'))
        ->call('closeHoursBreakdown')
        ->assertSee(__('time.portal.overview.clocked_title'));
});

it('toont zonder verlofrecht geen getal en met een ijkpunt in de toekomst geen opbouw', function () {
    [, $worker, $clockPoint] = overviewSetup();
    WorkerBalanceCheckpoint::query()->where('worker_id', $worker->id)->update(['effective_date' => '2027-01-04']);

    signInOverviewWorker($clockPoint)
        ->call('openHours')
        ->assertSee(__('time.portal.overview.leave_unset'))
        ->call('openHoursBreakdown')
        ->assertSet('hoursBreakdownOpen', false)
        ->assertSee(__('time.portal.overview.clocked_title'));
});

it('houdt Mijn uren zonder uurrooster', function () {
    [$tenant, , $clockPoint] = overviewSetup();
    $tenant->forceFill(['time_roster_enabled' => false])->save();

    signInOverviewWorker($clockPoint)
        ->assertSee(__('time.portal.hours.tile'))
        ->call('openHours')
        ->assertSee(__('time.portal.hours.subtitle'))
        ->assertDontSee(__('time.portal.overview.clocked_title'))
        ->assertDontSeeHtml('data-portal-overview');
});
