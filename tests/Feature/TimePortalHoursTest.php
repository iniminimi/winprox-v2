<?php

declare(strict_types=1);

use App\Actions\Time\ListWorkerHoursAction;
use App\Enums\BreakType;
use App\Enums\ClockSource;
use App\Enums\WorkShiftStatus;
use App\Models\WorkBreak;
use App\Livewire\Public\TimePortal;
use App\Models\ClockPoint;
use App\Models\InternalTeam;
use App\Models\Tenant;
use App\Models\Worker;
use App\Models\WorkShift;
use App\Support\Portal\ClockPointScanGrant;
use App\Support\Tenancy;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

afterEach(fn () => Tenancy::forget());

function hoursPortalTenant(): array
{
    $tenant = Tenant::factory()->create(['has_time_module' => true]);
    Tenancy::actAs($tenant->id);
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    $clockPoint = ClockPoint::factory()->create([
        'tenant_id' => $tenant->id,
        'name' => 'Poort Noord',
        'qr_token' => 'hours-clock-'.$tenant->id,
    ]);
    $worker = Worker::factory()->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $team->id,
        'first_name' => 'Jan',
        'last_name' => 'Janssen',
        'field_icon_slug' => 'heart',
    ]);

    return [$tenant, $team, $clockPoint, $worker];
}

function signInHoursWorker(ClockPoint $clockPoint): mixed
{
    return Livewire::test(TimePortal::class, ['token' => $clockPoint->qr_token])
        ->set('first_name', 'Jan')
        ->set('last_name', 'Janssen')
        ->call('identifyWorker')
        ->set('sign_in_icon_slug', 'heart')
        ->call('signInWithIcon');
}

it('toont de tegel Mijn overzicht na aanmelden op Clock Point', function () {
    [, , $clockPoint] = hoursPortalTenant();

    signInHoursWorker($clockPoint)
        ->assertSee(__('time.portal.overview.title'), false)
        ->assertSee(__('time.portal.overview.tile_sub'), false)
        ->assertSet('hoursListOpen', false);
});

it('verbergt Mijn uren zonder time-module', function () {
    $tenant = Tenant::factory()->create(['has_time_module' => false]);
    Tenancy::actAs($tenant->id);
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    $clockPoint = ClockPoint::factory()->create([
        'tenant_id' => $tenant->id,
        'qr_token' => 'no-hours-clock',
    ]);
    Worker::factory()->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $team->id,
        'first_name' => 'Jan',
        'last_name' => 'Janssen',
        'field_icon_slug' => 'heart',
    ]);

    signInHoursWorker($clockPoint)
        ->assertDontSeeHtml('wire:click="openHours"');
});

it('toont alleen de eigen diensten van de aangemelde uitvoerder', function () {
    [$tenant, $team, $clockPoint, $worker] = hoursPortalTenant();
    $otherPoint = ClockPoint::factory()->create([
        'tenant_id' => $tenant->id,
        'name' => 'Poort Geheim',
    ]);
    $other = Worker::factory()->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $team->id,
        'first_name' => 'Bram',
        'last_name' => 'Buiten',
        'field_icon_slug' => 'leaf',
    ]);

    $day = now()->startOfMonth()->addDays(2)->setTime(8, 0);
    WorkShift::factory()->closed()->create([
        'tenant_id' => $tenant->id,
        'worker_id' => $worker->id,
        'internal_team_id' => $team->id,
        'clock_in_clock_point_id' => $clockPoint->id,
        'clock_out_clock_point_id' => $clockPoint->id,
        'clock_in_at' => $day,
        'clock_out_at' => $day->copy()->setTime(16, 30),
        'total_break_minutes' => 30,
        'status' => WorkShiftStatus::Closed,
    ]);
    WorkShift::factory()->closed()->create([
        'tenant_id' => $tenant->id,
        'worker_id' => $other->id,
        'internal_team_id' => $team->id,
        'clock_in_clock_point_id' => $otherPoint->id,
        'clock_out_clock_point_id' => $otherPoint->id,
        'clock_in_at' => $day->copy()->setTime(9, 0),
        'clock_out_at' => $day->copy()->setTime(17, 0),
        'status' => WorkShiftStatus::Closed,
    ]);

    signInHoursWorker($clockPoint)
        ->call('openHours')
        ->assertSet('hoursListOpen', true)
        ->assertDontSeeHtml('wire:click="signOut"')
        ->assertSee(__('time.portal.hours.title'), false)
        ->assertSeeHtml('wp-portal-hours-total')
        ->assertSee($day->format('d-m-Y'), false)
        ->assertSee(__('time.status.closed'), false)
        ->assertSeeHtml('wp-pill--done')
        ->assertSee('In : 08:00'.__('time.duration.hour_short'), false)
        ->assertSee('16:30'.__('time.duration.hour_short'), false)
        ->assertDontSee('Poort Noord', false)
        ->assertDontSee('Poort Geheim', false)
        ->assertDontSee('Bram Buiten', false);
});

it('toont een lege maand en bladert naar vorige maand', function () {
    [$tenant, $team, $clockPoint, $worker] = hoursPortalTenant();
    $lastMonth = now()->startOfMonth()->subMonth()->addDays(3)->setTime(7, 15);
    WorkShift::factory()->closed()->create([
        'tenant_id' => $tenant->id,
        'worker_id' => $worker->id,
        'internal_team_id' => $team->id,
        'clock_in_clock_point_id' => $clockPoint->id,
        'clock_out_clock_point_id' => $clockPoint->id,
        'clock_in_at' => $lastMonth,
        'clock_out_at' => $lastMonth->copy()->setTime(11, 15),
        'status' => WorkShiftStatus::Closed,
    ]);

    $portal = Livewire::test(TimePortal::class, ['token' => $clockPoint->qr_token]);
    ClockPointScanGrant::consume($clockPoint->id);

    $portal
        ->set('first_name', 'Jan')
        ->set('last_name', 'Janssen')
        ->call('identifyWorker')
        ->set('sign_in_icon_slug', 'heart')
        ->call('signInWithIcon')
        ->call('openHours')
        ->assertSee(__('time.portal.hours.empty'), false)
        ->assertDontSee('07:15', false)
        ->call('previousHoursMonth')
        ->assertDontSee(__('time.portal.hours.empty'), false)
        ->assertSee('07:15', false)
        ->assertSee('11:15', false);
});

it('weigert de urenlijst via Livewire-state', function () {
    [, , $clockPoint] = hoursPortalTenant();
    $component = signInHoursWorker($clockPoint);

    expect(fn () => $component->set('hoursListOpen', true))
        ->toThrow(CannotUpdateLockedPropertyException::class);

    $component->assertSet('hoursListOpen', false)
        ->assertDontSee(__('time.portal.hours.empty'), false);
});

it('voegt meerdere inklokken van dezelfde dag samen', function () {
    [$tenant, $team, $clockPoint, $worker] = hoursPortalTenant();
    $day = now()->startOfMonth()->addDays(4)->setTime(9, 45);
    WorkShift::factory()->closed()->create([
        'tenant_id' => $tenant->id,
        'worker_id' => $worker->id,
        'internal_team_id' => $team->id,
        'clock_in_clock_point_id' => $clockPoint->id,
        'clock_out_clock_point_id' => $clockPoint->id,
        'clock_in_at' => $day,
        'clock_out_at' => $day->copy()->setTime(10, 26),
        'total_break_minutes' => 0,
        'status' => WorkShiftStatus::Closed,
    ]);
    WorkShift::factory()->closed()->create([
        'tenant_id' => $tenant->id,
        'worker_id' => $worker->id,
        'internal_team_id' => $team->id,
        'clock_in_clock_point_id' => $clockPoint->id,
        'clock_out_clock_point_id' => $clockPoint->id,
        'clock_in_at' => $day->copy()->setTime(13, 0),
        'clock_out_at' => $day->copy()->setTime(14, 10),
        'total_break_minutes' => 15,
        'status' => WorkShiftStatus::Closed,
    ]);

    $hours = app(ListWorkerHoursAction::class)->handle(
        $worker,
        (int) $tenant->id,
        now()->startOfMonth(),
        now()->endOfMonth(),
    );

    expect($hours->shifts)->toHaveCount(2)
        ->and($hours->days)->toHaveCount(1)
        ->and($hours->days->first()->dateLabel)->toBe($day->format('d-m-Y'))
        ->and($hours->days->first()->isOpen)->toBeFalse()
        ->and($hours->days->first()->timesLine)->toContain('In : 09:45'.__('time.duration.hour_short'))
        ->and($hours->days->first()->timesLine)->toContain('14:10'.__('time.duration.hour_short'))
        ->and($hours->days->first()->breakLine)->toBe(__('time.portal.hours.break_line', [
            'break' => '15 '.__('time.duration.minute_short'),
        ]));

    signInHoursWorker($clockPoint)
        ->call('openHours')
        ->assertSee($hours->days->first()->dateLabel, false)
        ->assertSee(__('time.status.closed'), false)
        ->assertSeeHtml('wp-pill--done')
        ->assertSee($hours->days->first()->timesLine, false)
        ->assertSee($hours->days->first()->breakLine, false);
});

it('toont een geklokte pauze op een nog open dienst van vandaag', function () {
    [$tenant, $team, $clockPoint, $worker] = hoursPortalTenant();
    $day = now()->startOfDay()->setTime(8, 0);
    $shift = WorkShift::factory()->create([
        'tenant_id' => $tenant->id,
        'worker_id' => $worker->id,
        'internal_team_id' => $team->id,
        'clock_in_clock_point_id' => $clockPoint->id,
        'clock_in_at' => $day,
        'clock_out_at' => null,
        'total_break_minutes' => 0,
        'status' => WorkShiftStatus::Open,
    ]);
    WorkBreak::query()->create([
        'tenant_id' => $tenant->id,
        'work_shift_id' => $shift->id,
        'started_at' => $day->copy()->setTime(12, 0),
        'ended_at' => $day->copy()->setTime(12, 25),
        'break_type' => BreakType::Break,
    ]);

    $hours = app(ListWorkerHoursAction::class)->handle(
        $worker,
        (int) $tenant->id,
        now()->startOfMonth(),
        now()->endOfMonth(),
    );

    expect($hours->days)->toHaveCount(1)
        ->and($hours->days->first()->isOpen)->toBeTrue()
        ->and($hours->days->first()->breakLine)->toBe(__('time.portal.hours.break_line', [
            'break' => '25 '.__('time.duration.minute_short'),
        ]))
        ->and($hours->days->first()->breakLine)->not->toBe(__('time.portal.hours.break_line', [
            'break' => __('time.portal.hours.break_none'),
        ]));

    signInHoursWorker($clockPoint)
        ->call('openHours')
        ->assertSee($hours->days->first()->breakLine, false)
        ->assertDontSee(__('time.portal.hours.break_line', [
            'break' => __('time.portal.hours.break_none'),
        ]), false);
});

it('isoleert eigen uren per tenant in de Action', function () {
    [$tenantA, $teamA, $clockPointA, $workerA] = hoursPortalTenant();
    WorkShift::factory()->closed()->create([
        'tenant_id' => $tenantA->id,
        'worker_id' => $workerA->id,
        'internal_team_id' => $teamA->id,
        'clock_in_clock_point_id' => $clockPointA->id,
        'clock_out_clock_point_id' => $clockPointA->id,
        'clock_in_at' => now()->startOfMonth()->addDay()->setTime(8, 0),
        'clock_out_at' => now()->startOfMonth()->addDay()->setTime(12, 0),
        'status' => WorkShiftStatus::Closed,
    ]);

    $tenantB = Tenant::factory()->create(['has_time_module' => true]);
    Tenancy::actAs($tenantB->id);
    $teamB = InternalTeam::factory()->create(['tenant_id' => $tenantB->id]);
    $clockPointB = ClockPoint::factory()->create(['tenant_id' => $tenantB->id]);
    $workerB = Worker::factory()->create([
        'tenant_id' => $tenantB->id,
        'internal_team_id' => $teamB->id,
    ]);
    WorkShift::factory()->closed()->create([
        'tenant_id' => $tenantB->id,
        'worker_id' => $workerB->id,
        'internal_team_id' => $teamB->id,
        'clock_in_clock_point_id' => $clockPointB->id,
        'clock_out_clock_point_id' => $clockPointB->id,
        'clock_in_at' => now()->startOfMonth()->addDay()->setTime(10, 0),
        'clock_out_at' => now()->startOfMonth()->addDay()->setTime(18, 0),
        'status' => WorkShiftStatus::Closed,
    ]);

    $hours = app(ListWorkerHoursAction::class)->handle(
        $workerB,
        (int) $tenantB->id,
        now()->startOfMonth(),
        now()->endOfMonth(),
    );

    expect($hours->shifts)->toHaveCount(1)
        ->and($hours->shifts->first()->worker_id)->toBe($workerB->id)
        ->and($hours->shifts->first()->clock_in_at->format('H:i'))->toBe('10:00');
});

it('toont in Mijn uren dat de uitvoerder met de pincode op het klokscherm klokte', function () {
    [$tenant, $team, $clockPoint, $worker] = hoursPortalTenant();
    $pinDay = now()->startOfMonth()->addDays(2)->setTime(8, 0);
    $phoneDay = now()->startOfMonth()->addDays(4)->setTime(8, 0);
    WorkShift::factory()->closed()->create([
        'tenant_id' => $tenant->id,
        'worker_id' => $worker->id,
        'internal_team_id' => $team->id,
        'clock_in_clock_point_id' => $clockPoint->id,
        'clock_out_clock_point_id' => $clockPoint->id,
        'clock_in_at' => $pinDay,
        'clock_out_at' => $pinDay->copy()->setTime(16, 0),
        'clock_in_source' => ClockSource::ClockPointQr,
        'clock_out_source' => ClockSource::ClockDisplayPin,
        'status' => WorkShiftStatus::Closed,
    ]);
    WorkShift::factory()->closed()->create([
        'tenant_id' => $tenant->id,
        'worker_id' => $worker->id,
        'internal_team_id' => $team->id,
        'clock_in_clock_point_id' => $clockPoint->id,
        'clock_out_clock_point_id' => $clockPoint->id,
        'clock_in_at' => $phoneDay,
        'clock_out_at' => $phoneDay->copy()->setTime(16, 0),
        'clock_in_source' => ClockSource::ClockPointQr,
        'clock_out_source' => ClockSource::ClockPointQr,
        'status' => WorkShiftStatus::Closed,
    ]);

    $snapshot = app(ListWorkerHoursAction::class)->handle(
        $worker,
        (int) $tenant->id,
        now()->startOfMonth(),
        now()->endOfMonth(),
    );
    $byDate = $snapshot->days->keyBy('dateKey');

    expect($byDate[$pinDay->toDateString()]->viaDisplayPin)->toBeTrue()
        ->and($byDate[$phoneDay->toDateString()]->viaDisplayPin)->toBeFalse();

    signInHoursWorker($clockPoint)
        ->call('openHours')
        ->assertSee(__('time.portal.hours.pin_badge'), false);
});
