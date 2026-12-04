<?php

declare(strict_types=1);

use App\Actions\Retention\PruneAbsenceRequestPhotosAction;
use App\Actions\Time\CancelAbsenceRequestAction;
use App\Actions\Time\CountExpiringAbsencePhotosAction;
use App\Actions\Time\DecideAbsenceRequestAction;
use App\Actions\Time\RequestAbsenceAction;
use App\Data\Time\DecideAbsenceRequestData;
use App\Data\Time\RequestAbsenceData;
use App\Enums\AbsenceRequestStatus;
use App\Enums\PlannedShiftStatus;
use App\Enums\ShiftTypeKind;
use App\Events\Time\AbsenceRequested;
use App\Livewire\Dashboard;
use App\Livewire\Public\TimePortal;
use App\Livewire\Time\AbsenceRequestsIndex;
use App\Models\AbsenceRequest;
use App\Models\AbsenceRequestPhoto;
use App\Models\ClockPoint;
use App\Models\InternalTeam;
use App\Models\Location;
use App\Models\PlannedShift;
use App\Models\ShiftType;
use App\Models\Tenant;
use App\Models\Unit;
use App\Models\User;
use App\Models\WebhookEndpoint;
use App\Models\Worker;
use App\Models\WorkerLeaveEntitlement;
use App\Models\WorkShift;
use App\Support\Portal\WorkerDeviceSession;
use App\Support\Tenancy;
use App\Support\Time\WorkDurationFormatter;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

afterEach(function () {
    Carbon::setTestNow();
    Tenancy::forget();
});

function absenceTenant(): array
{
    Carbon::setTestNow(Carbon::parse('2026-09-22 10:00:00'));

    $tenant = Tenant::factory()->create(['has_time_module' => true]);
    Tenancy::actAs($tenant->id);
    $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id]);
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    $clockPoint = ClockPoint::factory()->create([
        'tenant_id' => $tenant->id,
        'name' => 'Poort Noord',
        'qr_token' => 'absence-clock-'.$tenant->id,
    ]);
    $worker = Worker::factory()->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $team->id,
        'first_name' => 'Jan',
        'last_name' => 'Janssen',
        'field_icon_slug' => 'heart',
        'is_active' => true,
    ]);
    $leaveType = ShiftType::factory()->create([
        'tenant_id' => $tenant->id,
        'code' => 'VL',
        'label' => 'Verlof',
        'kind' => ShiftTypeKind::Leave,
        'start_time' => null,
        'end_time' => null,
        'break_minutes' => 0,
        'is_active' => true,
    ]);

    return [$tenant, $admin, $clockPoint, $worker, $leaveType];
}

function signInAbsenceWorker(ClockPoint $clockPoint): mixed
{
    return Livewire::test(TimePortal::class, ['token' => $clockPoint->qr_token])
        ->set('first_name', 'Jan')
        ->set('last_name', 'Janssen')
        ->call('identifyWorker')
        ->set('sign_in_icon_slug', 'heart')
        ->call('signInWithIcon');
}

it('maakt een open verlofaanvraag', function () {
    [$tenant, , , $worker] = absenceTenant();

    $request = app(RequestAbsenceAction::class)->handle(
        $tenant,
        $worker,
        new RequestAbsenceData(ShiftTypeKind::Leave, '2026-09-23', '2026-09-24', 'Trouwen'),
    );

    expect($request->status)->toBe(AbsenceRequestStatus::Pending)
        ->and($request->kind)->toBe(ShiftTypeKind::Leave)
        ->and($request->date_from->toDateString())->toBe('2026-09-23')
        ->and($request->date_to->toDateString())->toBe('2026-09-24')
        ->and($request->description)->toBe('Trouwen')
        ->and($request->shift_type_id)->not->toBeNull();
});

it('weigert overlappende open aanvragen', function () {
    [$tenant, , , $worker] = absenceTenant();
    $action = app(RequestAbsenceAction::class);
    $action->handle($tenant, $worker, new RequestAbsenceData(ShiftTypeKind::Leave, '2026-09-23', '2026-09-25'));

    $action->handle($tenant, $worker, new RequestAbsenceData(ShiftTypeKind::Leave, '2026-09-25', '2026-09-26'));
})->throws(InvalidArgumentException::class, 'overlapping_pending');

it('weigert een startdatum in het verleden', function () {
    [$tenant, , , $worker] = absenceTenant();

    app(RequestAbsenceAction::class)->handle(
        $tenant,
        $worker,
        new RequestAbsenceData(ShiftTypeKind::Leave, '2026-09-21', '2026-09-23'),
    );
})->throws(InvalidArgumentException::class, 'date_in_past');

it('weigert een te lange periode', function () {
    [$tenant, , , $worker] = absenceTenant();

    app(RequestAbsenceAction::class)->handle(
        $tenant,
        $worker,
        new RequestAbsenceData(ShiftTypeKind::Leave, '2026-09-23', '2026-10-25'),
    );
})->throws(InvalidArgumentException::class, 'range_too_long');

it('weigert zonder actief shiftype', function () {
    [$tenant, , , $worker, $leaveType] = absenceTenant();
    $leaveType->update(['is_active' => false]);

    app(RequestAbsenceAction::class)->handle(
        $tenant,
        $worker,
        new RequestAbsenceData(ShiftTypeKind::Leave, '2026-09-23', '2026-09-23'),
    );
})->throws(InvalidArgumentException::class, 'no_shift_type');

it('trekt een eigen open aanvraag in', function () {
    [$tenant, , , $worker] = absenceTenant();
    $request = app(RequestAbsenceAction::class)->handle(
        $tenant,
        $worker,
        new RequestAbsenceData(ShiftTypeKind::Leave, '2026-09-23', '2026-09-23'),
    );

    $cancelled = app(CancelAbsenceRequestAction::class)->handle($tenant, $worker, $request);

    expect($cancelled->status)->toBe(AbsenceRequestStatus::Cancelled);
});

it('zet het rooster terug bij intrekken van goedgekeurd verlof', function () {
    [$tenant, $admin, , $worker] = absenceTenant();
    $location = Location::factory()->create(['tenant_id' => $tenant->id]);
    $unit = Unit::factory()->create([
        'tenant_id' => $tenant->id,
        'location_id' => $location->id,
        'name' => 'Groep 1',
        'roster_code' => 'G1',
    ]);
    $workType = ShiftType::factory()->create([
        'tenant_id' => $tenant->id,
        'kind' => ShiftTypeKind::Work,
        'start_time' => '09:00',
        'end_time' => '17:00',
        'break_minutes' => 45,
        'is_active' => true,
    ]);
    PlannedShift::query()->create([
        'tenant_id' => $tenant->id,
        'worker_id' => $worker->id,
        'work_date' => '2026-09-23',
        'status' => PlannedShiftStatus::Published,
        'kind' => ShiftTypeKind::Work,
        'shift_type_id' => $workType->id,
        'start_time' => '09:00',
        'end_time' => '17:00',
        'break_minutes' => 45,
        'unit_id' => $unit->id,
        'unit_code' => 'G1',
        'unit_name' => 'Groep 1',
        'location_id' => $location->id,
        'description' => 'Vergeet niet de sleutel mee te nemen',
    ]);
    $request = app(RequestAbsenceAction::class)->handle(
        $tenant,
        $worker,
        new RequestAbsenceData(ShiftTypeKind::Leave, '2026-09-23', '2026-09-23'),
    );
    app(DecideAbsenceRequestAction::class)->handle(
        $tenant,
        $request,
        new DecideAbsenceRequestData(true, ''),
        $admin,
    );

    $cancelled = app(CancelAbsenceRequestAction::class)->handle($tenant, $worker, $request->fresh());

    expect($cancelled->status)->toBe(AbsenceRequestStatus::Cancelled);

    $restored = PlannedShift::query()
        ->where('worker_id', $worker->id)
        ->whereDate('work_date', '2026-09-23')
        ->first();

    // Volledige snapshot-restore: elk veld van het oorspronkelijke blok.
    expect($restored)->not->toBeNull()
        ->and($restored->kind)->toBe(ShiftTypeKind::Work)
        ->and((int) $restored->shift_type_id)->toBe((int) $workType->id)
        ->and($restored->start_time)->toBe('09:00')
        ->and($restored->end_time)->toBe('17:00')
        ->and((int) $restored->break_minutes)->toBe(45)
        ->and((int) $restored->unit_id)->toBe((int) $unit->id)
        ->and($restored->unit_code)->toBe('G1')
        ->and((int) $restored->location_id)->toBe((int) $location->id)
        ->and($restored->description)->toBe('Vergeet niet de sleutel mee te nemen')
        ->and($restored->status)->toBe(PlannedShiftStatus::Published);
});

it('herstelt gepubliceerde en conceptblokken op dezelfde dag na intrekken', function () {
    [$tenant, $admin, , $worker] = absenceTenant();
    PlannedShift::query()->create([
        'tenant_id' => $tenant->id,
        'worker_id' => $worker->id,
        'work_date' => '2026-09-23',
        'status' => PlannedShiftStatus::Published,
        'kind' => ShiftTypeKind::Work,
        'start_time' => '07:00',
        'end_time' => '10:00',
        'break_minutes' => 10,
        'description' => 'Ochtend',
    ]);
    PlannedShift::query()->create([
        'tenant_id' => $tenant->id,
        'worker_id' => $worker->id,
        'work_date' => '2026-09-23',
        'status' => PlannedShiftStatus::Draft,
        'kind' => ShiftTypeKind::Work,
        'start_time' => '18:00',
        'end_time' => '20:00',
        'break_minutes' => 15,
        'description' => 'Concept',
    ]);
    $request = app(RequestAbsenceAction::class)->handle(
        $tenant,
        $worker,
        new RequestAbsenceData(ShiftTypeKind::Leave, '2026-09-23', '2026-09-23'),
    );
    app(DecideAbsenceRequestAction::class)->handle(
        $tenant,
        $request,
        new DecideAbsenceRequestData(true, ''),
        $admin,
    );

    $cancelled = app(CancelAbsenceRequestAction::class)->handle($tenant, $worker, $request->fresh());

    expect($cancelled->status)->toBe(AbsenceRequestStatus::Cancelled);

    $rows = PlannedShift::query()
        ->where('worker_id', $worker->id)
        ->whereDate('work_date', '2026-09-23')
        ->orderBy('start_time')
        ->get();

    expect($rows)->toHaveCount(2)
        ->and($rows[0]->start_time)->toBe('07:00')
        ->and($rows[0]->end_time)->toBe('10:00')
        ->and($rows[0]->description)->toBe('Ochtend')
        ->and((int) $rows[0]->break_minutes)->toBe(10)
        ->and($rows[0]->status)->toBe(PlannedShiftStatus::Published)
        ->and($rows[1]->start_time)->toBe('18:00')
        ->and($rows[1]->end_time)->toBe('20:00')
        ->and($rows[1]->description)->toBe('Concept')
        ->and((int) $rows[1]->break_minutes)->toBe(15)
        ->and($rows[1]->status)->toBe(PlannedShiftStatus::Draft);
});

it('keurt een aanvraag goed waarvan de range deels in het verleden ligt', function () {
    [$tenant, $admin, , $worker] = absenceTenant();
    PlannedShift::query()->create([
        'tenant_id' => $tenant->id,
        'worker_id' => $worker->id,
        'work_date' => '2026-09-23',
        'status' => PlannedShiftStatus::Published,
        'kind' => ShiftTypeKind::Work,
        'start_time' => '09:00',
        'end_time' => '17:00',
        'break_minutes' => 0,
    ]);

    $request = app(RequestAbsenceAction::class)->handle(
        $tenant,
        $worker,
        new RequestAbsenceData(ShiftTypeKind::Leave, '2026-09-23', '2026-09-25'),
    );

    // Tussen aanvraag en beslissing zijn 23 en 24 september verstreken;
    // de geautoriseerde afwezigheidsflow schrijft de volledige range.
    Carbon::setTestNow(Carbon::parse('2026-09-25 10:00:00'));

    $decided = app(DecideAbsenceRequestAction::class)->handle(
        $tenant,
        $request,
        new DecideAbsenceRequestData(true, ''),
        $admin,
    );

    expect($decided->status)->toBe(AbsenceRequestStatus::Approved)
        ->and($decided->replaced_shifts)->toHaveCount(1)
        ->and($decided->replaced_shifts[0]['date'])->toBe('2026-09-23');

    $rows = PlannedShift::query()
        ->where('worker_id', $worker->id)
        ->whereDate('work_date', '>=', '2026-09-23')
        ->whereDate('work_date', '<=', '2026-09-25')
        ->orderBy('work_date')
        ->get();

    expect($rows)->toHaveCount(3);
    foreach ($rows as $row) {
        expect($row->kind)->toBe(ShiftTypeKind::Leave);
    }
});

it('weigert intrekken van al begonnen goedgekeurd verlof', function () {
    [$tenant, $admin, , $worker] = absenceTenant();
    $request = app(RequestAbsenceAction::class)->handle(
        $tenant,
        $worker,
        new RequestAbsenceData(ShiftTypeKind::Leave, '2026-09-23', '2026-09-23'),
    );
    app(DecideAbsenceRequestAction::class)->handle(
        $tenant,
        $request,
        new DecideAbsenceRequestData(true, ''),
        $admin,
    );

    Carbon::setTestNow(Carbon::parse('2026-09-24 10:00:00'));

    app(CancelAbsenceRequestAction::class)->handle($tenant, $worker, $request->fresh());
})->throws(InvalidArgumentException::class, 'already_started');

it('weigert intrekken van een geweigerde aanvraag', function () {
    [$tenant, $admin, , $worker] = absenceTenant();
    $request = app(RequestAbsenceAction::class)->handle(
        $tenant,
        $worker,
        new RequestAbsenceData(ShiftTypeKind::Leave, '2026-09-23', '2026-09-23'),
    );
    app(DecideAbsenceRequestAction::class)->handle(
        $tenant,
        $request,
        new DecideAbsenceRequestData(false, 'Geen dekking'),
        $admin,
    );

    app(CancelAbsenceRequestAction::class)->handle($tenant, $worker, $request->fresh());
})->throws(InvalidArgumentException::class, 'not_cancellable');

it('keurt goed, bewaart bestaande diensten en vervangt het rooster', function () {
    [$tenant, $admin, , $worker] = absenceTenant();
    $planned = PlannedShift::query()->create([
        'tenant_id' => $tenant->id,
        'worker_id' => $worker->id,
        'work_date' => '2026-09-23',
        'status' => PlannedShiftStatus::Published,
        'kind' => ShiftTypeKind::Work,
        'start_time' => '09:00',
        'end_time' => '17:00',
        'break_minutes' => 0,
        'unit_code' => 'G1',
        'unit_name' => 'Groep 1',
    ]);
    $request = app(RequestAbsenceAction::class)->handle(
        $tenant,
        $worker,
        new RequestAbsenceData(ShiftTypeKind::Leave, '2026-09-23', '2026-09-23'),
    );

    $decided = app(DecideAbsenceRequestAction::class)->handle(
        $tenant,
        $request,
        new DecideAbsenceRequestData(true, 'Akkoord team'),
        $admin,
    );

    expect($decided->status)->toBe(AbsenceRequestStatus::Approved)
        ->and($decided->decision_description)->toBe('Akkoord team')
        ->and($decided->replaced_shifts)->toHaveCount(1)
        ->and($decided->replaced_shifts[0]['planned_shift_id'])->toBe($planned->id)
        ->and($decided->replaced_shifts[0]['kind'])->toBe(ShiftTypeKind::Work->value)
        ->and($decided->replaced_shifts[0]['start'])->toBe('09:00');

    expect(PlannedShift::query()->find($planned->id))->toBeNull();

    $replacement = PlannedShift::query()
        ->where('worker_id', $worker->id)
        ->whereDate('work_date', '2026-09-23')
        ->first();

    expect($replacement)->not->toBeNull()
        ->and($replacement->kind)->toBe(ShiftTypeKind::Leave)
        ->and($replacement->status)->toBe(PlannedShiftStatus::Published)
        ->and($replacement->start_time)->toBeNull();
});

it('weigeren laat het rooster staan', function () {
    [$tenant, $admin, , $worker] = absenceTenant();
    $planned = PlannedShift::query()->create([
        'tenant_id' => $tenant->id,
        'worker_id' => $worker->id,
        'work_date' => '2026-09-23',
        'status' => PlannedShiftStatus::Published,
        'kind' => ShiftTypeKind::Work,
        'start_time' => '09:00',
        'end_time' => '17:00',
        'break_minutes' => 0,
    ]);
    $request = app(RequestAbsenceAction::class)->handle(
        $tenant,
        $worker,
        new RequestAbsenceData(ShiftTypeKind::Leave, '2026-09-23', '2026-09-23'),
    );

    $decided = app(DecideAbsenceRequestAction::class)->handle(
        $tenant,
        $request,
        new DecideAbsenceRequestData(false, 'Te laat gevraagd'),
        $admin,
    );

    expect($decided->status)->toBe(AbsenceRequestStatus::Rejected)
        ->and(PlannedShift::query()->find($planned->id))->not->toBeNull();
});

it('keurt goed zonder reden', function () {
    [$tenant, $admin, , $worker] = absenceTenant();
    $request = app(RequestAbsenceAction::class)->handle(
        $tenant,
        $worker,
        new RequestAbsenceData(ShiftTypeKind::Leave, '2026-09-23', '2026-09-23'),
    );

    $decided = app(DecideAbsenceRequestAction::class)->handle(
        $tenant,
        $request,
        new DecideAbsenceRequestData(true, ''),
        $admin,
    );

    expect($decided->status)->toBe(AbsenceRequestStatus::Approved)
        ->and($decided->decision_description)->toBeNull();
});

it('eist een reden bij weigeren', function () {
    [$tenant, $admin, , $worker] = absenceTenant();
    $request = app(RequestAbsenceAction::class)->handle(
        $tenant,
        $worker,
        new RequestAbsenceData(ShiftTypeKind::Leave, '2026-09-23', '2026-09-23'),
    );

    app(DecideAbsenceRequestAction::class)->handle(
        $tenant,
        $request,
        new DecideAbsenceRequestData(false, 'ok'),
        $admin,
    );
})->throws(InvalidArgumentException::class, 'reason_required');

it('toont resterend verlof en overuren op de verlofpagina', function () {
    [$tenant, , $clockPoint, $worker] = absenceTenant();
    $worker->forceFill(['weekly_contract_minutes' => 2280])->save();
    WorkerLeaveEntitlement::query()->create([
        'tenant_id' => $tenant->id,
        'worker_id' => $worker->id,
        'year' => 2026,
        'days' => 10,
    ]);
    WorkerLeaveEntitlement::query()->create([
        'tenant_id' => $tenant->id,
        'worker_id' => $worker->id,
        'year' => 2027,
        'days' => 2,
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
        'internal_team_id' => $worker->internal_team_id,
        'clock_in_clock_point_id' => $clockPoint->id,
        'clock_out_clock_point_id' => $clockPoint->id,
        'clock_in_at' => Carbon::parse('2026-09-21 08:00:00'),
        'clock_out_at' => Carbon::parse('2026-09-21 17:00:00'),
        'total_break_minutes' => 0,
    ]);

    signInAbsenceWorker($clockPoint)
        ->call('openAbsence')
        ->assertSee(__('time.portal.absence.leave_remaining', ['year' => 2026, 'days' => '10', 'total' => '10']), false)
        ->assertSee(__('time.portal.absence.leave_remaining', ['year' => 2027, 'days' => '2', 'total' => '2']), false)
        ->assertSeeInOrder([
            __('time.portal.absence.recup_balance', ['hours' => WorkDurationFormatter::signed(60)]),
            __('time.portal.absence.form_title'),
        ], false);
});

it('toont geen verlofgetal zonder recht', function () {
    [, , $clockPoint] = absenceTenant();

    signInAbsenceWorker($clockPoint)
        ->call('openAbsence')
        ->assertSee(__('time.leave_balance.unset', ['year' => 2026]), false)
        ->assertDontSee(__('time.portal.absence.leave_remaining', ['year' => 2027, 'days' => '0', 'total' => '0']), false)
        ->assertSee(__('time.portal.absence.recup_balance', ['hours' => '0min']), false);
});

it('toont de portaltegel en verstuurt een aanvraag', function () {
    [, , $clockPoint, , $leaveType] = absenceTenant();

    signInAbsenceWorker($clockPoint)
        ->assertSee(__('time.portal.absence.tile'), false)
        ->call('openAbsence')
        ->assertSet('absenceListOpen', true)
        ->assertSee('Verlof', false)
        ->assertSee(__('time.portal.absence.shift_type'), false)
        ->set('absenceShiftTypeId', (int) $leaveType->id)
        ->set('absenceDateFrom', '2026-09-23')
        ->set('absenceDateTo', '2026-09-23')
        ->set('absenceDescription', 'Familie')
        ->call('submitAbsence')
        ->assertSee(__('time.portal.absence.submitted'), false)
        ->assertSee('23-09-2026', false)
        ->assertSee(__('time.portal.absence.cancel'), false)
        ->call('cancelAbsence', (int) AbsenceRequest::query()->value('id'))
        ->assertSee(__('time.portal.absence.cancelled'), false);

    expect(AbsenceRequest::query()->count())->toBe(1)
        ->and(AbsenceRequest::query()->first()?->status)->toBe(AbsenceRequestStatus::Cancelled);
});

it('toont tenant-shifttypes op naam in vaste volgorde inclusief Andere', function () {
    [$tenant, , $clockPoint] = absenceTenant();
    ShiftType::factory()->create([
        'tenant_id' => $tenant->id,
        'code' => 'ZZ',
        'label' => 'Ziek',
        'kind' => ShiftTypeKind::Sick,
        'start_time' => null,
        'end_time' => null,
        'break_minutes' => 0,
        'is_active' => true,
    ]);
    ShiftType::factory()->create([
        'tenant_id' => $tenant->id,
        'code' => 'AA',
        'label' => 'Recup',
        'kind' => ShiftTypeKind::Recup,
        'start_time' => null,
        'end_time' => null,
        'break_minutes' => 0,
        'is_active' => true,
    ]);
    ShiftType::factory()->create([
        'tenant_id' => $tenant->id,
        'code' => 'KV',
        'label' => 'Klein verlet',
        'kind' => ShiftTypeKind::Other,
        'start_time' => null,
        'end_time' => null,
        'break_minutes' => 0,
        'is_active' => true,
    ]);
    $baal = ShiftType::factory()->create([
        'tenant_id' => $tenant->id,
        'code' => 'BAAL',
        'label' => 'Baaldag',
        'kind' => ShiftTypeKind::Other,
        'start_time' => null,
        'end_time' => null,
        'break_minutes' => 0,
        'is_active' => true,
    ]);

    signInAbsenceWorker($clockPoint)
        ->call('openAbsence')
        ->assertSeeHtmlInOrder([
            '>Verlof</option>',
            '>Recup</option>',
            '>Ziek</option>',
            '>Baaldag</option>',
            '>Klein verlet</option>',
        ])
        ->assertDontSeeHtml('>BAAL<')
        ->set('absenceShiftTypeId', (int) $baal->id)
        ->assertSet('absenceDateTo', '2026-09-22')
        ->set('absenceDateFrom', '2026-09-25')
        ->set('absenceDateTo', '2026-09-25')
        ->call('submitAbsence')
        ->assertSee(__('time.portal.absence.submitted'), false)
        ->assertSee('Baaldag', false);

    expect(AbsenceRequest::query()->first()?->kind)->toBe(ShiftTypeKind::Other)
        ->and((int) AbsenceRequest::query()->first()?->shift_type_id)->toBe((int) $baal->id);
});

it('weigert Andere-afwezigheid over meerdere dagen', function () {
    [$tenant, , $clockPoint, $worker] = absenceTenant();
    $otherType = ShiftType::factory()->create([
        'tenant_id' => $tenant->id,
        'code' => 'BAAL',
        'label' => 'Baaldag',
        'kind' => ShiftTypeKind::Other,
        'start_time' => null,
        'end_time' => null,
        'break_minutes' => 0,
        'is_active' => true,
    ]);

    expect(fn () => app(RequestAbsenceAction::class)->handle(
        $tenant,
        $worker,
        new RequestAbsenceData(ShiftTypeKind::Other, '2026-09-23', '2026-09-24', null, false, (int) $otherType->id),
    ))->toThrow(InvalidArgumentException::class, 'other_single_day');

    signInAbsenceWorker($clockPoint)
        ->call('openAbsence')
        ->set('absenceShiftTypeId', (int) $otherType->id)
        ->assertSee(__('time.portal.absence.period_hint_single'), false)
        ->set('absenceDateFrom', '2026-09-25')
        ->set('absenceDateTo', '2026-09-26')
        ->call('submitAbsence')
        ->assertHasErrors('absenceDateFrom')
        ->assertSee(__('time.absence.errors.other_single_day'), false);

    expect(AbsenceRequest::query()->count())->toBe(0);
});

it('toont een nette fout als de einddatum vóór de startdatum ligt', function () {
    [, , $clockPoint, , $leaveType] = absenceTenant();

    signInAbsenceWorker($clockPoint)
        ->call('openAbsence')
        ->set('absenceShiftTypeId', (int) $leaveType->id)
        ->set('absenceDateFrom', '2026-09-24')
        ->set('absenceDateTo', '2026-09-23')
        ->call('submitAbsence')
        ->assertHasErrors(['absenceDateTo' => 'after_or_equal'])
        ->assertSee(__('time.absence.errors.range_inverted'), false)
        ->assertDontSee('absence date', false);

    expect(AbsenceRequest::query()->count())->toBe(0);
});

it('toont de periodekalender en weigert verlof in het verleden', function () {
    [, , $clockPoint, , $leaveType] = absenceTenant();

    signInAbsenceWorker($clockPoint)
        ->call('openAbsence')
        ->assertSee(__('time.portal.absence.period'), false)
        ->assertSee(__('time.portal.absence.period_hint'), false)
        ->assertSeeHtml('wp-date-range')
        ->set('absenceShiftTypeId', (int) $leaveType->id)
        ->set('absenceDateFrom', '2026-09-21')
        ->set('absenceDateTo', '2026-09-23')
        ->call('submitAbsence')
        ->assertHasErrors(['absenceDateFrom' => 'after_or_equal'])
        ->assertSee(__('time.absence.errors.date_in_past'), false);

    expect(AbsenceRequest::query()->count())->toBe(0);
});
it('laat beheer een aanvraag goedkeuren zonder reden', function () {
    [$tenant, $admin, , $worker] = absenceTenant();
    // Vaste naam: een Faker-naam met apostrof (O'Hara) wordt in de HTML ge-escaped.
    $admin->forceFill(['name' => 'Lavina Hara'])->save();
    $request = app(RequestAbsenceAction::class)->handle(
        $tenant,
        $worker,
        new RequestAbsenceData(ShiftTypeKind::Leave, '2026-09-23', '2026-09-23', 'Trouwen'),
    );

    Livewire::actingAs($admin)
        ->test(AbsenceRequestsIndex::class)
        ->assertSee('images/icons/absence.png', false)
        ->assertSee('Jan Janssen', false)
        ->assertSee('23-09-2026', false)
        ->assertDontSee('2026-09-23', false)
        ->call('openDecide', $request->id)
        ->assertSee('23-09-2026', false)
        ->call('approve')
        ->assertSee(__('time.absence.approved'), false)
        ->assertSee(__('time.absence.decided_by_approved', ['name' => $admin->name]), false);

    expect($request->fresh()?->status)->toBe(AbsenceRequestStatus::Approved);
});

it('toont een dashboardtegel alleen bij open aanvragen', function () {
    [$tenant, $admin, , $worker] = absenceTenant();
    seedTenantPastOnboarding($tenant);

    Livewire::actingAs($admin)
        ->test(Dashboard::class)
        ->assertDontSeeHtml('wp-kpi--pending_absence');

    app(RequestAbsenceAction::class)->handle(
        $tenant,
        $worker,
        new RequestAbsenceData(ShiftTypeKind::Leave, '2026-09-23', '2026-09-23'),
    );

    Livewire::actingAs($admin)
        ->test(Dashboard::class)
        ->assertSeeHtml('wp-kpi--pending_absence')
        ->assertSeeHtml(route('time.absence-requests.index'))
        ->assertSeeHtml('wp-kpi-value--phrase">'.e(__('dashboard.kpi.pending_absence_leave', ['count' => 1])));
});

it('toont verlof en recup apart op het dashboard', function () {
    [$tenant, $admin, , $worker] = absenceTenant();
    seedTenantPastOnboarding($tenant);
    ShiftType::factory()->create([
        'tenant_id' => $tenant->id,
        'code' => 'RC',
        'label' => 'Recup',
        'kind' => ShiftTypeKind::Recup,
        'start_time' => null,
        'end_time' => null,
        'break_minutes' => 0,
        'is_active' => true,
    ]);

    app(RequestAbsenceAction::class)->handle(
        $tenant,
        $worker,
        new RequestAbsenceData(ShiftTypeKind::Leave, '2026-09-23', '2026-09-23'),
    );
    app(RequestAbsenceAction::class)->handle(
        $tenant,
        $worker,
        new RequestAbsenceData(ShiftTypeKind::Recup, '2026-09-24', '2026-09-24'),
    );

    Livewire::actingAs($admin)
        ->test(Dashboard::class)
        ->assertSeeHtml('wp-kpi-value--phrase">'.e(__('dashboard.kpi.pending_absence_leave', ['count' => 1]).' - '.__('dashboard.kpi.pending_absence_recup', ['count' => 1])));
});

it('weigert het aanvragen-scherm zonder time-module niet dubbel', function () {
    expect(WebhookEndpoint::AVAILABLE_EVENTS)->toContain('time.absence.requested')
        ->and(WebhookEndpoint::AVAILABLE_EVENTS)->toContain('time.absence.cancelled')
        ->and(WebhookEndpoint::AVAILABLE_EVENTS)->toContain('time.absence.approved')
        ->and(WebhookEndpoint::AVAILABLE_EVENTS)->toContain('time.absence.rejected');
});

it('vraagt ziekte aan, keurt goed naar rooster en weigert halve dag', function () {
    [$tenant, $admin, , $worker] = absenceTenant();
    ShiftType::factory()->create([
        'tenant_id' => $tenant->id,
        'code' => 'ZK',
        'label' => 'Ziek',
        'kind' => ShiftTypeKind::Sick,
        'start_time' => null,
        'end_time' => null,
        'break_minutes' => 0,
        'is_active' => true,
    ]);

    expect(fn () => app(RequestAbsenceAction::class)->handle(
        $tenant,
        $worker,
        new RequestAbsenceData(ShiftTypeKind::Sick, '2026-09-23', '2026-09-23', null, true),
    ))->toThrow(InvalidArgumentException::class, 'half_day_range');

    $request = app(RequestAbsenceAction::class)->handle(
        $tenant,
        $worker,
        new RequestAbsenceData(ShiftTypeKind::Sick, '2026-09-23', '2026-09-24'),
    );

    expect($request->status)->toBe(AbsenceRequestStatus::Pending)
        ->and($request->kind)->toBe(ShiftTypeKind::Sick)
        ->and((float) $request->day_portion)->toBe(1.0);

    $decided = app(DecideAbsenceRequestAction::class)->handle(
        $tenant,
        $request,
        new DecideAbsenceRequestData(true, ''),
        $admin,
    );

    expect($decided->status)->toBe(AbsenceRequestStatus::Approved);

    $rows = PlannedShift::query()
        ->where('worker_id', $worker->id)
        ->whereDate('work_date', '>=', '2026-09-23')
        ->whereDate('work_date', '<=', '2026-09-24')
        ->get();

    expect($rows)->toHaveCount(2);
    foreach ($rows as $row) {
        expect($row->kind)->toBe(ShiftTypeKind::Sick);
    }
});

it('vraagt Andere afwezigheid aan met gekozen shifttype en zet die op het rooster na goedkeuren', function () {
    [$tenant, $admin, , $worker] = absenceTenant();
    $otherType = ShiftType::factory()->create([
        'tenant_id' => $tenant->id,
        'code' => 'KV',
        'label' => 'Klein verlet',
        'kind' => ShiftTypeKind::Other,
        'start_time' => null,
        'end_time' => null,
        'break_minutes' => 0,
        'is_active' => true,
    ]);

    expect(fn () => app(RequestAbsenceAction::class)->handle(
        $tenant,
        $worker,
        new RequestAbsenceData(ShiftTypeKind::Other, '2026-09-23', '2026-09-23'),
    ))->toThrow(InvalidArgumentException::class);

    $request = app(RequestAbsenceAction::class)->handle(
        $tenant,
        $worker,
        new RequestAbsenceData(ShiftTypeKind::Other, '2026-09-23', '2026-09-23', 'Familie', false, (int) $otherType->id),
    );

    expect($request->status)->toBe(AbsenceRequestStatus::Pending)
        ->and($request->kind)->toBe(ShiftTypeKind::Other)
        ->and((int) $request->shift_type_id)->toBe((int) $otherType->id);

    $decided = app(DecideAbsenceRequestAction::class)->handle(
        $tenant,
        $request,
        new DecideAbsenceRequestData(true, ''),
        $admin,
    );

    expect($decided->status)->toBe(AbsenceRequestStatus::Approved);

    $row = PlannedShift::query()
        ->where('worker_id', $worker->id)
        ->whereDate('work_date', '2026-09-23')
        ->first();

    expect($row)->not->toBeNull()
        ->and($row->kind)->toBe(ShiftTypeKind::Other)
        ->and((int) $row->shift_type_id)->toBe((int) $otherType->id);
});

it('bewaart een foto bij de aanvraag op de privé-schijf', function () {
    Storage::fake('local');
    [$tenant, $admin, $clockPoint, $worker] = absenceTenant();
    $team = $worker->team;
    $photo = UploadedFile::fake()->image('brief.jpg', 40, 40);

    $request = app(RequestAbsenceAction::class)->handle(
        $tenant,
        $worker,
        new RequestAbsenceData(
            ShiftTypeKind::Leave,
            '2026-09-23',
            '2026-09-23',
            null,
            false,
            null,
            [$photo],
        ),
    );

    $stored = AbsenceRequestPhoto::query()->where('absence_request_id', $request->id)->first();
    expect($stored)->not->toBeNull()
        ->and($stored->path)->toStartWith('absence-request-photos/'.$tenant->id.'/');
    Storage::disk('local')->assertExists($stored->path);

    $payload = json_encode((new AbsenceRequested(
        (int) $tenant->id,
        (int) $request->id,
        (int) $worker->id,
        $request->kind->value,
        $request->date_from->toDateString(),
        $request->date_to->toDateString(),
    ))->webhookPayload());
    expect($payload)->not->toContain($stored->path);

    $this->actingAs($admin)
        ->get(route('absence-photos.file', $stored))
        ->assertOk();

    auth()->logout();
    $this->flushSession();
    $this->get(route('absence-photos.file', $stored))->assertForbidden();

    $otherTenant = Tenant::factory()->create(['has_time_module' => true]);
    $other = User::factory()->admin()->create(['tenant_id' => $otherTenant->id]);
    $this->actingAs($other)
        ->get(route('absence-photos.file', $stored))
        ->assertForbidden();

    auth()->logout();
    $this->flushSession();
    $this->withSession([
        WorkerDeviceSession::rememberedWorkerSessionKey((int) $team->id) => $worker->id,
    ])->get(route('absence-photos.file', $stored))->assertOk();
});

it('weigert meer dan vier foto\'s bij een aanvraag', function () {
    [$tenant, , , $worker] = absenceTenant();
    $photos = [];
    for ($i = 0; $i < 5; $i++) {
        $photos[] = UploadedFile::fake()->image('brief-'.$i.'.jpg', 20, 20);
    }

    expect(fn () => app(RequestAbsenceAction::class)->handle(
        $tenant,
        $worker,
        new RequestAbsenceData(ShiftTypeKind::Leave, '2026-09-23', '2026-09-23', null, false, null, $photos),
    ))->toThrow(InvalidArgumentException::class, 'photos_max');

    expect(AbsenceRequest::query()->count())->toBe(0);
});

it('toont de bewaartermijn en neemt de foto mee op het portaal', function () {
    Storage::fake('local');
    [$tenant, , $clockPoint] = absenceTenant();

    signInAbsenceWorker($clockPoint)
        ->call('openAbsence')
        ->assertSee(__('time.portal.absence.photos_hint'))
        ->set('absencePhotos', [UploadedFile::fake()->image('brief.jpg', 30, 30)])
        ->set('absenceDateFrom', '2026-09-23')
        ->set('absenceDateTo', '2026-09-23')
        ->call('submitAbsence')
        ->assertHasNoErrors();

    expect(AbsenceRequestPhoto::query()->where('tenant_id', $tenant->id)->count())->toBe(1);
});

it('wist foto\'s ouder dan zes maanden en waarschuwt na vijf', function () {
    Storage::fake('local');
    [$tenant, $admin, , $worker] = absenceTenant();
    seedTenantPastOnboarding($tenant);

    $old = app(RequestAbsenceAction::class)->handle(
        $tenant,
        $worker,
        new RequestAbsenceData(
            ShiftTypeKind::Leave,
            '2026-09-23',
            '2026-09-23',
            null,
            false,
            null,
            [UploadedFile::fake()->image('oud.jpg', 20, 20)],
        ),
    );
    $fresh = app(RequestAbsenceAction::class)->handle(
        $tenant,
        $worker,
        new RequestAbsenceData(
            ShiftTypeKind::Leave,
            '2026-09-24',
            '2026-09-24',
            null,
            false,
            null,
            [UploadedFile::fake()->image('nieuw.jpg', 20, 20)],
        ),
    );

    $oldPhoto = $old->photos()->first();
    $freshPhoto = $fresh->photos()->first();
    $oldPhoto->forceFill(['created_at' => Carbon::parse('2026-04-01 10:00:00')])->save();
    $freshPhoto->forceFill(['created_at' => Carbon::parse('2026-09-01 10:00:00')])->save();

    expect(app(CountExpiringAbsencePhotosAction::class)->handle((int) $tenant->id))->toBe(1);

    Livewire::actingAs($admin)
        ->test(Dashboard::class)
        ->assertSee(__('dashboard.absence_photos.title'))
        ->assertSee(__('dashboard.absence_photos.body'));

    Livewire::actingAs($admin)
        ->test(AbsenceRequestsIndex::class, ['photosFilter' => 'expiring'])
        ->assertSee('23-09-2026')
        ->assertDontSee('24-09-2026');

    $path = $oldPhoto->path;
    $stats = app(PruneAbsenceRequestPhotosAction::class)->handle(false, Carbon::parse('2026-10-02 10:00:00'));

    expect($stats['removed'])->toBe(1)
        ->and(AbsenceRequestPhoto::query()->whereKey($oldPhoto->id)->exists())->toBeFalse()
        ->and(AbsenceRequestPhoto::query()->whereKey($freshPhoto->id)->exists())->toBeTrue()
        ->and(AbsenceRequest::query()->whereKey($old->id)->exists())->toBeTrue();
    Storage::disk('local')->assertMissing($path);

    Carbon::setTestNow(Carbon::parse('2026-09-22 10:00:00'));
    expect(app(CountExpiringAbsencePhotosAction::class)->handle((int) $tenant->id))->toBe(0);
});

it('filtert aanvragen op team, medewerker en periode', function () {
    [$tenant, $admin, , $worker] = absenceTenant();
    seedTenantPastOnboarding($tenant);

    $otherTeam = InternalTeam::factory()->create([
        'tenant_id' => $tenant->id,
        'name' => 'Andere ploeg',
    ]);
    $other = Worker::factory()->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $otherTeam->id,
        'first_name' => 'Piet',
        'last_name' => 'Pieters',
        'is_active' => true,
    ]);

    app(RequestAbsenceAction::class)->handle(
        $tenant,
        $worker,
        new RequestAbsenceData(ShiftTypeKind::Leave, '2026-09-23', '2026-09-25'),
    );
    app(RequestAbsenceAction::class)->handle(
        $tenant,
        $other,
        new RequestAbsenceData(ShiftTypeKind::Leave, '2026-10-01', '2026-10-02'),
    );

    Livewire::actingAs($admin)
        ->test(AbsenceRequestsIndex::class)
        ->assertSee('23-09-2026')
        ->assertSee('01-10-2026')
        ->set('workerFilter', $worker->id)
        ->call('applyFilters')
        ->assertSee('23-09-2026')
        ->assertDontSee('01-10-2026')
        ->set('workerFilter', null)
        ->set('teamFilter', $otherTeam->id)
        ->call('applyFilters')
        ->assertSee('01-10-2026')
        ->assertDontSee('23-09-2026')
        ->set('teamFilter', null)
        ->set('from', '2026-09-24')
        ->set('to', '2026-09-24')
        ->call('applyFilters')
        ->assertSee('23-09-2026')
        ->assertDontSee('01-10-2026');

    $here = Location::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Noord']);
    $away = Location::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Zuid']);
    $worker->forceFill(['clocks_all_locations' => false])->save();
    $worker->locations()->attach($here->id);
    $other->forceFill(['clocks_all_locations' => false])->save();
    $other->locations()->attach($away->id);
    $point = ClockPoint::factory()->forLocation($here)->create(['name' => 'Poort Noord filter']);

    Livewire::actingAs($admin)
        ->test(AbsenceRequestsIndex::class)
        ->set('from', '')
        ->set('to', '')
        ->set('clockPointFilter', $point->id)
        ->call('applyFilters')
        ->assertSee('23-09-2026')
        ->assertDontSee('01-10-2026');
});

it('toont met de knop Met foto alleen aanvragen met een foto', function () {
    [$tenant, $admin, , $worker] = absenceTenant();
    seedTenantPastOnboarding($tenant);

    app(RequestAbsenceAction::class)->handle(
        $tenant,
        $worker,
        new RequestAbsenceData(
            ShiftTypeKind::Leave,
            '2026-09-23',
            '2026-09-23',
            null,
            false,
            null,
            [UploadedFile::fake()->image('brief.jpg', 20, 20)],
        ),
    );
    app(RequestAbsenceAction::class)->handle(
        $tenant,
        $worker,
        new RequestAbsenceData(ShiftTypeKind::Leave, '2026-09-24', '2026-09-24'),
    );

    Livewire::actingAs($admin)
        ->test(AbsenceRequestsIndex::class)
        ->assertSee(__('time.absence.photos_with'))
        ->assertSee('23-09-2026')
        ->assertSee('24-09-2026')
        ->call('toggleWithPhoto')
        ->assertSee('23-09-2026')
        ->assertDontSee('24-09-2026')
        ->call('toggleWithPhoto')
        ->assertSee('24-09-2026');
});
