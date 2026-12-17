<?php

declare(strict_types=1);

use App\Data\Time\RosterWeekSnapshot;
use App\Enums\PlannedShiftStatus;
use App\Enums\RosterAttendanceStatus;
use App\Enums\ShiftTypeKind;
use App\Livewire\Time\RosterIndex;
use App\Models\InternalTeam;
use App\Models\PlannedShift;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Worker;
use App\Support\Tenancy;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cookie;
use Livewire\Livewire;

afterEach(function () {
    Carbon::setTestNow();
    Tenancy::forget();
});

function faultsSnapshot(array $attendance): RosterWeekSnapshot
{
    return new RosterWeekSnapshot(
        weekStart: '2026-09-14',
        weekEnd: '2026-09-20',
        dates: ['2026-09-14'],
        dayLabels: ['ma'],
        workers: [],
        cells: [],
        types: [],
        teams: [],
        weekPublished: true,
        nightShifts: false,
        attendance: $attendance,
    );
}

function faultsEntry(RosterAttendanceStatus $status): array
{
    return ['status' => $status->value, 'blocks' => [], 'gap_minutes' => 0, 'unplanned_sessions' => 0];
}

it('telt alleen foutieve inprikmomenten, niet ok of concept', function () {
    $snapshot = faultsSnapshot([
        '1:2026-09-14' => faultsEntry(RosterAttendanceStatus::Missing),
        '2:2026-09-14' => faultsEntry(RosterAttendanceStatus::Deviation),
        '3:2026-09-14' => faultsEntry(RosterAttendanceStatus::Unplanned),
        '4:2026-09-14' => faultsEntry(RosterAttendanceStatus::Gap),
        '5:2026-09-14' => faultsEntry(RosterAttendanceStatus::Ok),
        '6:2026-09-14' => faultsEntry(RosterAttendanceStatus::Draft),
    ]);

    expect($snapshot->attendanceFaultCount())->toBe(4);

    $hidden = $snapshot->withoutAttendance();
    expect(array_keys($hidden->attendance))->toBe(['6:2026-09-14'])
        ->and($hidden->attendanceFaultCount())->toBe(0)
        ->and($snapshot->attendanceFaultCount())->toBe(4);
});

function faultsRosterTenant(): array
{
    Carbon::setTestNow(Carbon::parse('2026-09-16 12:00:00'));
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
    // Maandag gepland en gepubliceerd, geen prik → missing (foutief).
    PlannedShift::query()->create([
        'tenant_id' => $tenant->id,
        'worker_id' => $worker->id,
        'work_date' => '2026-09-14',
        'status' => PlannedShiftStatus::Published,
        'kind' => ShiftTypeKind::Work,
        'start_time' => '09:00',
        'end_time' => '17:00',
        'break_minutes' => 0,
    ]);

    return [$admin, $team, $worker];
}

it('toont het aantal foutmeldingen en verbergt de bolletjes als de toggle uit staat', function () {
    [$admin, $team, $worker] = faultsRosterTenant();
    $key = $worker->id.':2026-09-14';

    $component = Livewire::actingAs($admin)
        ->test(RosterIndex::class)
        ->set('teamFilter', $team->id)
        ->assertViewHas('faultCount', 1)
        ->assertSeeHtml('id="schedule-faults"')
        ->assertSee(__('time.schedule.faults_toggle'))
        ->assertDispatched('roster-week-changed', fn (string $name, array $params) => ($params['payload']['attendance'][$key]['status'] ?? null) === 'missing');

    $component->set('showFaults', false)
        ->assertViewHas('faultCount', 1)
        ->assertDispatched('roster-week-changed', fn (string $name, array $params) => ! isset($params['payload']['attendance'][$key]));

    expect(Cookie::queued('roster_faults')?->getValue())->toBe('0');
});

it('onthoudt Foutmeldingen uit via de cookie, zoals de andere roosterinstellingen', function () {
    [$admin] = faultsRosterTenant();

    Livewire::actingAs($admin)
        ->test(RosterIndex::class)
        ->assertSet('showFaults', true);

    Livewire::withCookies(['roster_faults' => '0'])
        ->actingAs($admin)
        ->test(RosterIndex::class)
        ->assertSet('showFaults', false);
});
