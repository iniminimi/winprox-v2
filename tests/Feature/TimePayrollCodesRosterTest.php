<?php

declare(strict_types=1);

use App\Actions\Time\CorrectPlannedShiftAction;
use App\Actions\Time\DecideAbsenceRequestAction;
use App\Actions\Time\ListMissingPayrollCodesAction;
use App\Actions\Time\RecordRosterRestorePointAction;
use App\Actions\Time\RequestAbsenceAction;
use App\Actions\Time\SavePayrollCodeAction;
use App\Actions\Time\SavePlannedDayAction;
use App\Actions\Time\SavePlannedShiftsAction;
use App\Actions\Time\SetPlannedShiftPayrollCodeAction;
use App\Data\Time\DecideAbsenceRequestData;
use App\Data\Time\RequestAbsenceData;
use App\Data\Time\SavePayrollCodeData;
use App\Data\Time\SavePlannedDayData;
use App\Data\Time\SavePlannedShiftsData;
use App\Enums\PlannedShiftStatus;
use App\Enums\ShiftTypeKind;
use App\Events\Time\AbsenceApproved;
use App\Exceptions\RosterValidationException;
use App\Livewire\Time\AbsenceRequestsIndex;
use App\Livewire\Time\RosterIndex;
use App\Models\AuditLog;
use App\Models\PayrollCode;
use App\Models\PlannedShift;
use App\Models\ShiftType;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WebhookEndpoint;
use App\Models\Worker;
use App\Support\Tenancy;
use Carbon\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

afterEach(function () {
    Carbon::setTestNow();
    Tenancy::forget();
});

/**
 * @return array{0: Tenant, 1: User, 2: Worker, 3: ShiftType, 4: PayrollCode, 5: PayrollCode, 6: ShiftType}
 */
function payrollRosterSetup(bool $required = true, bool $withDefault = true): array
{
    Carbon::setTestNow(Carbon::parse('2026-12-11 10:00:00'));

    $tenant = Tenant::factory()->create(['has_time_module' => true]);
    Tenancy::actAs($tenant->id);
    $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id]);
    $worker = Worker::factory()->create([
        'tenant_id' => $tenant->id,
        'first_name' => 'Jan',
        'last_name' => 'Janssen',
        'is_active' => true,
    ]);

    $save = app(SavePayrollCodeAction::class);
    $leaveCode = $save->handle($tenant, new SavePayrollCodeData('001', 'Opleidingsverlof', ShiftTypeKind::Leave), $admin->id);
    $sickCode = $save->handle($tenant, new SavePayrollCodeData('003', 'Arbeidsongeval', ShiftTypeKind::Sick), $admin->id);

    $leaveType = ShiftType::factory()->create([
        'tenant_id' => $tenant->id,
        'code' => 'VL',
        'label' => 'Verlof',
        'kind' => ShiftTypeKind::Leave,
        'start_time' => null,
        'end_time' => null,
        'break_minutes' => 0,
        'is_active' => true,
        'default_payroll_code_id' => $withDefault ? $leaveCode->id : null,
    ]);
    $sickType = ShiftType::factory()->create([
        'tenant_id' => $tenant->id,
        'code' => 'ZK',
        'label' => 'Ziek',
        'kind' => ShiftTypeKind::Sick,
        'start_time' => null,
        'end_time' => null,
        'break_minutes' => 0,
        'is_active' => true,
    ]);

    if ($required) {
        $tenant->forceFill(['payroll_codes_required_from' => '2026-12-01'])->save();
        $tenant->refresh();
    }

    return [$tenant, $admin, $worker, $leaveType, $leaveCode, $sickCode, $sickType];
}

it('zet de gekozen looncode op elke dag van een goedgekeurde afwezigheid', function () {
    Event::fake([AbsenceApproved::class]);
    [$tenant, $admin, $worker, , $leaveCode] = payrollRosterSetup();
    $request = app(RequestAbsenceAction::class)->handle(
        $tenant,
        $worker,
        new RequestAbsenceData(ShiftTypeKind::Leave, '2026-12-14', '2026-12-15'),
    );

    $decided = app(DecideAbsenceRequestAction::class)->handle(
        $tenant,
        $request,
        new DecideAbsenceRequestData(true, '', (int) $leaveCode->id),
        $admin,
    );

    $codes = PlannedShift::query()
        ->where('worker_id', $worker->id)
        ->where('kind', ShiftTypeKind::Leave->value)
        ->pluck('payroll_code_id')
        ->map(fn ($id) => (int) $id)
        ->unique()
        ->values()
        ->all();

    expect((int) $decided->payroll_code_id)->toBe((int) $leaveCode->id)
        ->and($codes)->toBe([(int) $leaveCode->id]);
    Event::assertDispatched(AbsenceApproved::class, fn (AbsenceApproved $event) => $event->payrollCode === '001' && $event->payrollCodeId === (int) $leaveCode->id);
});

it('eist een looncode van de juiste soort zodra de plicht geldt', function () {
    [$tenant, $admin, $worker, , , $sickCode] = payrollRosterSetup();
    $request = app(RequestAbsenceAction::class)->handle(
        $tenant,
        $worker,
        new RequestAbsenceData(ShiftTypeKind::Leave, '2026-12-14', '2026-12-14'),
    );
    $decide = app(DecideAbsenceRequestAction::class);

    expect(fn () => $decide->handle($tenant, $request, new DecideAbsenceRequestData(true, ''), $admin))
        ->toThrow(InvalidArgumentException::class, 'payroll_code_required')
        ->and(fn () => $decide->handle($tenant, $request, new DecideAbsenceRequestData(true, '', (int) $sickCode->id), $admin))
        ->toThrow(InvalidArgumentException::class, 'payroll_code_invalid');

    // Weigeren vraagt geen code.
    $rejected = $decide->handle($tenant, $request, new DecideAbsenceRequestData(false, 'Te druk'), $admin);
    expect($rejected->payroll_code_id)->toBeNull();
});

it('keurt zonder code goed als de plicht uit staat', function () {
    [$tenant, $admin, $worker] = payrollRosterSetup(required: false);
    $request = app(RequestAbsenceAction::class)->handle(
        $tenant,
        $worker,
        new RequestAbsenceData(ShiftTypeKind::Leave, '2026-12-14', '2026-12-14'),
    );

    $decided = app(DecideAbsenceRequestAction::class)->handle($tenant, $request, new DecideAbsenceRequestData(true, ''), $admin);

    expect($decided->payroll_code_id)->toBeNull();
});

it('kiest de looncode in de beslismodal, voorgevuld met de standaardcode', function () {
    [$tenant, $admin, $worker, $leaveType, $leaveCode] = payrollRosterSetup();
    $request = app(RequestAbsenceAction::class)->handle(
        $tenant,
        $worker,
        new RequestAbsenceData(ShiftTypeKind::Leave, '2026-12-14', '2026-12-14'),
    );
    $request->forceFill(['shift_type_id' => $leaveType->id])->save();

    Livewire::actingAs($admin)
        ->test(AbsenceRequestsIndex::class)
        ->call('openDecide', $request->id)
        ->assertSet('decisionPayrollCodeId', (string) $leaveCode->id)
        ->assertSee('001 — Opleidingsverlof')
        ->set('decisionPayrollCodeId', '')
        ->call('approve')
        ->assertHasErrors('decisionPayrollCodeId')
        ->set('decisionPayrollCodeId', (string) $leaveCode->id)
        ->call('approve')
        ->assertHasNoErrors();

    expect((int) $request->fresh()->payroll_code_id)->toBe((int) $leaveCode->id);
});

it('neemt in de dag-editor de standaardcode van het type en weigert een code van een andere soort', function () {
    [$tenant, $admin, $worker, $leaveType, $leaveCode, $sickCode] = payrollRosterSetup();
    $save = app(SavePlannedDayAction::class);

    $result = $save->handle(
        $tenant,
        new SavePlannedDayData($worker->id, '2026-12-16', [['shift_type_id' => $leaveType->id]]),
        $admin->id,
    );
    $shift = PlannedShift::query()->findOrFail($result['planned_shift_ids'][0]);
    expect((int) $shift->payroll_code_id)->toBe((int) $leaveCode->id);

    expect(fn () => $save->handle(
        $tenant,
        new SavePlannedDayData($worker->id, '2026-12-16', [[
            'id' => $shift->id,
            'shift_type_id' => $leaveType->id,
            'payroll_code_id' => $sickCode->id,
        ]]),
        $admin->id,
    ))->toThrow(RosterValidationException::class, 'time.payroll_codes.errors.code_kind_mismatch');
});

it('wijzigt enkel de code zonder de dag terug in concept te zetten', function () {
    [$tenant, $admin, $worker, $leaveType] = payrollRosterSetup(withDefault: false);
    $shift = PlannedShift::query()->create([
        'tenant_id' => $tenant->id,
        'worker_id' => $worker->id,
        'work_date' => '2026-12-16',
        'shift_type_id' => $leaveType->id,
        'kind' => ShiftTypeKind::Leave,
        'status' => PlannedShiftStatus::Published,
        'break_minutes' => 0,
    ]);
    $leaveCode = PayrollCode::query()->where('code', '001')->firstOrFail();

    app(SavePlannedDayAction::class)->handle(
        $tenant,
        new SavePlannedDayData($worker->id, '2026-12-16', [[
            'id' => $shift->id,
            'shift_type_id' => $leaveType->id,
            'payroll_code_id' => $leaveCode->id,
        ]]),
        $admin->id,
    );

    $shift->refresh();
    expect((int) $shift->payroll_code_id)->toBe((int) $leaveCode->id)
        ->and($shift->status)->toBe(PlannedShiftStatus::Published);
});

it('geeft een afwezigheid uit de roostergrid de standaardcode', function () {
    [$tenant, $admin, $worker, , $leaveCode] = payrollRosterSetup();
    $week = '2026-12-14';
    $cells = [];
    for ($i = 0; $i < 7; $i++) {
        $date = Carbon::parse($week)->addDays($i)->toDateString();
        $cells[] = ['worker_id' => $worker->id, 'date' => $date, 'raw' => $i === 0 ? 'VL' : ''];
    }

    $result = app(SavePlannedShiftsAction::class)->handle(
        $tenant,
        new SavePlannedShiftsData($week, [$worker->id], $cells),
        $admin->id,
    );

    expect($result['shifts'])->toHaveCount(1)
        ->and((int) $result['shifts'][0]->payroll_code_id)->toBe((int) $leaveCode->id);
});

it('bewaart de looncode in een herstelpunt', function () {
    [$tenant, $admin, $worker, $leaveType, $leaveCode] = payrollRosterSetup();
    $shift = PlannedShift::query()->create([
        'tenant_id' => $tenant->id,
        'worker_id' => $worker->id,
        'work_date' => '2026-12-16',
        'shift_type_id' => $leaveType->id,
        'payroll_code_id' => $leaveCode->id,
        'kind' => ShiftTypeKind::Leave,
        'status' => PlannedShiftStatus::Draft,
        'break_minutes' => 0,
    ]);

    $rows = app(RecordRosterRestorePointAction::class)->capture(collect([$shift]));

    expect($rows[0]['payroll_code_id'])->toBe((int) $leaveCode->id);
});

it('corrigeert een vergrendelde dag met een looncode', function () {
    [$tenant, $admin, $worker, , , $sickCode, $sickType] = payrollRosterSetup();
    $shift = PlannedShift::query()->create([
        'tenant_id' => $tenant->id,
        'worker_id' => $worker->id,
        'work_date' => '2026-12-08',
        'start_time' => '09:00',
        'end_time' => '17:00',
        'kind' => ShiftTypeKind::Work,
        'status' => PlannedShiftStatus::Published,
        'break_minutes' => 0,
    ]);

    app(CorrectPlannedShiftAction::class)->handle($tenant, [[
        'type' => 'update',
        'planned_shift_id' => $shift->id,
        'block' => [
            'work_date' => '2026-12-08',
            'shift_type_id' => $sickType->id,
            'payroll_code_id' => $sickCode->id,
        ],
    ]], 'Ziektebriefje achteraf', $admin->id);

    $shift->refresh();
    expect($shift->kind)->toBe(ShiftTypeKind::Sick)
        ->and((int) $shift->payroll_code_id)->toBe((int) $sickCode->id);
});

it('vraagt na bewaren één keer de ontbrekende codes van de gewijzigde dagen', function () {
    Queue::fake();
    Http::fake(['*' => Http::response('ok', 200)]);
    [$tenant, $admin, $worker, , , $sickCode, $sickType] = payrollRosterSetup();
    WebhookEndpoint::factory()->create([
        'tenant_id' => $tenant->id,
        'events' => ['time.schedule.payroll_codes_set'],
        'is_active' => true,
    ]);
    // Een oudere dag zonder code hoort niet in het venster: alleen wat deze bewaring wijzigt.
    PlannedShift::query()->create([
        'tenant_id' => $tenant->id,
        'worker_id' => $worker->id,
        'work_date' => '2026-12-17',
        'shift_type_id' => $sickType->id,
        'kind' => ShiftTypeKind::Sick,
        'status' => PlannedShiftStatus::Draft,
        'break_minutes' => 0,
    ]);

    $component = Livewire::actingAs($admin)
        ->test(RosterIndex::class)
        ->call('openDayEditor', $worker->id, '2026-12-16')
        ->set('dayEditorBlocks.0.shift_type_id', (string) $sickType->id)
        ->call('saveDayEditor')
        ->assertSet('showDayEditor', false)
        ->assertSet('showMissingCodes', true)
        ->assertCount('missingCodeRows', 1)
        ->assertSee(__('time.payroll_codes.missing.later'));

    $shiftId = $component->get('missingCodeRows')[0]['id'];
    $component
        ->set('missingCodeChoices.'.$shiftId, (string) $sickCode->id)
        ->call('saveMissingCodes')
        ->assertSet('showMissingCodes', false);

    expect((int) PlannedShift::query()->findOrFail($shiftId)->payroll_code_id)->toBe((int) $sickCode->id)
        ->and(AuditLog::query()->where('action', 'time.schedule.payroll_codes_set')->exists())->toBeTrue()
        ->and(WebhookEndpoint::AVAILABLE_EVENTS)->toContain('time.schedule.payroll_codes_set');
    $this->assertDatabaseHas('webhook_deliveries', [
        'tenant_id' => $tenant->id,
        'event' => 'time.schedule.payroll_codes_set',
    ]);
});

it('opent geen venster als niets ontbreekt of de plicht uit staat', function () {
    [$tenant, $admin, $worker, , , , $sickType] = payrollRosterSetup(required: false);

    Livewire::actingAs($admin)
        ->test(RosterIndex::class)
        ->call('openDayEditor', $worker->id, '2026-12-16')
        ->set('dayEditorBlocks.0.shift_type_id', (string) $sickType->id)
        ->call('saveDayEditor')
        ->assertSet('showMissingCodes', false);

    expect(app(ListMissingPayrollCodesAction::class)->handle($tenant, PlannedShift::query()->pluck('id')->all()))->toBe([]);
});

it('zet looncodes ook op dagen in het verleden, zonder status te wijzigen', function () {
    [$tenant, $admin, $worker, , , $sickCode, $sickType] = payrollRosterSetup();
    $shift = PlannedShift::query()->create([
        'tenant_id' => $tenant->id,
        'worker_id' => $worker->id,
        'work_date' => '2026-12-02',
        'shift_type_id' => $sickType->id,
        'kind' => ShiftTypeKind::Sick,
        'status' => PlannedShiftStatus::Published,
        'break_minutes' => 0,
    ]);
    $set = app(SetPlannedShiftPayrollCodeAction::class);

    expect($set->handle($tenant, [['planned_shift_id' => $shift->id, 'payroll_code_id' => $sickCode->id]], $admin->id))->toBe(1)
        ->and($set->handle($tenant, [['planned_shift_id' => $shift->id, 'payroll_code_id' => $sickCode->id]], $admin->id))->toBe(0);

    $shift->refresh();
    expect((int) $shift->payroll_code_id)->toBe((int) $sickCode->id)
        ->and($shift->status)->toBe(PlannedShiftStatus::Published);

    $leaveCode = PayrollCode::query()->where('code', '001')->firstOrFail();
    expect(fn () => $set->handle($tenant, [['planned_shift_id' => $shift->id, 'payroll_code_id' => $leaveCode->id]], $admin->id))
        ->toThrow(RosterValidationException::class, 'time.payroll_codes.errors.code_kind_mismatch')
        ->and(fn () => $set->handle($tenant, [['planned_shift_id' => 999999, 'payroll_code_id' => $sickCode->id]], $admin->id))
        ->toThrow(RosterValidationException::class, 'time.schedule.errors.unknown_block');
});

it('zet looncodes op roosterdagen via de API', function () {
    [$tenant, $admin, $worker, , , $sickCode, $sickType] = payrollRosterSetup();
    $shift = PlannedShift::query()->create([
        'tenant_id' => $tenant->id,
        'worker_id' => $worker->id,
        'work_date' => '2026-12-16',
        'shift_type_id' => $sickType->id,
        'kind' => ShiftTypeKind::Sick,
        'status' => PlannedShiftStatus::Draft,
        'break_minutes' => 0,
    ]);
    $token = $admin->createToken('codes', ['time:read', 'time:write'])->plainTextToken;

    $this->withToken($token)
        ->postJson('/api/v1/time/schedule/payroll-codes', [
            'assignments' => [['planned_shift_id' => $shift->id, 'payroll_code_id' => $sickCode->id]],
        ])
        ->assertOk()
        ->assertJsonPath('data.count', 1);

    $this->withToken($token)
        ->postJson('/api/v1/time/schedule/payroll-codes', ['assignments' => []])
        ->assertStatus(422);

    expect((int) $shift->fresh()->payroll_code_id)->toBe((int) $sickCode->id);
});

/**
 * Afwezigheidsdag zonder code voor fase 3.
 */
function payrollMissingDay(Tenant $tenant, Worker $worker, ShiftType $type, string $date, PlannedShiftStatus $status = PlannedShiftStatus::Published): PlannedShift
{
    return PlannedShift::query()->create([
        'tenant_id' => $tenant->id,
        'worker_id' => $worker->id,
        'work_date' => $date,
        'shift_type_id' => $type->id,
        'kind' => $type->kind,
        'status' => $status,
        'break_minutes' => 0,
    ]);
}

it('verzamelt afwezigheidsdagen zonder code vanaf de startdatum, per locatie van de kijker', function () {
    [$tenant, , $worker, , $leaveCode, , $sickType] = payrollRosterSetup();
    $here = \App\Models\Location::factory()->create(['tenant_id' => $tenant->id]);
    $away = \App\Models\Location::factory()->create(['tenant_id' => $tenant->id]);
    $worker->forceFill(['clocks_all_locations' => false])->save();
    $worker->locations()->attach($here->id);

    payrollMissingDay($tenant, $worker, $sickType, '2026-12-03');
    payrollMissingDay($tenant, $worker, $sickType, '2026-12-04', PlannedShiftStatus::Draft);
    payrollMissingDay($tenant, $worker, $sickType, '2026-11-28'); // vóór de startdatum
    payrollMissingDay($tenant, $worker, $sickType, '2026-12-05')->forceFill(['payroll_code_id' => PayrollCode::query()->where('code', '003')->value('id')])->save();

    $collect = app(\App\Actions\Time\CollectMissingPayrollCodeAttentionAction::class);
    $all = $collect->handle($tenant, null);

    expect($all['count'])->toBe(2)
        ->and(array_column($all['items'], 'date'))->toBe(['2026-12-03', '2026-12-04'])
        ->and($collect->count($tenant, [$here->id]))->toBe(2)
        ->and($collect->count($tenant, [$away->id]))->toBe(0)
        ->and($collect->count($tenant->fresh()->forceFill(['payroll_codes_required_from' => null]), null))->toBe(0);
});

it('toont de filter Code ontbreekt in Alarmen met een link naar de dag', function () {
    [$tenant, $admin, $worker, , , , $sickType] = payrollRosterSetup();
    payrollMissingDay($tenant, $worker, $sickType, '2026-12-03');

    Livewire::actingAs($admin)
        ->test(\App\Livewire\Time\AlarmsIndex::class)
        ->assertSee(__('time.alarms.type_missing_payroll_code'))
        ->call('setAttentionType', \App\Livewire\Time\AlarmsIndex::MISSING_PAYROLL_CODE)
        ->assertSee('Jan')
        ->assertSee(route('time.schedule.index', ['day' => '2026-12-03', 'worker' => $worker->id]));
});

it('opent de dag-editor vanuit een link en toont teller en celmarkering', function () {
    [$tenant, $admin, $worker, , , , $sickType] = payrollRosterSetup();
    payrollMissingDay($tenant, $worker, $sickType, '2026-12-03');
    $team = \App\Models\InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    $worker->forceFill(['internal_team_id' => $team->id])->save();

    $component = Livewire::actingAs($admin)
        ->withQueryParams(['day' => '2026-12-03', 'worker' => $worker->id, 'team' => $team->id])
        ->test(RosterIndex::class)
        ->assertSet('showDayEditor', true)
        ->assertSet('weekStart', '2026-11-30')
        ->assertSee(trans_choice('time.payroll_codes.missing.counter', 1, ['count' => 1]));

    $payload = $component->instance()->payload(app(\App\Actions\Time\ListRosterWeekAction::class));
    expect($payload['cells'][$worker->id.':2026-12-03']['missing_code'])->toBeTrue();
});

it('toont de dashboardtegel alleen als er codes ontbreken en niet voor Checkmate', function () {
    [$tenant, , $worker, , , , $sickType] = payrollRosterSetup();
    $build = app(\App\Actions\Dashboard\BuildDashboardStatsAction::class);
    $keys = fn () => array_column($build->handle($tenant->id, true, false)->kpiTiles(), 'key');

    expect($keys())->not->toContain('missing_payroll_codes');

    payrollMissingDay($tenant, $worker, $sickType, '2026-12-03');
    expect($keys())->toContain('missing_payroll_codes')
        ->and($build->handle($tenant->id, true, false)->valueFor('missing_payroll_codes'))->toBe(1)
        ->and(\App\Actions\Dashboard\HideDashboardKpiAction::KEYS)->toContain('missing_payroll_codes');

    $tenant->forceFill(['checkmate_mode' => true])->save();
    expect($keys())->not->toContain('missing_payroll_codes');
});
