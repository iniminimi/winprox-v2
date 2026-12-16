<?php

use App\Actions\Tasks\CompleteTaskAction;
use App\Actions\Tasks\StartTaskAction;
use App\Actions\Time\AutoCloseStaleWorkShiftsAction;
use App\Actions\Time\BuildTimePresenceDashboardAction;
use App\Enums\TimePresenceStatusFilter;
use App\Actions\Time\ClockInAction;
use App\Actions\Time\CreateClockPointAction;
use App\Actions\Time\UpdateClockPointAction;
use App\Actions\Time\ClockOutAction;
use App\Actions\Time\EndWorkBreakAction;
use App\Actions\Time\StartWorkBreakAction;
use App\Actions\Time\ManualClockInWorkShiftAction;
use App\Actions\Time\ScheduleClockPointQrRecommendationAction;
use App\Actions\Time\UpdateTenantTimeQrRotationMonthsAction;
use App\Enums\BreakType;
use App\Enums\ClockSource;
use App\Enums\ShiftTypeKind;
use App\Enums\WorkShiftStatus;
use App\Livewire\Public\TimePortal;
use App\Livewire\Time\ClockPointsIndex;
use App\Livewire\Time\PresenceIndex;
use App\Livewire\Time\ShiftsIndex;
use App\Models\ClockPoint;
use App\Models\InternalTeam;
use App\Models\Issue;
use App\Models\Location;
use App\Models\PlannedShift;
use App\Models\ShiftType;
use App\Models\Task;
use App\Models\Tenant;
use App\Models\Unit;
use App\Models\User;
use App\Models\Worker;
use App\Models\WorkerDevice;
use App\Models\WorkBreak;
use App\Models\WorkShift;
use App\Models\WorkShiftTaskLog;
use App\Support\Portal\WorkerVerification;
use App\Support\Tenancy;
use App\Support\Time\ClockDisplayQr;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

function timeTenantWithAdmin(): array
{
    $tenant = Tenant::factory()->create(['has_time_module' => true]);
    Tenancy::actAs($tenant->id);
    $admin = User::factory()->create([
        'tenant_id' => $tenant->id,
        'role' => User::ROLE_ADMIN,
    ]);

    return [$tenant, $admin];
}

it('laat een admin het time-aanwezigheidsscherm met icoon openen', function () {
    [$tenant, $admin] = timeTenantWithAdmin();

    $this->actingAs($admin)
        ->get(route('time.presence.index'))
        ->assertOk()
        ->assertDontSee('video/assistant_time.mp4', false)
        ->assertDontSee('wp-page-icon--assistant', false)
        ->assertSee('wp-page-icon', false)
        ->assertDontSee('wp-kpi--has-assistant', false);
});

it('laadt afwezige werknemers in board-dashboard', function () {
    [$tenant, $admin] = timeTenantWithAdmin();
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    $clockPoint = ClockPoint::factory()->create(['tenant_id' => $tenant->id]);
    $clockedIn = Worker::factory()->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $team->id,
    ]);
    Worker::factory()->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $team->id,
    ]);
    app(ClockInAction::class)->handle($clockedIn, $clockPoint);

    $teamIds = InternalTeam::query()->where('is_active', true)->pluck('id')->map(fn ($id) => (int) $id)->all();
    $dashboard = app(BuildTimePresenceDashboardAction::class)->handle(
        $tenant->id,
        null,
        null,
        null,
        '',
        TimePresenceStatusFilter::All,
        $teamIds,
        true,
    );

    expect($dashboard->kpis->notClockedIn)->toBe(1)
        ->and($dashboard->teamBuckets->sum('absentCount'))->toBe(1)
        ->and($dashboard->teamBuckets->flatMap(fn ($b) => $b->absentWorkers)->count())->toBe(1);
});

it('toont afwezige werknemers in board-weergave', function () {
    [$tenant, $admin] = timeTenantWithAdmin();
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Onderhoud']);
    $clockPoint = ClockPoint::factory()->create(['tenant_id' => $tenant->id]);
    $clockedIn = Worker::factory()->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $team->id,
        'first_name' => 'Jan',
        'last_name' => 'Aanwezig',
    ]);
    $absent = Worker::factory()->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $team->id,
        'first_name' => 'Piet',
        'last_name' => 'Afwezig',
    ]);
    app(ClockInAction::class)->handle($clockedIn, $clockPoint);

    Livewire::actingAs($admin)
        ->test(PresenceIndex::class)
        ->assertSet('viewMode', 'board')
        ->assertSee('Jan Aanwezig', false)
        ->assertSee('Piet Afwezig', false);
});

it('opent uren van de uitvoerder voor de laatste drie weken vanuit aanwezigheid', function () {
    [$tenant, $admin] = timeTenantWithAdmin();
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    $clockPoint = ClockPoint::factory()->create(['tenant_id' => $tenant->id]);
    $worker = Worker::factory()->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $team->id,
        'first_name' => 'Lina',
        'last_name' => 'Uren',
    ]);
    app(ClockInAction::class)->handle($worker, $clockPoint);

    $from = now()->subWeeks(3)->format('Y-m-d');
    $to = now()->format('Y-m-d');
    $hoursUrl = route('time.shifts.index', [
        'worker' => $worker->id,
        'from' => $from,
        'to' => $to,
    ], false);

    Livewire::actingAs($admin)
        ->test(PresenceIndex::class)
        ->assertSee(e($hoursUrl), false);

    Livewire::actingAs($admin)
        ->withQueryParams([
            'worker' => $worker->id,
            'from' => $from,
            'to' => $to,
        ])
        ->test(ShiftsIndex::class)
        ->assertSet('workerFilter', $worker->id)
        ->assertSet('from', $from)
        ->assertSet('to', $to);
});

it('toont Aanwezigheid als paginatitel in plaats van Time', function () {
    [$tenant, $admin] = timeTenantWithAdmin();

    Livewire::actingAs($admin)
        ->test(PresenceIndex::class)
        ->assertSeeHtml('>'.e(__('time.presence.title')).'</h1>')
        ->assertDontSeeHtml('>'.e(__('time.title')).'</h1>');
});

it('toont Uren als paginatitel in plaats van Time', function () {
    [$tenant, $admin] = timeTenantWithAdmin();

    $today = now()->toDateString();

    Livewire::actingAs($admin)
        ->test(ShiftsIndex::class)
        ->assertSet('from', $today)
        ->assertSet('to', $today)
        ->assertSeeHtml('>'.e(__('time.nav.shifts')).'</h1>')
        ->assertDontSeeHtml('>'.e(__('time.title')).'</h1>');
});

it('toont een pauze op een nog open dienst', function () {
    [$tenant, $admin] = timeTenantWithAdmin();
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    $worker = Worker::factory()->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $team->id,
    ]);
    $clockPoint = ClockPoint::factory()->create(['tenant_id' => $tenant->id]);
    $start = Carbon::parse('2026-10-13 10:00:00');
    $this->travelTo($start);

    $shift = app(ClockInAction::class)->handle($worker, $clockPoint);
    $this->travelTo($start->copy()->addHour());
    app(StartWorkBreakAction::class)->handle($worker, $shift);
    $this->travelTo($start->copy()->addHour()->addMinutes(15));
    app(EndWorkBreakAction::class)->handle($worker, $shift);

    expect($shift->fresh()->total_break_minutes)->toBe(0);

    Livewire::actingAs($admin)
        ->test(ShiftsIndex::class)
        ->assertSee(__('time.shifts.break_minutes', ['duration' => '15'.__('time.duration.minute_short')]), false)
        ->assertSee(__('time.shifts.break_range', ['start' => '11:00', 'end' => '11:15']), false);
});

it('toont de geplande dienst (code en uren) op de shiftkaart', function () {
    [$tenant, $admin] = timeTenantWithAdmin();
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    $worker = Worker::factory()->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $team->id,
    ]);
    $clockPoint = ClockPoint::factory()->create(['tenant_id' => $tenant->id]);

    $type = ShiftType::factory()->create([
        'tenant_id' => $tenant->id,
        'kind' => ShiftTypeKind::Work,
        'code' => 'AV',
        'is_active' => true,
    ]);
    PlannedShift::factory()->create([
        'tenant_id' => $tenant->id,
        'worker_id' => $worker->id,
        'work_date' => '2026-10-13',
        'kind' => ShiftTypeKind::Work,
        'shift_type_id' => $type->id,
        'start_time' => '18:00',
        'end_time' => '20:00',
    ]);

    $this->travelTo(Carbon::parse('2026-10-13 18:05:00'));
    app(ClockInAction::class)->handle($worker, $clockPoint);

    Livewire::actingAs($admin)
        ->test(ShiftsIndex::class)
        ->assertSee(__('time.shifts.planned_label'), false)
        ->assertSee('AV 18:00–20:00', false);
});

it('toont Clock Points als paginatitel en QR-rotatie standaard ingeklapt', function () {
    [$tenant, $admin] = timeTenantWithAdmin();

    Livewire::actingAs($admin)
        ->test(ClockPointsIndex::class)
        ->assertSeeHtml('>'.e(__('time.clock_points.title')).'</h1>')
        ->assertDontSeeHtml('>'.e(__('time.title')).'</h1>')
        ->assertDontSee('wp-time-nav', false)
        ->assertSee('video/assistant_time.mp4', false)
        ->assertSee('wp-page-icon--assistant', false)
        ->assertSee(__('time.clock_points.qr.rotation_title'))
        ->assertSee(__('time.clock_points.qr.renew'))
        ->assertSeeHtml('id="qr-renew-clock-point"')
        ->assertSeeHtml('x-data="{ open: false }"');
});

it('toont QR-vernieuwen als dropdown in plaats van een tweede lijst', function () {
    [$tenant, $admin] = timeTenantWithAdmin();
    ClockPoint::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Poort Noord', 'sort_order' => 1]);
    ClockPoint::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Poort Zuid', 'sort_order' => 2]);

    $html = Livewire::actingAs($admin)
        ->test(ClockPointsIndex::class)
        ->assertSeeHtml('id="qr-renew-clock-point"')
        ->assertSee('Poort Noord', false)
        ->assertSee('Poort Zuid', false)
        ->assertDontSeeHtml('clock-point-qr-rotate-')
        ->html();

    expect(substr_count($html, e(__('time.clock_points.qr.renew'))))->toBe(1);
});

it('toont naast de pil Scherm of het gekoppelde scherm online of offline is', function () {
    [$tenant, $admin] = timeTenantWithAdmin();
    $online = ClockPoint::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Ingang A', 'sort_order' => 1]);
    $offline = ClockPoint::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Ingang B', 'sort_order' => 2]);
    $online->forceFill([
        'display_id' => str_repeat('a', 24),
        'display_secret' => 'secret-online',
        'display_last_seen_at' => now()->subMinute(),
    ])->save();
    $offline->forceFill([
        'display_id' => str_repeat('b', 24),
        'display_secret' => 'secret-offline',
        'display_last_seen_at' => now()->subMinutes(10),
    ])->save();

    expect($online->refresh()->isDisplayOnline())->toBeTrue()
        ->and($offline->refresh()->isDisplayOnline())->toBeFalse();

    $html = Livewire::actingAs($admin)
        ->test(ClockPointsIndex::class)
        ->html();

    expect(substr_count($html, e(__('time.clock_displays.status.online'))))->toBe(1)
        ->and(substr_count($html, e(__('time.clock_displays.status.offline'))))->toBe(1);
});

it('toont afwezige werknemers in uitgeklapt team met status alle', function () {
    [$tenant, $admin] = timeTenantWithAdmin();
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Techniek']);
    Worker::factory()->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $team->id,
        'first_name' => 'Sara',
        'last_name' => 'Thuis',
    ]);

    Livewire::actingAs($admin)
        ->test(PresenceIndex::class)
        ->call('setViewMode', 'teams')
        ->set('teamFilter', $team->id)
        ->assertSee('Sara Thuis', false)
        ->assertSee(__('time.presence.team_summary_absent', ['count' => 1]), false);
});

it('wisselt tussen board-, teams- en locatie-weergave', function () {
    [$tenant, $admin] = timeTenantWithAdmin();
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Techniek']);
    $location = \App\Models\Location::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Hoofdkantoor']);
    $clockPoint = ClockPoint::factory()->create([
        'tenant_id' => $tenant->id,
        'location_id' => $location->id,
    ]);
    $worker = Worker::factory()->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $team->id,
    ]);
    app(ClockInAction::class)->handle($worker, $clockPoint);

    Livewire::actingAs($admin)
        ->test(PresenceIndex::class)
        ->assertSet('viewMode', 'board')
        ->assertSee('wp-time-presence-board', false)
        ->assertSee(__('time.presence.force_close'), false)
        ->assertSeeHtml('id="presence-view"')
        ->assertSeeHtml('id="presence-clock-point"')
        ->assertSee(__('time.manual_clock_in.button'), false)
        ->assertSee(__('common.list.filters_title'), false)
        ->assertSee(__('time.presence.view_modes'), false)
        ->call('setViewMode', 'teams')
        ->assertSet('viewMode', 'teams')
        ->assertSee('wp-time-presence-teams', false)
        ->call('setViewMode', 'locations')
        ->assertSet('viewMode', 'locations')
        ->assertSee('Hoofdkantoor', false);
});

it('zet oude teamkaarten-weergave om naar board', function () {
    [$tenant, $admin] = timeTenantWithAdmin();

    Livewire::actingAs($admin)
        ->test(PresenceIndex::class)
        ->call('setViewMode', 'cards')
        ->assertSet('viewMode', 'board');
});

it('laat een admin een urenstaat afdrukken', function () {
    [$tenant, $admin] = timeTenantWithAdmin();
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    $worker = Worker::factory()->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $team->id,
        'field_icon_slug' => 'heart',
    ]);
    $clockPoint = ClockPoint::factory()->create(['tenant_id' => $tenant->id]);
    app(ClockInAction::class)->handle($worker, $clockPoint);
    app(ClockOutAction::class)->handle($worker, $clockPoint);

    $this->actingAs($admin)
        ->get(route('time.shifts.print', [
            'from' => now()->startOfMonth()->format('Y-m-d'),
            'to' => now()->format('Y-m-d'),
        ]))
        ->assertOk()
        ->assertSee(__('time.print.title'), false)
        ->assertSee('wp-print-table', false);
});

it('klokt in met lockForUpdate en weigert dubbele open shift', function () {
    [$tenant] = timeTenantWithAdmin();
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    $worker = Worker::factory()->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $team->id,
        'field_icon_slug' => 'heart',
    ]);
    $clockPoint = ClockPoint::factory()->create(['tenant_id' => $tenant->id]);

    $clockIn = app(ClockInAction::class);
    $shift = $clockIn->handle($worker, $clockPoint);
    expect($shift->status)->toBe(WorkShiftStatus::Open);

    expect(fn () => $clockIn->handle($worker->fresh(), $clockPoint))
        ->toThrow(InvalidArgumentException::class, 'shift_already_open');
});

it('verplaatst open shift naar een ander clock point', function () {
    [$tenant] = timeTenantWithAdmin();
    Tenancy::actAs($tenant->id);
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    $worker = Worker::factory()->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $team->id,
        'field_icon_slug' => 'heart',
    ]);
    $locationA = \App\Models\Location::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Vestiging A']);
    $locationB = \App\Models\Location::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Vestiging B']);
    $clockA = ClockPoint::factory()->create([
        'tenant_id' => $tenant->id,
        'location_id' => $locationA->id,
        'name' => 'Ingang A',
    ]);
    $clockB = ClockPoint::factory()->create([
        'tenant_id' => $tenant->id,
        'location_id' => $locationB->id,
        'name' => 'Ingang B',
    ]);

    $first = app(ClockInAction::class)->handle($worker, $clockA);
    $moved = app(\App\Actions\Time\TransferOpenWorkShiftToClockPointAction::class)->handle($worker->fresh(), $clockB);

    expect($moved->id)->toBe($first->id)
        ->and($moved->status)->toBe(WorkShiftStatus::Open)
        ->and((int) $moved->clock_in_clock_point_id)->toBe($clockA->id)
        ->and((int) $moved->presence_clock_point_id)->toBe($clockB->id)
        ->and($moved->hasLocationHops())->toBeTrue()
        ->and(WorkShift::query()->where('worker_id', $worker->id)->count())->toBe(1)
        ->and(WorkShift::query()->where('worker_id', $worker->id)->where('status', WorkShiftStatus::Open)->count())->toBe(1);
});

it('toont op clock point B dat de worker elders is ingeklokt en laat verplaatsen', function () {
    [$tenant] = timeTenantWithAdmin();
    Tenancy::actAs($tenant->id);
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    $worker = Worker::factory()->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $team->id,
        'first_name' => 'Jan',
        'last_name' => 'Janssen',
        'field_icon_slug' => 'heart',
    ]);
    $locationA = \App\Models\Location::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Vestiging A']);
    $locationB = \App\Models\Location::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Vestiging B']);
    $clockA = ClockPoint::factory()->create([
        'tenant_id' => $tenant->id,
        'location_id' => $locationA->id,
        'name' => 'Ingang A',
        'qr_token' => 'transfer-clock-a',
    ]);
    $clockB = ClockPoint::factory()->create([
        'tenant_id' => $tenant->id,
        'location_id' => $locationB->id,
        'name' => 'Ingang B',
        'qr_token' => 'transfer-clock-b',
    ]);

    app(ClockInAction::class)->handle($worker, $clockA);

    Livewire::test(TimePortal::class, ['token' => 'transfer-clock-b'])
        ->set('first_name', 'Jan')
        ->set('last_name', 'Janssen')
        ->call('identifyWorker')
        ->set('sign_in_icon_slug', 'heart')
        ->call('signInWithIcon')
        ->call('transferToThisClockPoint')
        ->assertSet('flashMessage', __('time.portal.transferred'))
        ->assertSee('Ingang A', false);

    expect(WorkShift::query()->where('worker_id', $worker->id)->count())->toBe(1);
    $open = WorkShift::query()->where('worker_id', $worker->id)->where('status', WorkShiftStatus::Open)->first();
    expect($open)->not->toBeNull()
        ->and((int) $open->presence_clock_point_id)->toBe($clockB->id)
        ->and((int) $open->clock_in_clock_point_id)->toBe($clockA->id)
        ->and($open->hasLocationHops())->toBeTrue();
});

it('verplaatst automatisch bij inklokken als er elders al een open shift is', function () {
    [$tenant] = timeTenantWithAdmin();
    Tenancy::actAs($tenant->id);
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    $worker = Worker::factory()->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $team->id,
        'first_name' => 'Piet',
        'last_name' => 'Pieters',
        'field_icon_slug' => 'star',
    ]);
    $clockA = ClockPoint::factory()->create([
        'tenant_id' => $tenant->id,
        'qr_token' => 'auto-transfer-a',
    ]);
    $clockB = ClockPoint::factory()->create([
        'tenant_id' => $tenant->id,
        'qr_token' => 'auto-transfer-b',
    ]);

    app(ClockInAction::class)->handle($worker, $clockA);

    Livewire::test(TimePortal::class, ['token' => 'auto-transfer-b'])
        ->set('first_name', 'Piet')
        ->set('last_name', 'Pieters')
        ->call('identifyWorker')
        ->set('sign_in_icon_slug', 'star')
        ->call('signInWithIcon')
        ->call('clockIn')
        ->assertSet('flashMessage', __('time.portal.transferred'));

    expect(WorkShift::query()->where('worker_id', $worker->id)->count())->toBe(1);
    expect(WorkShift::query()->where('worker_id', $worker->id)->where('status', WorkShiftStatus::Open)->value('presence_clock_point_id'))
        ->toBe($clockB->id);
});

it('sluit een shift via uitklokken en berekent pauzeminuten', function () {
    [$tenant] = timeTenantWithAdmin();
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    $worker = Worker::factory()->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $team->id,
        'field_icon_slug' => 'heart',
    ]);
    $clockPoint = ClockPoint::factory()->create(['tenant_id' => $tenant->id]);

    $shift = app(ClockInAction::class)->handle($worker, $clockPoint);
    $shift->breaks()->create([
        'tenant_id' => $tenant->id,
        'started_at' => now()->subMinutes(30),
        'ended_at' => now()->subMinutes(15),
        'break_type' => \App\Enums\BreakType::Break,
    ]);

    $closed = app(ClockOutAction::class)->handle($worker, $clockPoint);
    expect($closed->status)->toBe(WorkShiftStatus::Closed)
        ->and($closed->total_break_minutes)->toBe(15);
});

it('laat een admin een open shift geforceerd sluiten met reden en auditlog', function () {
    [$tenant, $admin] = timeTenantWithAdmin();
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    $worker = Worker::factory()->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $team->id,
        'field_icon_slug' => 'heart',
    ]);
    $clockPoint = ClockPoint::factory()->create(['tenant_id' => $tenant->id]);
    $shift = app(ClockInAction::class)->handle($worker, $clockPoint);

    Livewire::actingAs($admin)
        ->test(PresenceIndex::class)
        ->call('openForceClose', $shift->id)
        ->set('forceCloseReason', 'Vergeten uit te klokken')
        ->call('confirmForceClose')
        ->assertHasNoErrors();

    expect($shift->fresh()->status)->toBe(WorkShiftStatus::ForceClosed)
        ->and($shift->fresh()->clock_out_at)->not->toBeNull();

    expect(DB::table('audit_logs')
        ->where('action', 'work_shift.force_closed')
        ->where('model_id', $shift->id)
        ->where('user_id', $admin->id)
        ->exists())->toBeTrue();
});

it('verbergt de standaard Clock Point-naam onder Aanmelden', function () {
    [$tenant] = timeTenantWithAdmin();
    ClockPoint::factory()->create([
        'tenant_id' => $tenant->id,
        'name' => __('team.clock_point_qr.default_name'),
        'qr_token' => 'generic-clock-name',
    ]);

    Livewire::test(TimePortal::class, ['token' => 'generic-clock-name'])
        ->assertSee(__('time.portal.title'), false)
        ->assertDontSeeHtml('<p class="wp-muted">'.e(__('team.clock_point_qr.default_name')).'</p>');
});

it('verbergt de oude standaardnaam Inloggen op Clock Point', function () {
    [$tenant] = timeTenantWithAdmin();
    ClockPoint::factory()->create([
        'tenant_id' => $tenant->id,
        'name' => 'Inloggen',
        'qr_token' => 'legacy-login-clock-name',
    ]);

    Livewire::test(TimePortal::class, ['token' => 'legacy-login-clock-name'])
        ->assertSee(__('time.portal.title'), false)
        ->assertDontSeeHtml('<p class="wp-muted">Inloggen</p>');
});

it('verbergt de oude standaardnaam Inklokken op Clock Point', function () {
    [$tenant] = timeTenantWithAdmin();
    ClockPoint::factory()->create([
        'tenant_id' => $tenant->id,
        'name' => 'Inklokken',
        'qr_token' => 'legacy-clock-in-name',
    ]);

    Livewire::test(TimePortal::class, ['token' => 'legacy-clock-in-name'])
        ->assertSee(__('time.portal.title'), false)
        ->assertDontSeeHtml('<p class="wp-muted">Inklokken</p>');
});

it('toont een eigen Clock Point-naam onder Aanmelden', function () {
    [$tenant] = timeTenantWithAdmin();
    ClockPoint::factory()->create([
        'tenant_id' => $tenant->id,
        'name' => 'Magazijn',
        'qr_token' => 'named-clock',
    ]);

    Livewire::test(TimePortal::class, ['token' => 'named-clock'])
        ->assertSee(__('time.portal.title'), false)
        ->assertSeeHtml('<p class="wp-muted">Magazijn</p>');
});

it('verbergt de kop Aanmelden na een geslaagde aanmelding', function () {
    [$tenant] = timeTenantWithAdmin();
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    Worker::factory()->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $team->id,
        'first_name' => 'Jan',
        'last_name' => 'Janssen',
        'field_icon_slug' => 'heart',
    ]);
    ClockPoint::factory()->create([
        'tenant_id' => $tenant->id,
        'name' => 'Magazijn',
        'qr_token' => 'signed-in-hides-heading',
    ]);

    Livewire::test(TimePortal::class, ['token' => 'signed-in-hides-heading'])
        ->set('first_name', 'Jan')
        ->set('last_name', 'Janssen')
        ->call('identifyWorker')
        ->assertSee(__('portal.worker.confirm_icon'), false)
        ->assertDontSee(__('portal.worker.different_worker'), false)
        ->set('sign_in_icon_slug', 'heart')
        ->call('signInWithIcon')
        ->assertDontSeeHtml('<h1 class="wp-page-title">'.e(__('time.portal.title')).'</h1>')
        ->assertDontSeeHtml('<p class="wp-muted">Magazijn</p>')
        ->assertSee(__('time.portal.now.status_out'), false)
        ->assertSeeHtml('wp-disclosure-chevron')
        ->assertSee('Janssen Jan', false)
        ->assertSee(__('time.portal.clock.in'), false)
        ->assertSee(__('portal.worker.sign_out'), false)
        ->assertDontSee(__('portal.worker.different_worker'), false);
});

it('sluit Afmelden de portaal-sessie zonder uit te klokken of de gsm los te koppelen', function () {
    [$tenant] = timeTenantWithAdmin();
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    $worker = Worker::factory()->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $team->id,
        'first_name' => 'Jan',
        'last_name' => 'Janssen',
        'field_icon_slug' => 'heart',
    ]);
    $clockPoint = ClockPoint::factory()->create([
        'tenant_id' => $tenant->id,
        'qr_token' => 'signed-in-can-sign-out',
    ]);

    $portal = Livewire::test(TimePortal::class, ['token' => 'signed-in-can-sign-out'])
        ->set('first_name', 'Jan')
        ->set('last_name', 'Janssen')
        ->call('identifyWorker')
        ->set('sign_in_icon_slug', 'heart')
        ->call('signInWithIcon')
        ->call('clockIn')
        ->assertSee(__('portal.worker.sign_out'), false);

    $boundDeviceId = (int) $worker->fresh()->clock_device_id;
    expect($boundDeviceId)->toBeGreaterThan(0)
        ->and(WorkShift::query()->where('worker_id', $worker->id)->open()->exists())->toBeTrue();

    $portal
        ->call('signOut')
        ->assertDontSeeHtml('wp-portal-now')
        ->assertDontSeeHtml('wire:click="signOut"')
        ->assertSee(__('portal.worker.confirm_icon'), false)
        ->assertDontSee(__('portal.worker.different_worker'), false);

    expect((int) $worker->fresh()->clock_device_id)->toBe($boundDeviceId)
        ->and(WorkShift::query()->where('worker_id', $worker->id)->open()->exists())->toBeTrue();
});

it('toont het time-portaal en laat een worker inklokken na icoonbevestiging', function () {
    [$tenant] = timeTenantWithAdmin();
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    $worker = Worker::factory()->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $team->id,
        'first_name' => 'Jan',
        'last_name' => 'Janssen',
        'field_icon_slug' => 'heart',
    ]);
    $clockPoint = ClockPoint::factory()->create([
        'tenant_id' => $tenant->id,
        'qr_token' => 'time-demo-token',
    ]);

    Livewire::test(TimePortal::class, ['token' => 'time-demo-token'])
        ->set('first_name', 'Jan')
        ->set('last_name', 'Janssen')
        ->call('identifyWorker')
        ->set('sign_in_icon_slug', 'heart')
        ->call('signInWithIcon')
        ->call('clockIn')
        ->assertSet('flashMessage', __('time.portal.clock.clocked_in_at_tenant', [
            'tenant' => $tenant->name,
            'time' => now()->format('H:i'),
        ]))
        ->assertSee(__('time.portal.clock.clocked_in_at_tenant', [
            'tenant' => $tenant->name,
            'time' => now()->format('H:i'),
        ]))
        ->assertSee(__('time.portal.clock.start_break'), false);

    expect(WorkShift::query()->where('worker_id', $worker->id)->open()->exists())->toBeTrue();
});

it('laat een claimable worker een icoon kiezen via clock point QR', function () {
    [$tenant] = timeTenantWithAdmin();
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Techniek']);
    $worker = Worker::factory()->claimable()->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $team->id,
        'first_name' => 'Piet',
        'last_name' => 'Peters',
    ]);
    ClockPoint::factory()->create([
        'tenant_id' => $tenant->id,
        'name' => 'Techniek',
        'qr_token' => 'claimable-clock',
    ]);

    Livewire::test(TimePortal::class, ['token' => 'claimable-clock'])
        ->assertDontSee('team-QR', false)
        ->assertSee(__('portal.worker.sign_in_at', ['tenant' => $tenant->name]), false)
        ->assertDontSee(__('portal.worker.identify_hint'), false)
        ->set('first_name', 'Piet')
        ->set('last_name', 'Peters')
        ->call('identifyWorker')
        ->assertSet('showRegisterForm', true)
        ->set('selected_icon_slug', 'star')
        ->call('completeOnboarding')
        ->call('clockIn')
        ->assertSet('flashMessage', __('time.portal.clock.clocked_in_at_tenant', [
            'tenant' => $tenant->name,
            'time' => now()->format('H:i'),
        ]));

    expect($worker->fresh()->field_icon_slug)->toBe('star')
        ->and(WorkShift::query()->where('worker_id', $worker->id)->open()->exists())->toBeTrue();
});

it('slaat het icoon over en vraagt geen gps als pin aan staat en gps uit', function () {
    [$tenant] = timeTenantWithAdmin();
    $tenant->update([
        'time_require_worker_pin' => true,
        'time_gps_on_clock' => false,
        'time_gps_visits' => false,
    ]);
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Crèche']);
    Worker::factory()->claimable()->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $team->id,
        'first_name' => 'Piet',
        'last_name' => 'Peters',
    ]);
    ClockPoint::factory()->create([
        'tenant_id' => $tenant->id,
        'qr_token' => 'pin-no-icon-clock',
    ]);

    Livewire::test(TimePortal::class, ['token' => 'pin-no-icon-clock'])
        ->set('first_name', 'Piet')
        ->set('last_name', 'Peters')
        ->call('identifyWorker')
        ->assertSet('showRegisterForm', false)
        ->assertDontSee(__('portal.team.register.choose_icon'), false)
        ->assertSee(__('portal.worker.pin_setup_title'), false)
        ->set('pin_code', '1234')
        ->set('pin_code_confirm', '1234')
        ->call('completePinSetup')
        ->assertSee('if (!this.gpsOn && !this.gpsVisits)', false)
        ->assertDontSee(__('portal.team.register.choose_icon'), false);
});

it('toont open registratie wanneer er precies één leeg team is', function () {
    [$tenant] = timeTenantWithAdmin();
    InternalTeam::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Techniek']);
    ClockPoint::factory()->create([
        'tenant_id' => $tenant->id,
        'qr_token' => 'empty-team-clock',
    ]);

    Livewire::test(TimePortal::class, ['token' => 'empty-team-clock'])
        ->assertSee(__('portal.team.register.empty_team_hint'), false)
        ->set('first_name', 'Nora')
        ->set('last_name', 'Nieuw')
        ->set('selected_icon_slug', 'bell')
        ->call('completeOnboarding')
        ->call('clockIn')
        ->assertSet('flashMessage', __('time.portal.clock.clocked_in_at_tenant', [
            'tenant' => $tenant->name,
            'time' => now()->format('H:i'),
        ]));

    $nora = Worker::query()->where('first_name', 'Nora')->where('last_name', 'Nieuw')->first();
    expect($nora)->not->toBeNull()
        ->and(WorkShift::query()->where('worker_id', $nora->id)->open()->exists())->toBeTrue();
});

it('blokkeert het time-portaal bij inactieve tenant', function () {
    $tenant = Tenant::factory()->create(['is_active' => false]);
    Tenancy::actAs($tenant->id);

    ClockPoint::factory()->create([
        'tenant_id' => $tenant->id,
        'qr_token' => 'inactive-clock',
    ]);

    Livewire::test(TimePortal::class, ['token' => 'inactive-clock'])
        ->assertSet('inactiveReasonKey', 'portal.inactive.tenant_inactive');
});

it('laat een admin een clock point aanmaken', function () {
    [$tenant, $admin] = timeTenantWithAdmin();
    $location = Location::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Kantoor']);

    Livewire::actingAs($admin)
        ->test(ClockPointsIndex::class)
        ->call('openCreate')
        ->set('name', 'Hoofdingang')
        ->set('locationId', $location->id)
        ->assertSee(__('time.clock_points.fields.no_units_hint'))
        ->call('save')
        ->assertHasNoErrors();

    // Locatie zonder units: de Clock Point krijgt de nieuwe locatie-unit.
    $point = ClockPoint::query()->where('name', 'Hoofdingang')->first();
    $siteUnit = Unit::query()->where('location_id', $location->id)->first();
    expect($point)->not->toBeNull()
        ->and($siteUnit?->is_site_unit)->toBeTrue()
        ->and($point->unit_id)->toBe($siteUnit?->id);
});

it('eist een locatie voor een nieuwe clock point', function () {
    [, $admin] = timeTenantWithAdmin();

    Livewire::actingAs($admin)
        ->test(ClockPointsIndex::class)
        ->call('openCreate')
        ->set('name', 'Zonder locatie')
        ->call('save')
        ->assertHasErrors(['locationId' => 'required']);

    expect(ClockPoint::query()->where('name', 'Zonder locatie')->exists())->toBeFalse();
});

it('eist een unit als de locatie units heeft', function () {
    [$tenant, $admin] = timeTenantWithAdmin();
    $location = Location::factory()->create(['tenant_id' => $tenant->id]);
    Unit::factory()->create([
        'tenant_id' => $tenant->id,
        'location_id' => $location->id,
        'name' => 'Refter',
        'is_site_unit' => false,
    ]);

    Livewire::actingAs($admin)
        ->test(ClockPointsIndex::class)
        ->call('openCreate')
        ->set('name', 'Zonder unit')
        ->set('locationId', $location->id)
        ->assertSee(__('time.clock_points.fields.choose_unit'))
        ->call('save')
        ->assertHasErrors(['unitId' => 'required']);

    expect(ClockPoint::query()->where('name', 'Zonder unit')->exists())->toBeFalse();
});

it('laat de locatie-unit kiezen voor een clock point', function () {
    [$tenant, $admin] = timeTenantWithAdmin();
    $location = Location::factory()->create(['tenant_id' => $tenant->id]);
    $site = Unit::factory()->create([
        'tenant_id' => $tenant->id,
        'location_id' => $location->id,
        'name' => 'Hele locatie',
        'is_site_unit' => true,
    ]);
    Unit::factory()->create([
        'tenant_id' => $tenant->id,
        'location_id' => $location->id,
        'name' => 'Refter',
        'is_site_unit' => false,
    ]);

    Livewire::actingAs($admin)
        ->test(ClockPointsIndex::class)
        ->call('openCreate')
        ->set('name', 'Klok site')
        ->set('locationId', $location->id)
        ->assertSee('Refter')
        ->set('unitId', $site->id)
        ->call('save')
        ->assertHasNoErrors();

    expect(ClockPoint::query()->where('name', 'Klok site')->value('unit_id'))->toBe($site->id);
});

it('vraagt bij bewerken een unit voor een oude clock point zonder unit', function () {
    [$tenant, $admin] = timeTenantWithAdmin();
    $location = Location::factory()->create(['tenant_id' => $tenant->id]);
    $unit = Unit::factory()->create([
        'tenant_id' => $tenant->id,
        'location_id' => $location->id,
        'name' => 'Refter',
        'is_site_unit' => false,
    ]);
    $clock = ClockPoint::factory()->forLocation($location)->create(['unit_id' => null]);

    Livewire::actingAs($admin)
        ->test(ClockPointsIndex::class)
        ->call('openEdit', $clock->id)
        ->call('save')
        ->assertHasErrors(['unitId' => 'required'])
        ->set('unitId', $unit->id)
        ->call('save')
        ->assertHasNoErrors();

    expect($clock->fresh()->unit_id)->toBe($unit->id);
});

it('geeft een clock point zonder gekozen unit de locatie-unit, anders de eerste actieve unit', function () {
    [$tenant, $admin] = timeTenantWithAdmin();
    $withSite = Location::factory()->create(['tenant_id' => $tenant->id]);
    Unit::factory()->create(['tenant_id' => $tenant->id, 'location_id' => $withSite->id, 'name' => 'Atelier', 'is_site_unit' => false]);
    $site = Unit::factory()->create(['tenant_id' => $tenant->id, 'location_id' => $withSite->id, 'name' => 'Hele locatie', 'is_site_unit' => true]);
    $rooms = Location::factory()->create(['tenant_id' => $tenant->id]);
    Unit::factory()->create(['tenant_id' => $tenant->id, 'location_id' => $rooms->id, 'name' => 'Oud', 'is_site_unit' => false, 'is_active' => false]);
    $first = Unit::factory()->create(['tenant_id' => $tenant->id, 'location_id' => $rooms->id, 'name' => 'Bureau', 'is_site_unit' => false]);
    Unit::factory()->create(['tenant_id' => $tenant->id, 'location_id' => $rooms->id, 'name' => 'Magazijn', 'is_site_unit' => false]);

    $a = app(CreateClockPointAction::class)->handle($tenant, ['name' => 'A', 'location_id' => $withSite->id], $admin->id);
    $b = app(CreateClockPointAction::class)->handle($tenant, ['name' => 'B', 'location_id' => $rooms->id], $admin->id);
    $auto = app(\App\Actions\Time\EnsureClockPointForLocationAction::class)->handle($tenant, $rooms->fresh(), $admin->id);

    expect($a->unit_id)->toBe($site->id)
        ->and($b->unit_id)->toBe($first->id)
        ->and($auto->unit_id)->not->toBeNull();
});

it('kiest een nieuwe unit als de locatie van een clock point wijzigt zonder unit', function () {
    [$tenant, $admin] = timeTenantWithAdmin();
    $old = Location::factory()->create(['tenant_id' => $tenant->id]);
    $oldUnit = Unit::factory()->create(['tenant_id' => $tenant->id, 'location_id' => $old->id, 'is_site_unit' => false]);
    $new = Location::factory()->create(['tenant_id' => $tenant->id]);
    $newUnit = Unit::factory()->create(['tenant_id' => $tenant->id, 'location_id' => $new->id, 'is_site_unit' => false]);
    $clock = ClockPoint::factory()->forLocation($old)->create(['unit_id' => $oldUnit->id]);

    $updated = app(UpdateClockPointAction::class)->handle($clock, ['location_id' => $new->id], $admin->id);

    expect($updated->unit_id)->toBe($newUnit->id);
});

it('koppelt een clock point aan een lokaal van de locatie', function () {
    [$tenant, $admin] = timeTenantWithAdmin();
    $location = Location::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Creche']);
    $unit = Unit::factory()->create([
        'tenant_id' => $tenant->id,
        'location_id' => $location->id,
        'name' => 'Babylokaal',
        'is_site_unit' => false,
    ]);

    Livewire::actingAs($admin)
        ->test(ClockPointsIndex::class)
        ->call('openCreate')
        ->set('name', 'Klok baby')
        ->set('locationId', $location->id)
        ->assertSee('Babylokaal')
        ->set('unitId', $unit->id)
        ->call('save')
        ->assertHasNoErrors();

    $point = ClockPoint::query()->where('name', 'Klok baby')->first();
    expect($point)->not->toBeNull()
        ->and($point->location_id)->toBe($location->id)
        ->and($point->unit_id)->toBe($unit->id);
});

it('weigert een lokaal van een andere locatie op een clock point', function () {
    [$tenant, $admin] = timeTenantWithAdmin();
    $location = Location::factory()->create(['tenant_id' => $tenant->id]);
    $other = Location::factory()->create(['tenant_id' => $tenant->id]);
    $unit = Unit::factory()->create([
        'tenant_id' => $tenant->id,
        'location_id' => $other->id,
        'is_site_unit' => false,
    ]);

    expect(fn () => app(CreateClockPointAction::class)->handle($tenant, [
        'name' => 'Fout',
        'location_id' => $location->id,
        'unit_id' => $unit->id,
        'is_active' => true,
    ], $admin->id))->toThrow(InvalidArgumentException::class, 'unit_location_mismatch');

    expect(ClockPoint::query()->where('name', 'Fout')->exists())->toBeFalse();
});

it('bewaart het clock point van de prik als het lokaal van die klok later wijzigt', function () {
    [$tenant, $admin] = timeTenantWithAdmin();
    $location = Location::factory()->create(['tenant_id' => $tenant->id]);
    $roomA = Unit::factory()->create([
        'tenant_id' => $tenant->id,
        'location_id' => $location->id,
        'name' => 'Babylokaal',
        'is_site_unit' => false,
    ]);
    $roomB = Unit::factory()->create([
        'tenant_id' => $tenant->id,
        'location_id' => $location->id,
        'name' => 'Peuterlokaal',
        'is_site_unit' => false,
    ]);
    $clock = ClockPoint::factory()->create([
        'tenant_id' => $tenant->id,
        'location_id' => $location->id,
        'unit_id' => $roomA->id,
    ]);
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    $worker = Worker::factory()->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $team->id,
    ]);

    $shift = app(ClockInAction::class)->handle($worker, $clock);

    app(UpdateClockPointAction::class)->handle($clock, [
        'name' => $clock->name,
        'location_id' => $location->id,
        'unit_id' => $roomB->id,
    ], $admin->id);

    expect($shift->fresh()->clock_in_clock_point_id)->toBe($clock->id)
        ->and($clock->fresh()->unit_id)->toBe($roomB->id);
});

it('isoleert time-data per tenant', function () {
    $tenantA = Tenant::factory()->create(['has_time_module' => true]);
    $tenantB = Tenant::factory()->create(['has_time_module' => true]);

    Tenancy::actAs($tenantA->id);
    $teamA = InternalTeam::factory()->create(['tenant_id' => $tenantA->id]);
    $workerA = Worker::factory()->create([
        'tenant_id' => $tenantA->id,
        'internal_team_id' => $teamA->id,
        'field_icon_slug' => 'heart',
    ]);
    $clockA = ClockPoint::factory()->create(['tenant_id' => $tenantA->id]);
    app(ClockInAction::class)->handle($workerA, $clockA);

    Tenancy::actAs($tenantB->id);
    expect(WorkShift::query()->count())->toBe(0);
});

it('sluit vergeten open shifts automatisch na drempel', function () {
    [$tenant] = timeTenantWithAdmin();
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    $worker = Worker::factory()->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $team->id,
        'field_icon_slug' => 'heart',
    ]);
    $clockPoint = ClockPoint::factory()->create(['tenant_id' => $tenant->id]);

    $staleShift = WorkShift::factory()->create([
        'tenant_id' => $tenant->id,
        'worker_id' => $worker->id,
        'internal_team_id' => $team->id,
        'clock_in_clock_point_id' => $clockPoint->id,
        'clock_in_at' => now()->subHours(20),
    ]);

    $recentShift = WorkShift::factory()->create([
        'tenant_id' => $tenant->id,
        'worker_id' => Worker::factory()->create([
            'tenant_id' => $tenant->id,
            'internal_team_id' => $team->id,
            'field_icon_slug' => 'star',
        ])->id,
        'internal_team_id' => $team->id,
        'clock_in_clock_point_id' => $clockPoint->id,
        'clock_in_at' => now()->subHours(2),
    ]);

    $closed = app(AutoCloseStaleWorkShiftsAction::class)->handle(16);

    expect($closed)->toBe(1)
        ->and($staleShift->fresh()->status)->toBe(WorkShiftStatus::ForceClosed)
        ->and($staleShift->fresh()->clock_out_source)->toBe(ClockSource::Auto)
        ->and($staleShift->fresh()->clock_out_at)->not->toBeNull()
        ->and($recentShift->fresh()->status)->toBe(WorkShiftStatus::Open);
});

it('vernieuwt een clock point QR en laat oude token werken tijdens grace', function () {
    [$tenant, $admin] = timeTenantWithAdmin();
    $clockPoint = ClockPoint::factory()->create([
        'tenant_id' => $tenant->id,
        'qr_token' => 'old-clock-token',
        'qr_renewed_at' => now()->subMonths(7),
    ]);
    $oldToken = $clockPoint->qr_token;

    Livewire::actingAs($admin)
        ->test(\App\Livewire\Time\ClockPointsIndex::class)
        ->assertSet('renewQrClockPointId', $clockPoint->id)
        ->call('renewSelectedQr')
        ->assertHasNoErrors();

    $clockPoint = $clockPoint->fresh();
    expect($clockPoint->qr_token)->not->toBe($oldToken)
        ->and(\App\Models\ClockPointQrToken::query()->where('qr_token', $oldToken)->exists())->toBeTrue();

    Livewire::test(TimePortal::class, ['token' => $oldToken])
        ->assertSet('inactiveReasonKey', null);

    Livewire::test(TimePortal::class, ['token' => $clockPoint->qr_token])
        ->assertSet('inactiveReasonKey', null);
});

it('blokkeert een verlopen QR-token, logt de poging en toont de foutkaart', function () {
    [$tenant] = timeTenantWithAdmin();
    $clockPoint = ClockPoint::factory()->create([
        'tenant_id' => $tenant->id,
        'qr_token' => 'currenttokenabcdefghijklmnopqrstu',
    ]);

    $history = \App\Models\ClockPointQrToken::query()->create([
        'tenant_id' => $tenant->id,
        'clock_point_id' => $clockPoint->id,
        'qr_token' => 'blockedtokenabcdefghijklmnopqrstu',
        'grace_ends_at' => now()->subDay(),
        'blocked_at' => now(),
    ]);

    $this->withHeader('User-Agent', 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Mobile/15E148 Safari/604.1')
        ->get('/time/'.$history->qr_token)
        ->assertNotFound()
        ->assertSee(__('qr.invalid.title'))
        ->assertSee(__('qr.invalid.message_sticker'))
        ->assertSee(__('qr.invalid.back'))
        ->assertSee(__('qr.invalid.welcome'))
        ->assertDontSee(__('error.404.title'));

    expect(DB::table('audit_logs')
        ->where('action', 'clock_point.qr_blocked')
        ->where('model_id', $clockPoint->id)
        ->exists())->toBeTrue();
});

it('biedt een weg naar het portaal bij een verlopen scherm-QR', function () {
    [$tenant] = timeTenantWithAdmin();
    $clockPoint = ClockPoint::factory()->create([
        'tenant_id' => $tenant->id,
        'qr_token' => 'homeportaltokenabcdefghijklmnop',
    ]);
    $clockPoint->forceFill([
        'display_id' => str_repeat('d', 24),
        'display_secret' => 'display-secret-for-invalid-card',
    ])->save();
    $clockPoint->refresh();

    $staleToken = $clockPoint->display_id.ClockDisplayQr::dynFor(
        $clockPoint->display_secret,
        ClockDisplayQr::currentWindow() - 5,
    );

    $this->withHeader('User-Agent', 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Mobile/15E148 Safari/604.1')
        ->get('/time/'.$staleToken)
        ->assertNotFound()
        ->assertSee(__('qr.invalid.message_display'))
        ->assertSee(__('qr.invalid.portal_home'))
        ->assertSee(route('public.time-portal.cp', $clockPoint->qr_token), false)
        ->assertSee(__('qr.invalid.welcome'))
        ->assertDontSee(__('error.404.title'));
});

it('toont alleen scans van een vorige QR-code', function () {
    [$tenant, $admin] = timeTenantWithAdmin();
    $clockPoint = ClockPoint::factory()->create([
        'tenant_id' => $tenant->id,
        'name' => 'Poort Noord',
    ]);

    $history = \App\Models\ClockPointQrToken::query()->create([
        'tenant_id' => $tenant->id,
        'clock_point_id' => $clockPoint->id,
        'qr_token' => str_repeat('a', 40),
        'grace_ends_at' => now()->subDay(),
        'blocked_at' => now(),
    ]);

    $log = app(\App\Actions\Time\LogBlockedClockPointQrAttemptAction::class);
    $log->handle($clockPoint, $history->qr_token, $history);
    $log->handle($clockPoint, str_repeat('b', 64));

    Livewire::actingAs($admin)
        ->test(ClockPointsIndex::class)
        ->assertSee('Poort Noord — the previous QR code was scanned once more, last ')
        ->assertDontSee('scanned 2 more times')
        ->assertDontSee('blocked QR scan');
});

it('toont de QR-foutkaart voor een onbekend clock-point-token', function () {
    $this->withHeader('User-Agent', 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Mobile/15E148 Safari/604.1')
        ->get('/time/aaaaaaaaaaaaaaaaaaaaaaaa')
        ->assertNotFound()
        ->assertSee(__('qr.invalid.title'))
        ->assertDontSee(__('error.404.title'));
});

it('toont renewal-aanbeveling wanneer aanbevolen datum verstreken is', function () {
    [$tenant] = timeTenantWithAdmin();
    $clockPoint = ClockPoint::factory()->create([
        'tenant_id' => $tenant->id,
        'qr_renewal_recommended_at' => now()->subDay(),
    ]);

    expect($clockPoint->isRenewalRecommended())->toBeTrue();
});

it('plant de QR-vernieuwingsaanbeveling pas na het rotatie-interval', function () {
    [$tenant] = timeTenantWithAdmin();
    $tenant->update(['time_qr_rotation_months' => 6]);

    $clockPoint = ClockPoint::factory()->create([
        'tenant_id' => $tenant->id,
        'qr_renewed_at' => now(),
    ]);

    $scheduled = app(ScheduleClockPointQrRecommendationAction::class)
        ->handle($clockPoint->fresh(), $tenant->fresh(), now());

    expect($scheduled->qr_renewal_recommended_at)->toBeGreaterThanOrEqual(now()->addDays(179));
    expect($scheduled->qr_renewal_recommended_at)->toBeLessThanOrEqual(now()->addDays(195));
    expect($scheduled->isRenewalRecommended())->toBeFalse();
});

it('schakelt QR-rotatie uit bij interval 0 en plant bestaande datums opnieuw', function () {
    [$tenant, $admin] = timeTenantWithAdmin();
    $clockPoint = ClockPoint::factory()->create([
        'tenant_id' => $tenant->id,
        'qr_renewed_at' => now(),
        'qr_renewal_recommended_at' => now()->addDay(),
    ]);

    app(UpdateTenantTimeQrRotationMonthsAction::class)->handle($tenant, 0, $admin->id);
    expect($clockPoint->fresh()->qr_renewal_recommended_at)->toBeNull();

    app(UpdateTenantTimeQrRotationMonthsAction::class)->handle($tenant->fresh(), 6, $admin->id);
    expect($clockPoint->fresh()->qr_renewal_recommended_at)
        ->toBeGreaterThanOrEqual(now()->addDays(179));
});

it('laat een admin een gesloten shift corrigeren met auditlog', function () {
    [$tenant, $admin] = timeTenantWithAdmin();
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    $worker = Worker::factory()->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $team->id,
        'field_icon_slug' => 'heart',
    ]);
    $clockPoint = ClockPoint::factory()->create(['tenant_id' => $tenant->id]);

    $shift = app(ClockInAction::class)->handle($worker, $clockPoint);
    app(ClockOutAction::class)->handle($worker, $clockPoint);

    $newClockIn = $shift->clock_in_at->copy()->subHour();
    $newClockOut = $shift->fresh()->clock_out_at->copy()->subMinutes(30);

    Livewire::actingAs($admin)
        ->test(ShiftsIndex::class)
        ->call('openCorrection', $shift->id)
        ->set('correctionClockInDate', $newClockIn->format('Y-m-d'))
        ->set('correctionClockInTime', $newClockIn->format('H:i'))
        ->set('correctionClockOutDate', $newClockOut->format('Y-m-d'))
        ->set('correctionClockOutTime', $newClockOut->format('H:i'))
        ->set('correctionBreakMinutes', 10)
        ->set('correctionReason', 'Vergeten uit te klokken')
        ->call('saveCorrection')
        ->assertHasNoErrors();

    $shift = $shift->fresh();
    expect($shift->clock_in_at->format('Y-m-d H:i'))->toBe($newClockIn->format('Y-m-d H:i'))
        ->and($shift->clock_out_at->format('Y-m-d H:i'))->toBe($newClockOut->format('Y-m-d H:i'))
        ->and($shift->total_break_minutes)->toBe(10);

    expect(DB::table('audit_logs')
        ->where('action', 'work_shift.corrected')
        ->where('model_id', $shift->id)
        ->where('tenant_id', $tenant->id)
        ->exists())->toBeTrue();
});

it('heropent een gesloten shift als de uitkloktijd leeg blijft', function () {
    [$tenant, $admin] = timeTenantWithAdmin();
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    $worker = Worker::factory()->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $team->id,
        'field_icon_slug' => 'heart',
    ]);
    $clockPoint = ClockPoint::factory()->create(['tenant_id' => $tenant->id]);

    $shift = app(ClockInAction::class)->handle($worker, $clockPoint);
    app(ClockOutAction::class)->handle($worker, $clockPoint);

    Livewire::actingAs($admin)
        ->test(ShiftsIndex::class)
        ->call('openCorrection', $shift->id)
        ->set('correctionClockOutDate', '')
        ->set('correctionClockOutTime', '')
        ->set('correctionReason', 'Per ongeluk uitgeklokt')
        ->call('saveCorrection')
        ->assertHasNoErrors();

    $shift = $shift->fresh();
    expect($shift->status)->toBe(WorkShiftStatus::Open)
        ->and($shift->clock_out_at)->toBeNull()
        ->and($shift->clock_out_clock_point_id)->toBeNull()
        ->and($shift->clock_out_source)->toBeNull();
});

it('weigert heropenen als de uitvoerder al een andere open dienst heeft', function () {
    [$tenant, $admin] = timeTenantWithAdmin();
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    $worker = Worker::factory()->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $team->id,
        'field_icon_slug' => 'heart',
    ]);
    $clockPoint = ClockPoint::factory()->create(['tenant_id' => $tenant->id]);

    $closed = app(ClockInAction::class)->handle($worker, $clockPoint);
    app(ClockOutAction::class)->handle($worker, $clockPoint);
    WorkShift::factory()->create([
        'tenant_id' => $tenant->id,
        'worker_id' => $worker->id,
        'internal_team_id' => $team->id,
        'clock_in_clock_point_id' => $clockPoint->id,
        'status' => WorkShiftStatus::Open,
        'clock_in_at' => now(),
        'clock_out_at' => null,
    ]);

    Livewire::actingAs($admin)
        ->test(ShiftsIndex::class)
        ->call('openCorrection', $closed->id)
        ->set('correctionClockOutDate', '')
        ->set('correctionClockOutTime', '')
        ->set('correctionReason', 'Per ongeluk uitgeklokt')
        ->call('saveCorrection')
        ->assertHasErrors(['correctionClockOutTime']);

    expect($closed->fresh()->status)->toBe(WorkShiftStatus::Closed)
        ->and($closed->fresh()->clock_out_at)->not->toBeNull();
});

it('toont in- en uitklokken als tijden met locatie, niet Aanmelden', function () {
    // Uren verbergt standaard het weekend: zet de klok op een weekdag zodat de test niet op zaterdag of zondag faalt.
    $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-02 14:00:00'));
    [$tenant, $admin] = timeTenantWithAdmin();
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    $location = Location::factory()->create([
        'tenant_id' => $tenant->id,
        'name' => 'Depot Noord',
    ]);
    $worker = Worker::factory()->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $team->id,
        'field_icon_slug' => 'heart',
    ]);
    $clockPoint = ClockPoint::factory()->forLocation($location)->create([
        'name' => 'Aanmelden',
    ]);

    $shift = app(ClockInAction::class)->handle($worker, $clockPoint);
    app(ClockOutAction::class)->handle($worker, $clockPoint);
    $clockInAt = now()->startOfDay()->setTime(8, 15);
    $clockOutAt = now()->startOfDay()->setTime(12, 0);
    $shift->fresh()->update([
        'clock_in_at' => $clockInAt,
        'clock_out_at' => $clockOutAt,
    ]);
    WorkBreak::query()->create([
        'tenant_id' => $tenant->id,
        'work_shift_id' => $shift->id,
        'started_at' => $clockInAt->copy()->setTime(10, 0),
        'ended_at' => $clockInAt->copy()->setTime(10, 20),
        'break_type' => BreakType::Break,
    ]);

    Livewire::actingAs($admin)
        ->test(ShiftsIndex::class)
        ->assertSee(__('time.shifts.punches_heading'), false)
        ->assertSee('wp-time-shift-card__punch-mark--break', false)
        ->assertSee(__('time.shifts.break_range', ['start' => '10:00', 'end' => '10:20']), false)
        ->assertSee(__('time.shifts.worked_label'), false)
        ->assertSee(__('time.export.columns.date'), false)
        ->assertSee(__('time.export.columns.status'), false)
        ->assertSee($clockInAt->format('d-m-Y'), false)
        ->assertSee(__('time.shifts.punch_in', ['time' => '08:15']), false)
        ->assertSee(__('time.shifts.punch_out', ['time' => '12:00']), false)
        ->assertSee('Depot Noord', false)
        ->assertDontSee('Ingeklokt bij Aanmelden', false);
});

it('koppelt taken aan een open shift bij start en afhandeling', function () {
    [$tenant] = timeTenantWithAdmin();
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    $worker = Worker::factory()->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $team->id,
        'field_icon_slug' => 'heart',
    ]);
    $clockPoint = ClockPoint::factory()->create(['tenant_id' => $tenant->id]);
    $issue = Issue::factory()->create(['tenant_id' => $tenant->id, 'approved_at' => now()]);
    $task = Task::factory()->create([
        'tenant_id' => $tenant->id,
        'issue_id' => $issue->id,
        'internal_team_id' => $team->id,
        'description' => 'Filter vervangen',
    ]);

    app(ClockInAction::class)->handle($worker, $clockPoint);
    app(StartTaskAction::class)->handle($task, $worker);

    $log = WorkShiftTaskLog::query()->where('task_id', $task->id)->first();
    expect($log)->not->toBeNull()
        ->and($log->ended_at)->toBeNull();

    app(CompleteTaskAction::class)->handle($task->fresh(), $worker);

    expect($log->fresh()->ended_at)->not->toBeNull();
});

it('sluit open taakkoppelingen bij uitklokken', function () {
    [$tenant] = timeTenantWithAdmin();
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    $worker = Worker::factory()->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $team->id,
        'field_icon_slug' => 'heart',
    ]);
    $clockPoint = ClockPoint::factory()->create(['tenant_id' => $tenant->id]);
    $issue = Issue::factory()->create(['tenant_id' => $tenant->id, 'approved_at' => now()]);
    $task = Task::factory()->create([
        'tenant_id' => $tenant->id,
        'issue_id' => $issue->id,
        'internal_team_id' => $team->id,
    ]);

    app(ClockInAction::class)->handle($worker, $clockPoint);
    app(StartTaskAction::class)->handle($task, $worker);
    app(ClockOutAction::class)->handle($worker, $clockPoint);

    $log = WorkShiftTaskLog::query()->where('task_id', $task->id)->first();
    expect($log?->ended_at)->not->toBeNull();
});

it('laat een admin een uitvoerder manueel inklokken zonder gsm-koppeling', function () {
    [$tenant, $admin] = timeTenantWithAdmin();
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    $worker = Worker::factory()->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $team->id,
        'first_name' => 'Anna',
        'last_name' => 'Vergeten',
    ]);
    $clockPoint = ClockPoint::factory()->create(['tenant_id' => $tenant->id]);

    Livewire::actingAs($admin)
        ->test(PresenceIndex::class)
        ->assertSee(__('time.manual_clock_in.button'), false)
        ->call('openManualClockIn')
        ->set('manualClockInWorkerId', $worker->id)
        ->set('manualClockInClockPointId', $clockPoint->id)
        ->set('manualClockInReason', 'Gsm vergeten')
        ->call('confirmManualClockIn')
        ->assertHasNoErrors();

    $shift = WorkShift::query()->where('worker_id', $worker->id)->open()->first();

    expect($shift)->not->toBeNull()
        ->and($shift->clock_in_source)->toBe(ClockSource::Admin)
        ->and($shift->clock_in_device_id)->toBeNull()
        ->and($shift->isManuallyClockedIn())->toBeTrue();

    expect(DB::table('audit_logs')
        ->where('action', 'work_shift.manual_clock_in')
        ->where('model_id', $shift->id)
        ->where('user_id', $admin->id)
        ->exists())->toBeTrue();
});

it('laat een medewerker een uitvoerder manueel inklokken', function () {
    [$tenant] = timeTenantWithAdmin();
    $employee = User::factory()->employee()->create(['tenant_id' => $tenant->id]);
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    $worker = Worker::factory()->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $team->id,
    ]);
    $clockPoint = ClockPoint::factory()->create(['tenant_id' => $tenant->id]);

    Livewire::actingAs($employee)
        ->test(PresenceIndex::class)
        ->call('openManualClockIn')
        ->set('manualClockInWorkerId', $worker->id)
        ->set('manualClockInClockPointId', $clockPoint->id)
        ->set('manualClockInReason', 'Gsm vergeten')
        ->call('confirmManualClockIn')
        ->assertHasNoErrors();

    expect(WorkShift::query()->where('worker_id', $worker->id)->open()->exists())->toBeTrue();
});

it('weigert manueel inklokken als de uitvoerder al een open shift heeft', function () {
    [$tenant, $admin] = timeTenantWithAdmin();
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    $worker = Worker::factory()->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $team->id,
    ]);
    $clockPoint = ClockPoint::factory()->create(['tenant_id' => $tenant->id]);
    app(ClockInAction::class)->handle($worker, $clockPoint);

    Livewire::actingAs($admin)
        ->test(PresenceIndex::class)
        ->call('openManualClockIn')
        ->set('manualClockInWorkerId', $worker->id)
        ->set('manualClockInClockPointId', $clockPoint->id)
        ->set('manualClockInReason', 'Gsm vergeten')
        ->call('confirmManualClockIn')
        ->assertHasErrors(['manualClockInReason']);
});

it('weigert manueel inklokken op een Clock Point buiten de vestiging van de uitvoerder', function () {
    [$tenant, $admin] = timeTenantWithAdmin();
    $locationA = Location::factory()->create(['tenant_id' => $tenant->id]);
    $locationB = Location::factory()->create(['tenant_id' => $tenant->id]);
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    $worker = Worker::factory()->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $team->id,
    ]);
    $worker->forceFill(['clocks_all_locations' => false])->save();
    $worker->locations()->sync([$locationA->id]);
    $clockPoint = ClockPoint::factory()->create([
        'tenant_id' => $tenant->id,
        'location_id' => $locationB->id,
    ]);

    expect(fn () => app(ManualClockInWorkShiftAction::class)->handle(
        $worker,
        $clockPoint,
        'Gsm vergeten',
        (int) $tenant->id,
        $admin->id,
    ))->toThrow(InvalidArgumentException::class, 'worker_location_not_allowed');
});

it('weigert manueel inklokken op een Clock Point buiten de locatiescope van de medewerker', function () {
    [$tenant] = timeTenantWithAdmin();
    $locationA = Location::factory()->create(['tenant_id' => $tenant->id]);
    $locationB = Location::factory()->create(['tenant_id' => $tenant->id]);
    $employee = User::factory()->employee()->create(['tenant_id' => $tenant->id]);
    $employee->locations()->sync([$locationA->id]);
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    $worker = Worker::factory()->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $team->id,
    ]);
    $clockPoint = ClockPoint::factory()->create([
        'tenant_id' => $tenant->id,
        'location_id' => $locationB->id,
    ]);

    expect(fn () => app(ManualClockInWorkShiftAction::class)->handle(
        $worker,
        $clockPoint,
        'Gsm vergeten',
        (int) $tenant->id,
        $employee->id,
        $employee->accessibleLocationIds(),
    ))->toThrow(InvalidArgumentException::class, 'clock_point_not_allowed');
});

it('weigert manueel inklokken op een Clock Point zonder vestiging voor een scoped medewerker', function () {
    [$tenant] = timeTenantWithAdmin();
    $locationA = Location::factory()->create(['tenant_id' => $tenant->id]);
    $employee = User::factory()->employee()->create(['tenant_id' => $tenant->id]);
    $employee->locations()->sync([$locationA->id]);
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    $worker = Worker::factory()->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $team->id,
    ]);
    $clockPoint = ClockPoint::factory()->create([
        'tenant_id' => $tenant->id,
        'location_id' => null,
    ]);

    expect(fn () => app(ManualClockInWorkShiftAction::class)->handle(
        $worker,
        $clockPoint,
        'Gsm vergeten',
        (int) $tenant->id,
        $employee->id,
        $employee->accessibleLocationIds(),
    ))->toThrow(InvalidArgumentException::class, 'clock_point_not_allowed');
});

it('koppelt geen gsm bij ClockInAction met bron admin, ook als er een device meegegeven wordt', function () {
    [$tenant] = timeTenantWithAdmin();
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    $worker = Worker::factory()->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $team->id,
    ]);
    $clockPoint = ClockPoint::factory()->create(['tenant_id' => $tenant->id]);
    $device = WorkerDevice::factory()->create([
        'tenant_id' => $tenant->id,
        'worker_id' => $worker->id,
    ]);

    $shift = app(ClockInAction::class)->handle(
        $worker,
        $clockPoint,
        device: $device,
        source: ClockSource::Admin,
        enforceClockDevice: true,
    );

    expect($shift->clock_in_source)->toBe(ClockSource::Admin)
        ->and($shift->clock_in_device_id)->toBeNull();
});

it('laat een medewerker geprikte uren corrigeren als de organisatie het toelaat, alleen op eigen locaties', function () {
    [$tenant, $admin] = timeTenantWithAdmin();
    $locationA = Location::factory()->create(['tenant_id' => $tenant->id]);
    $locationB = Location::factory()->create(['tenant_id' => $tenant->id]);
    $employee = User::factory()->employee()->create(['tenant_id' => $tenant->id]);
    $employee->locations()->sync([$locationA->id]);
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    $clockPoint = ClockPoint::factory()->create(['tenant_id' => $tenant->id, 'location_id' => $locationA->id]);

    $ownWorker = Worker::factory()->create(['tenant_id' => $tenant->id, 'internal_team_id' => $team->id, 'field_icon_slug' => 'heart']);
    $ownWorker->forceFill(['clocks_all_locations' => false])->save();
    $ownWorker->locations()->sync([$locationA->id]);
    $otherWorker = Worker::factory()->create(['tenant_id' => $tenant->id, 'internal_team_id' => $team->id, 'field_icon_slug' => 'star']);
    $otherWorker->forceFill(['clocks_all_locations' => false])->save();
    $otherWorker->locations()->sync([$locationB->id]);

    $makeShift = fn (Worker $worker) => WorkShift::factory()->create([
        'tenant_id' => $tenant->id,
        'worker_id' => $worker->id,
        'internal_team_id' => $team->id,
        'clock_in_clock_point_id' => $clockPoint->id,
        'status' => WorkShiftStatus::Closed,
        'clock_in_at' => now()->subHours(8),
        'clock_out_at' => now()->subHour(),
        'total_break_minutes' => 0,
    ]);
    $ownShift = $makeShift($ownWorker);
    $otherShift = $makeShift($otherWorker);

    // Standaard uit: alleen de beheerder corrigeert.
    expect((bool) $tenant->fresh()->time_employee_shift_corrections)->toBeFalse()
        ->and($admin->can('correct', $ownShift))->toBeTrue()
        ->and($employee->can('correct', $ownShift))->toBeFalse();

    Livewire::actingAs($employee)
        ->test(ShiftsIndex::class)
        ->call('openCorrection', $ownShift->id)
        ->assertForbidden();

    Livewire::actingAs($admin)
        ->test(\App\Livewire\Pages\Settings::class)
        ->assertSee(__('settings.org.employees_correct_shifts_label'))
        ->set('employeesMayCorrectShifts', true)
        ->assertHasNoErrors();

    expect((bool) $tenant->fresh()->time_employee_shift_corrections)->toBeTrue()
        ->and(DB::table('audit_logs')
            ->where('action', 'tenant.employees_may_correct_shifts_updated')
            ->where('tenant_id', $tenant->id)
            ->exists())->toBeTrue();

    $employee = $employee->fresh();
    expect($employee->can('correct', $ownShift))->toBeTrue()
        ->and($employee->can('correct', $otherShift))->toBeFalse();

    $newClockIn = $ownShift->clock_in_at->copy()->addMinutes(15);

    Livewire::actingAs($employee)
        ->test(ShiftsIndex::class)
        ->call('openCorrection', $ownShift->id)
        ->set('correctionClockInDate', $newClockIn->format('Y-m-d'))
        ->set('correctionClockInTime', $newClockIn->format('H:i'))
        ->set('correctionReason', 'Te vroeg ingeklokt')
        ->call('saveCorrection')
        ->assertHasNoErrors();

    expect($ownShift->fresh()->clock_in_at->format('Y-m-d H:i'))->toBe($newClockIn->format('Y-m-d H:i'))
        ->and(DB::table('audit_logs')
            ->where('action', 'work_shift.corrected')
            ->where('model_id', $ownShift->id)
            ->where('user_id', $employee->id)
            ->exists())->toBeTrue();

    Livewire::actingAs($employee)
        ->test(ShiftsIndex::class)
        ->call('openCorrection', $otherShift->id)
        ->assertForbidden();
});

it('toont beheerder en medewerker een pil wanneer met de pincode op het klokscherm geklokt is', function () {
    [$tenant, $admin] = timeTenantWithAdmin();
    $employee = User::factory()->create([
        'tenant_id' => $tenant->id,
        'role' => User::ROLE_EMPLOYEE,
        'sees_all_locations' => true,
    ]);
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    $worker = Worker::factory()->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $team->id,
    ]);
    $clockPoint = ClockPoint::factory()->create(['tenant_id' => $tenant->id]);
    $this->travelTo(Carbon::parse('2026-10-13 09:00:00'));

    $shift = app(ClockInAction::class)->handle($worker, $clockPoint, null, null, ClockSource::ClockDisplayPin);

    expect($shift->usedClockDisplayPin())->toBeTrue();

    foreach ([$admin, $employee] as $user) {
        Livewire::actingAs($user)
            ->test(ShiftsIndex::class)
            ->assertSee(__('time.clock_displays.pin_badge'), false)
            ->assertSee(__('time.clock_displays.pin_badge_hint'), false);

        Livewire::actingAs($user)
            ->test(PresenceIndex::class)
            ->assertSee(__('time.clock_displays.pin_badge'), false);
    }
});

it('toont geen pincode-pil bij inklokken met de gsm', function () {
    [$tenant, $admin] = timeTenantWithAdmin();
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    $worker = Worker::factory()->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $team->id,
    ]);
    $clockPoint = ClockPoint::factory()->create(['tenant_id' => $tenant->id]);
    $this->travelTo(Carbon::parse('2026-10-13 09:00:00'));

    $shift = app(ClockInAction::class)->handle($worker, $clockPoint);

    expect($shift->usedClockDisplayPin())->toBeFalse();

    Livewire::actingAs($admin)
        ->test(ShiftsIndex::class)
        ->assertDontSee(__('time.clock_displays.pin_badge_hint'), false);
});
