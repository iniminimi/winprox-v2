<?php

declare(strict_types=1);

use App\Actions\Time\RequestAbsenceAction;
use App\Actions\Time\SaveWorkerBalanceCheckpointAction;
use App\Actions\Time\WorkerRecupBalanceAction;
use App\Data\Time\RequestAbsenceData;
use App\Data\Time\SaveBalanceCheckpointData;
use App\Enums\BalanceCheckpointReason;
use App\Enums\PlannedShiftStatus;
use App\Enums\ShiftTypeKind;
use App\Livewire\Time\OvertimeIndex;
use App\Models\ClockPoint;
use App\Models\InternalTeam;
use App\Models\PlannedShift;
use App\Models\ShiftType;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Worker;
use App\Models\WorkerWeekdayMinute;
use App\Models\WorkShift;
use App\Support\Tenancy;
use App\Support\Time\WorkDurationFormatter;
use Carbon\Carbon;
use Livewire\Livewire;

afterEach(function () {
    Carbon::setTestNow();
    Tenancy::forget();
});

/**
 * Dinsdag 22 september 2026: gisteren een uur overuren, morgen gepubliceerde recup
 * en volgende dinsdag een open recupaanvraag (456 minuten per weekdag).
 *
 * @return array{0: Tenant, 1: Worker, 2: User}
 */
function overtimeTodaySetup(): array
{
    Carbon::setTestNow(Carbon::parse('2026-09-22 10:00:00'));

    $tenant = Tenant::factory()->create(['has_time_module' => true]);
    Tenancy::actAs($tenant->id);
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id, 'clocks_all_locations' => true]);
    $clockPoint = ClockPoint::factory()->create(['tenant_id' => $tenant->id]);
    $worker = Worker::factory()->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $team->id,
        'weekly_contract_minutes' => 2280,
        'first_name' => 'Nora',
        'last_name' => 'Peeters',
    ]);
    foreach ([1 => 456, 2 => 456, 3 => 456, 4 => 456, 5 => 456, 6 => 0, 7 => 0] as $weekday => $minutes) {
        WorkerWeekdayMinute::query()->create([
            'tenant_id' => $tenant->id,
            'worker_id' => $worker->id,
            'weekday' => $weekday,
            'minutes' => $minutes,
        ]);
    }
    ShiftType::factory()->create([
        'tenant_id' => $tenant->id,
        'kind' => ShiftTypeKind::Recup,
        'is_active' => true,
    ]);

    PlannedShift::factory()->create([
        'tenant_id' => $tenant->id,
        'worker_id' => $worker->id,
        'work_date' => '2026-09-21',
        'kind' => ShiftTypeKind::Work,
        'start_time' => '08:00',
        'end_time' => '16:00',
        'break_minutes' => 0,
        'status' => PlannedShiftStatus::Published,
    ]);
    WorkShift::factory()->closed()->create([
        'tenant_id' => $tenant->id,
        'worker_id' => $worker->id,
        'internal_team_id' => $team->id,
        'clock_in_clock_point_id' => $clockPoint->id,
        'clock_out_clock_point_id' => $clockPoint->id,
        'clock_in_at' => Carbon::parse('2026-09-21 08:00:00'),
        'clock_out_at' => Carbon::parse('2026-09-21 17:00:00'),
        'total_break_minutes' => 0,
    ]);
    PlannedShift::factory()->create([
        'tenant_id' => $tenant->id,
        'worker_id' => $worker->id,
        'work_date' => '2026-09-23',
        'kind' => ShiftTypeKind::Recup,
        'start_time' => null,
        'end_time' => null,
        'status' => PlannedShiftStatus::Published,
    ]);
    app(RequestAbsenceAction::class)->handle(
        $tenant,
        $worker,
        new RequestAbsenceData(ShiftTypeKind::Recup, '2026-09-29', '2026-09-29'),
    );

    $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id]);

    return [$tenant, $worker, $admin];
}

it('toont bij Vandaag het saldo zonder de recup die nog moet komen', function () {
    [$tenant, $worker, $admin] = overtimeTodaySetup();

    $row = app(WorkerRecupBalanceAction::class)->overview($tenant, [(int) $worker->id])[(int) $worker->id];

    expect($row['today'])->toBe(60)
        ->and($row['total'])->toBe(60 - 456 - 456);

    $this->actingAs($admin)
        ->get(route('time.overtime.index'))
        ->assertOk()
        ->assertSeeInOrder([
            __('time.overtime.worker'),
            __('time.overtime.today'),
            __('time.overtime.total'),
            'Nora Peeters',
            WorkDurationFormatter::signed(60),
            WorkDurationFormatter::signed(60 - 912),
        ], false);

    $token = $admin->createToken('balance', ['time:read'])->plainTextToken;
    $this->withToken($token)
        ->getJson("/api/v1/time/workers/{$worker->id}/balance-checkpoints")
        ->assertOk()
        ->assertJsonPath('data.balance_minutes', 60 - 912)
        ->assertJsonPath('data.balance_today_minutes', 60);
});

it('toont een streepje bij Vandaag als het ijkpunt na vandaag ligt', function () {
    [$tenant, $worker, $admin] = overtimeTodaySetup();
    app(SaveWorkerBalanceCheckpointAction::class)->handle(
        $tenant,
        new SaveBalanceCheckpointData((int) $worker->id, '2026-09-25', BalanceCheckpointReason::Start, 750, null),
        null,
    );

    $row = app(WorkerRecupBalanceAction::class)->overview($tenant, [(int) $worker->id])[(int) $worker->id];

    // Vanaf de start telt alleen de aanvraag van 29 september.
    expect($row['today'])->toBeNull()
        ->and($row['total'])->toBe(750 - 456);

    $this->actingAs($admin)
        ->get(route('time.overtime.index'))
        ->assertOk()
        ->assertSeeInOrder(['Nora Peeters', '—', WorkDurationFormatter::signed(750 - 456)], false);
});

it('legt het saldo van Vandaag uit per maand en per dag', function () {
    [$tenant, $worker, $admin] = overtimeTodaySetup();
    PlannedShift::factory()->create([
        'tenant_id' => $tenant->id,
        'worker_id' => $worker->id,
        'work_date' => '2026-08-03',
        'kind' => ShiftTypeKind::Work,
        'start_time' => '08:00',
        'end_time' => '16:00',
        'break_minutes' => 0,
        'status' => PlannedShiftStatus::Published,
    ]);
    WorkShift::factory()->closed()->create([
        'tenant_id' => $tenant->id,
        'worker_id' => $worker->id,
        'internal_team_id' => $worker->internal_team_id,
        'clock_in_clock_point_id' => ClockPoint::query()->value('id'),
        'clock_out_clock_point_id' => ClockPoint::query()->value('id'),
        'clock_in_at' => Carbon::parse('2026-08-03 08:00:00'),
        'clock_out_at' => Carbon::parse('2026-08-03 17:00:00'),
        'total_break_minutes' => 0,
    ]);

    $action = app(WorkerRecupBalanceAction::class);
    $overview = $action->untilToday($tenant, $worker);
    $row = $action->overview($tenant, [(int) $worker->id])[(int) $worker->id];

    expect($overview['start'])->toBe(0)
        ->and($overview['checkpoint'])->toBeNull()
        ->and($overview['months'])->toBe([
            ['month' => 8, 'worked' => 540, 'planned' => -480, 'recup' => 0, 'net' => 60, 'balance' => 60],
        ])
        ->and($overview['days'])->toBe([
            ['date' => '2026-09-21', 'worked' => 540, 'planned' => -480, 'recup' => 0, 'net' => 60, 'balance' => 120],
        ])
        // De eindregel is de kolom Vandaag; de recup die nog komt staat er alleen ter info.
        ->and($overview['today'])->toBe($row['today'])
        ->and($overview['today'])->toBe(120)
        ->and($overview['future'])->toBe(-912)
        ->and($overview['today'] + $overview['future'])->toBe($row['total']);

    Livewire::actingAs($admin)
        ->test(OvertimeIndex::class)
        ->assertSee('openToday('.$worker->id.')', false)
        ->call('openToday', (int) $worker->id)
        ->assertSee(__('time.overtime.until_today.title', ['name' => 'Nora Peeters']), false)
        ->assertSeeInOrder([
            __('time.overtime.until_today.start', ['year' => 2026]),
            WorkDurationFormatter::signed(120),
            __('time.overtime.until_today.future'),
            __('time.overtime.until_today.total'),
        ], false)
        ->assertSee(WorkDurationFormatter::signed(-912), false)
        ->assertSee(WorkDurationFormatter::signed(120 - 912), false)
        ->call('closeToday')
        ->assertDontSee(__('time.overtime.until_today.future'), false);

    $token = $admin->createToken('balance', ['time:read'])->plainTextToken;
    $this->withToken($token)
        ->getJson("/api/v1/time/workers/{$worker->id}/overtime-today")
        ->assertOk()
        ->assertJsonPath('data.months.0.month', 8)
        ->assertJsonPath('data.months.0.balance_minutes', 60)
        ->assertJsonPath('data.days.0.date', '2026-09-21')
        ->assertJsonPath('data.today_minutes', 120)
        ->assertJsonPath('data.future_recup_minutes', -912)
        ->assertJsonPath('data.total_minutes', 120 - 912);
});

it('maakt een streepje bij Vandaag niet klikbaar', function () {
    [$tenant, $worker, $admin] = overtimeTodaySetup();
    app(SaveWorkerBalanceCheckpointAction::class)->handle(
        $tenant,
        new SaveBalanceCheckpointData((int) $worker->id, '2026-09-25', BalanceCheckpointReason::Start, 750, null),
        null,
    );

    expect(app(WorkerRecupBalanceAction::class)->untilToday($tenant, $worker))
        ->toMatchArray(['today' => null, 'months' => [], 'days' => []]);

    Livewire::actingAs($admin)
        ->test(OvertimeIndex::class)
        ->assertDontSee('openToday(', false)
        ->call('openToday', (int) $worker->id)
        ->assertSet('todayWorkerId', null)
        ->assertDontSee(__('time.overtime.until_today.future'), false);
});
