<?php

declare(strict_types=1);

use App\Actions\Time\DeleteWorkerBalanceCheckpointAction;
use App\Actions\Time\ResolveWorkerMonthNormAction;
use App\Actions\Time\SaveWorkerBalanceCheckpointAction;
use App\Actions\Time\SummarizeWorkerWeekHoursAction;
use App\Actions\Time\WorkerRecupBalanceAction;
use App\Data\Time\SaveBalanceCheckpointData;
use App\Enums\BalanceCheckpointReason;
use App\Enums\PlannedShiftStatus;
use App\Enums\ShiftTypeKind;
use App\Livewire\Time\OvertimeBatch;
use App\Livewire\Time\OvertimeIndex;
use App\Models\AuditLog;
use App\Models\ClockPoint;
use App\Models\InternalTeam;
use App\Models\PlannedShift;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WebhookEndpoint;
use App\Models\Worker;
use App\Models\WorkerBalanceCheckpoint;
use App\Models\WorkerWeekdayMinute;
use App\Models\WorkShift;
use App\Support\Tenancy;
use App\Support\Time\WorkDurationFormatter;
use Carbon\Carbon;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

afterEach(function () {
    Carbon::setTestNow();
    Tenancy::forget();
});

/**
 * @return array{0: Tenant, 1: ClockPoint, 2: Worker, 3: User}
 */
function checkpointTenant(string $now = '2026-12-10 10:00:00'): array
{
    Carbon::setTestNow(Carbon::parse($now));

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
    $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id]);

    return [$tenant, $clockPoint, $worker, $admin];
}

function checkpointWorked(Tenant $tenant, Worker $worker, ClockPoint $clockPoint, string $in, string $out): void
{
    WorkShift::factory()->closed()->create([
        'tenant_id' => $tenant->id,
        'worker_id' => $worker->id,
        'internal_team_id' => $worker->internal_team_id,
        'clock_in_clock_point_id' => $clockPoint->id,
        'clock_out_clock_point_id' => $clockPoint->id,
        'clock_in_at' => Carbon::parse($in),
        'clock_out_at' => Carbon::parse($out),
        'total_break_minutes' => 0,
    ]);
}

function checkpointPlanned(Tenant $tenant, Worker $worker, string $date): void
{
    PlannedShift::factory()->create([
        'tenant_id' => $tenant->id,
        'worker_id' => $worker->id,
        'work_date' => $date,
        'kind' => ShiftTypeKind::Work,
        'start_time' => '08:00',
        'end_time' => '16:00',
        'break_minutes' => 0,
        'status' => PlannedShiftStatus::Published,
    ]);
}

function checkpointSave(Tenant $tenant, Worker $worker, string $date, BalanceCheckpointReason $reason, int $minutes, ?int $actor = null): WorkerBalanceCheckpoint
{
    return app(SaveWorkerBalanceCheckpointAction::class)->handle(
        $tenant,
        new SaveBalanceCheckpointData((int) $worker->id, $date, $reason, $minutes, null),
        $actor,
    );
}

it('toont vóór een toekomstige start alleen het beginsaldo', function () {
    [$tenant, $clockPoint, $worker] = checkpointTenant();
    checkpointPlanned($tenant, $worker, '2026-12-07');
    checkpointWorked($tenant, $worker, $clockPoint, '2026-12-08 08:00:00', '2026-12-08 10:00:00');

    expect(app(WorkerRecupBalanceAction::class)->handle($tenant, $worker))->toBe(-480 + 120);

    checkpointSave($tenant, $worker, '2026-12-14', BalanceCheckpointReason::Start, 750);

    expect(app(WorkerRecupBalanceAction::class)->handle($tenant, $worker))->toBe(750);
});

it('telt vanaf de start verder en negeert wat ervoor ligt', function () {
    [$tenant, $clockPoint, $worker] = checkpointTenant('2026-12-16 18:00:00');
    checkpointPlanned($tenant, $worker, '2026-12-11');
    checkpointPlanned($tenant, $worker, '2026-12-14');
    checkpointWorked($tenant, $worker, $clockPoint, '2026-12-14 08:00:00', '2026-12-14 17:00:00');
    checkpointSave($tenant, $worker, '2026-12-14', BalanceCheckpointReason::Start, -90);

    $overview = app(WorkerRecupBalanceAction::class)->overview($tenant, [(int) $worker->id])[(int) $worker->id];

    expect($overview['total'])->toBe(-90 + 60)
        ->and($overview['carry'])->toBe(-90)
        ->and($overview['months'][12])->toBe(60)
        ->and($overview['checkpoint']?->reason)->toBe(BalanceCheckpointReason::Start);
});

it('zet een uitbetaling als nieuw ijkpunt en onthoudt het oude saldo', function () {
    [$tenant, $clockPoint, $worker, $admin] = checkpointTenant('2027-02-03 12:00:00');
    checkpointSave($tenant, $worker, '2026-12-14', BalanceCheckpointReason::Start, 600);
    checkpointPlanned($tenant, $worker, '2027-01-12');
    checkpointWorked($tenant, $worker, $clockPoint, '2027-01-12 08:00:00', '2027-01-12 18:00:00');

    $payout = checkpointSave($tenant, $worker, '2027-02-01', BalanceCheckpointReason::Payout, 0, (int) $admin->id);

    expect($payout->calculated_minutes)->toBe(720)
        ->and(app(WorkerRecupBalanceAction::class)->handle($tenant, $worker))->toBe(0)
        ->and(WorkerBalanceCheckpoint::query()->count())->toBe(2)
        ->and(AuditLog::query()->where('action', 'time.balance_checkpoint.saved')->where('user_id', $admin->id)->exists())->toBeTrue();

    app(DeleteWorkerBalanceCheckpointAction::class)->handle($tenant, $payout, (int) $admin->id);

    expect(app(WorkerRecupBalanceAction::class)->handle($tenant, $worker))->toBe(720)
        ->and(AuditLog::query()->where('action', 'time.balance_checkpoint.deleted')->exists())->toBeTrue();
});

it('zet het saldo niet op nul bij de jaarwissel', function () {
    [$tenant, $clockPoint, $worker] = checkpointTenant('2027-01-05 12:00:00');
    checkpointSave($tenant, $worker, '2026-12-14', BalanceCheckpointReason::Start, 300);
    checkpointPlanned($tenant, $worker, '2026-12-15');
    checkpointWorked($tenant, $worker, $clockPoint, '2026-12-15 08:00:00', '2026-12-15 17:00:00');

    $overview = app(WorkerRecupBalanceAction::class)->overview($tenant, [(int) $worker->id])[(int) $worker->id];

    expect($overview['carry'])->toBe(360)
        ->and(array_sum($overview['months']))->toBe(0)
        ->and($overview['total'])->toBe(360);
});

it('weigert een tweede start en een ijkpunt op of vóór de start', function () {
    [$tenant, , $worker] = checkpointTenant();
    checkpointSave($tenant, $worker, '2026-12-14', BalanceCheckpointReason::Start, 0);

    expect(fn () => checkpointSave($tenant, $worker, '2026-12-20', BalanceCheckpointReason::Start, 0))
        ->toThrow(ValidationException::class);
    expect(fn () => checkpointSave($tenant, $worker, '2026-12-14', BalanceCheckpointReason::Payout, 0))
        ->toThrow(ValidationException::class);
    expect(fn () => checkpointSave($tenant, $worker, '2026-12-01', BalanceCheckpointReason::Correction, 0))
        ->toThrow(ValidationException::class);

    checkpointSave($tenant, $worker, '2026-12-14', BalanceCheckpointReason::Start, 120);
    expect(WorkerBalanceCheckpoint::query()->sole()->balance_minutes)->toBe(120);
});

it('weigert een uitvoerder van een andere organisatie', function () {
    [$tenant] = checkpointTenant();
    $other = Tenant::factory()->create(['has_time_module' => true]);
    $foreign = Worker::factory()->create(['tenant_id' => $other->id]);

    expect(fn () => checkpointSave($tenant, $foreign, '2026-12-14', BalanceCheckpointReason::Start, 0))
        ->toThrow(InvalidArgumentException::class);
});

it('telt de maandnorm en weeknorm pas vanaf de start uurregistratie', function () {
    [$tenant, , $worker] = checkpointTenant('2026-02-02 10:00:00');
    foreach ([1 => 456, 2 => 456, 3 => 456, 4 => 456, 5 => 456, 6 => 0, 7 => 0] as $weekday => $minutes) {
        WorkerWeekdayMinute::query()->create([
            'tenant_id' => $tenant->id,
            'worker_id' => $worker->id,
            'weekday' => $weekday,
            'minutes' => $minutes,
        ]);
    }

    $full = app(ResolveWorkerMonthNormAction::class)->handle((int) $tenant->id, [(int) $worker->id], '2026-02-01')[(int) $worker->id];
    expect($full->minutes)->toBe(20 * 456);

    checkpointSave($tenant, $worker, '2026-02-25', BalanceCheckpointReason::Start, 0);

    $partial = app(ResolveWorkerMonthNormAction::class)->handle((int) $tenant->id, [(int) $worker->id], '2026-02-01')[(int) $worker->id];
    $before = app(ResolveWorkerMonthNormAction::class)->handle((int) $tenant->id, [(int) $worker->id], '2026-01-01')[(int) $worker->id];
    $week = app(SummarizeWorkerWeekHoursAction::class)->handle((int) $tenant->id, [(int) $worker->id], '2026-02-23')[(int) $worker->id];
    $weekBefore = app(SummarizeWorkerWeekHoursAction::class)->handle((int) $tenant->id, [(int) $worker->id], '2026-02-16')[(int) $worker->id];
    $weekAfter = app(SummarizeWorkerWeekHoursAction::class)->handle((int) $tenant->id, [(int) $worker->id], '2026-03-02')[(int) $worker->id];

    expect($partial->minutes)->toBe(3 * 456)
        ->and($before->minutes)->toBe(0)
        ->and($week->contractMinutes)->toBe(3 * 456)
        ->and($weekBefore->contractMinutes)->toBe(0)
        ->and($weekAfter->contractMinutes)->toBe(2280);
});

it('laat een medewerker het beginsaldo zetten via ijkpunten per locatie', function () {
    [$tenant, , $worker] = checkpointTenant();
    $employee = User::factory()->employee()->create(['tenant_id' => $tenant->id]);

    Livewire::actingAs($employee)
        ->test(OvertimeIndex::class)
        ->assertSee(__('time.balance.batch.open'));

    Livewire::actingAs($employee)
        ->test(OvertimeBatch::class)
        ->dispatch('open-balance-batch')
        ->assertSet('open', true)
        ->set('location', OvertimeBatch::EVERYWHERE)
        ->set('reason', BalanceCheckpointReason::Start->value)
        ->set('date', '2026-12-14')
        ->set('checked.'.$worker->id, true)
        ->set('amounts.'.$worker->id, '−12:30')
        ->call('save')
        ->assertHasNoErrors();

    $checkpoint = WorkerBalanceCheckpoint::query()->sole();
    expect($checkpoint->balance_minutes)->toBe(-750)
        ->and($checkpoint->created_by_user_id)->toBe($employee->id)
        ->and(app(WorkerRecupBalanceAction::class)->handle($tenant, $worker))->toBe(-750);
});

it('toont een fout bij een onleesbaar saldo', function () {
    [$tenant, , $worker, $admin] = checkpointTenant();

    Livewire::actingAs($admin)
        ->test(OvertimeBatch::class)
        ->call('openBatch')
        ->set('location', OvertimeBatch::EVERYWHERE)
        ->set('reason', BalanceCheckpointReason::Start->value)
        ->set('checked.'.$worker->id, true)
        ->set('amounts.'.$worker->id, 'veel')
        ->call('save')
        ->assertHasErrors('amounts.'.$worker->id);

    expect(WorkerBalanceCheckpoint::query()->count())->toBe(0);
});

it('zet, leest en wist ijkpunten via de API', function () {
    [$tenant, , $worker, $admin] = checkpointTenant();
    $token = $admin->createToken('balance', ['time:read', 'time:write'])->plainTextToken;

    $id = $this->withToken($token)
        ->postJson("/api/v1/time/workers/{$worker->id}/balance-checkpoints", [
            'date' => '2026-12-14',
            'reason' => 'start',
            'balance_minutes' => 480,
            'description' => 'Saldo van papier',
        ])
        ->assertCreated()
        ->assertJsonPath('data.balance_minutes', 480)
        ->json('data.id');

    $this->withToken($token)
        ->getJson("/api/v1/time/workers/{$worker->id}/balance-checkpoints")
        ->assertOk()
        ->assertJsonPath('data.balance_minutes', 480)
        ->assertJsonPath('data.checkpoints.0.reason', 'start');

    $this->withToken($token)
        ->postJson("/api/v1/time/workers/{$worker->id}/balance-checkpoints", [
            'date' => '2026-12-20',
            'reason' => 'start',
            'balance_minutes' => 0,
        ])
        ->assertStatus(422);

    $this->withToken($token)
        ->deleteJson("/api/v1/time/balance-checkpoints/{$id}")
        ->assertOk();

    expect(WorkerBalanceCheckpoint::query()->count())->toBe(0)
        ->and(WebhookEndpoint::AVAILABLE_EVENTS)->toContain('time.balance_checkpoint.saved')
        ->and(WebhookEndpoint::AVAILABLE_EVENTS)->toContain('time.balance_checkpoint.deleted');
});

it('leest een saldo uit verschillende schrijfwijzen', function () {
    expect(WorkDurationFormatter::parseSigned('12:30'))->toBe(750)
        ->and(WorkDurationFormatter::parseSigned('-3u15'))->toBe(-195)
        ->and(WorkDurationFormatter::parseSigned('−7,5'))->toBe(-450)
        ->and(WorkDurationFormatter::parseSigned('12'))->toBe(720)
        ->and(WorkDurationFormatter::parseSigned('+2u'))->toBe(120)
        ->and(WorkDurationFormatter::parseSigned('1:75'))->toBeNull()
        ->and(WorkDurationFormatter::parseSigned('veel'))->toBeNull();
});

it('toont onder Begin vanaf welke dag geteld wordt', function () {
    [$tenant, , $worker, $admin] = checkpointTenant('2026-12-15 10:00:00');
    checkpointSave($tenant, $worker, '2026-12-14', BalanceCheckpointReason::Start, 600);

    Livewire::actingAs($admin)
        ->test(OvertimeIndex::class)
        ->assertSeeHtml('wp-overtime-table__since')
        ->assertSee(__('time.overtime.since', ['date' => '14-12']));
});

it('toont per dag gewerkt, gepland, recup en het lopende saldo, ook recup die nog moet komen', function () {
    [$tenant, $clockPoint, $worker, $admin] = checkpointTenant('2026-12-14 18:00:00');
    checkpointSave($tenant, $worker, '2026-12-14', BalanceCheckpointReason::Start, 60);
    checkpointPlanned($tenant, $worker, '2026-12-14');
    checkpointWorked($tenant, $worker, $clockPoint, '2026-12-14 07:55:00', '2026-12-14 17:00:00');
    foreach (['2026-12-16', '2026-12-17'] as $date) {
        PlannedShift::factory()->create([
            'tenant_id' => $tenant->id,
            'worker_id' => $worker->id,
            'work_date' => $date,
            'kind' => ShiftTypeKind::Recup,
            'start_time' => null,
            'end_time' => null,
            'status' => PlannedShiftStatus::Published,
        ]);
    }

    $days = app(WorkerRecupBalanceAction::class)->days($tenant, $worker, 12);

    expect($days['start'])->toBe(60)
        ->and($days['checkpoint']?->effective_date->toDateString())->toBe('2026-12-14')
        ->and(collect($days['days'])->pluck('date')->all())->toBe(['2026-12-14', '2026-12-16', '2026-12-17'])
        ->and($days['days'][0])->toMatchArray(['worked' => 545, 'planned' => -480, 'recup' => 0, 'net' => 65, 'balance' => 125, 'future' => false])
        ->and($days['days'][1])->toMatchArray(['recup' => -456, 'balance' => -331, 'future' => true])
        ->and($days['end'])->toBe(-787)
        ->and($days['end'])->toBe(app(WorkerRecupBalanceAction::class)->handle($tenant, $worker));

    Livewire::actingAs($admin)
        ->test(OvertimeIndex::class)
        ->assertSeeHtml('openDays('.$worker->id.', 12)')
        ->assertDontSeeHtml('openDays('.$worker->id.', 11)')
        ->call('openDays', $worker->id, 12)
        ->assertSee(__('time.overtime.days.recup'))
        ->assertSee(__('time.overtime.days.future'))
        ->assertSee(WorkDurationFormatter::signed(-787))
        ->call('closeDays')
        ->assertSet('dayWorkerId', null);

    $token = $admin->createToken('days', ['time:read'])->plainTextToken;
    $this->withToken($token)
        ->getJson("/api/v1/time/workers/{$worker->id}/overtime-days?month=12")
        ->assertOk()
        ->assertJsonPath('data.start_minutes', 60)
        ->assertJsonPath('data.days.1.recup_minutes', -456)
        ->assertJsonPath('data.days.1.future', true)
        ->assertJsonPath('data.end_minutes', -787);
    $this->withToken($token)
        ->getJson("/api/v1/time/workers/{$worker->id}/overtime-days?month=13")
        ->assertUnprocessable();
});

it('past het saldo van het ijkpunt aan via een klik op Begin', function () {
    [$tenant, , $worker] = checkpointTenant('2026-12-15 10:00:00');
    checkpointSave($tenant, $worker, '2026-12-14', BalanceCheckpointReason::Start, 0);
    $employee = User::factory()->employee()->create(['tenant_id' => $tenant->id]);

    Livewire::actingAs($employee)
        ->test(OvertimeIndex::class)
        ->assertSeeHtml('openBegin('.$worker->id.')')
        ->call('openBegin', $worker->id)
        ->assertSet('beginAmount', '0:00')
        ->set('beginAmount', '12:30')
        ->set('beginDescription', 'Saldo van papier')
        ->call('saveBegin')
        ->assertHasNoErrors()
        ->assertSet('beginWorkerId', null)
        ->call('openBegin', $worker->id)
        ->set('beginAmount', 'veel')
        ->call('saveBegin')
        ->assertHasErrors('beginAmount');

    $checkpoint = WorkerBalanceCheckpoint::query()->sole();
    expect($checkpoint->balance_minutes)->toBe(750)
        ->and($checkpoint->reason)->toBe(BalanceCheckpointReason::Start)
        ->and($checkpoint->effective_date->toDateString())->toBe('2026-12-14')
        ->and($checkpoint->description)->toBe('Saldo van papier')
        ->and($checkpoint->created_by_user_id)->toBe($employee->id);
});

it('laat Begin niet aanklikken zonder ijkpunt', function () {
    [, , $worker, $admin] = checkpointTenant();

    Livewire::actingAs($admin)
        ->test(OvertimeIndex::class)
        ->assertDontSeeHtml('openBegin('.$worker->id.')')
        ->call('openBegin', $worker->id)
        ->assertNotFound();
});
