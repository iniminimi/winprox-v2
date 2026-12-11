<?php

use App\Actions\Time\ListPublishedLocationRosterSheetAction;
use App\Actions\Time\ListTeamRosterSheetPdfOptionsAction;
use App\Enums\PlannedShiftStatus;
use App\Enums\ShiftTypeColor;
use App\Enums\ShiftTypeKind;
use App\Livewire\Public\TimePortal;
use App\Models\ClockPoint;
use App\Models\InternalTeam;
use App\Models\Location;
use App\Models\PlannedShift;
use App\Models\ShiftType;
use App\Models\Tenant;
use App\Models\Worker;
use App\Support\Tenancy;
use Carbon\Carbon;
use Livewire\Livewire;

function teamSheetTenant(): array
{
    $tenant = Tenant::factory()->create(['has_time_module' => true, 'time_team_roster' => true]);
    Tenancy::actAs($tenant->id);
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    $location = Location::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Abdij']);
    $clockPoint = ClockPoint::factory()->create([
        'tenant_id' => $tenant->id,
        'name' => 'Poort Noord',
        'location_id' => $location->id,
        'qr_token' => 'team-sheet-'.$tenant->id,
    ]);
    $worker = Worker::factory()->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $team->id,
        'first_name' => 'Jan',
        'last_name' => 'Janssen',
        'field_icon_slug' => 'heart',
    ]);
    $worker->locations()->attach($location->id);

    return [$tenant, $team, $clockPoint, $worker, $location];
}

function teamSheetColleague(Tenant $tenant, InternalTeam $team, string $first, string $last, ?Location $location = null): Worker
{
    $colleague = Worker::factory()->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $team->id,
        'first_name' => $first,
        'last_name' => $last,
    ]);
    if ($location !== null) {
        $colleague->locations()->attach($location->id);
    }

    return $colleague;
}

function teamSheetShift(Tenant $tenant, Worker $worker, string $date, array $overrides = []): PlannedShift
{
    return PlannedShift::factory()->create(array_merge([
        'tenant_id' => $tenant->id,
        'worker_id' => $worker->id,
        'work_date' => $date,
        'kind' => ShiftTypeKind::Work,
        'status' => PlannedShiftStatus::Published,
        'start_time' => '07:00',
        'end_time' => '15:00',
    ], $overrides));
}

/** Alleen de HTML van het maandblad, zonder de rest van het portaal (hulpteksten e.d.). */
function teamSheetPortal(ClockPoint $clockPoint): mixed
{
    return Livewire::test(TimePortal::class, ['token' => $clockPoint->qr_token])
        ->set('first_name', 'Jan')
        ->set('last_name', 'Janssen')
        ->call('identifyWorker')
        ->set('sign_in_icon_slug', 'heart')
        ->call('signInWithIcon')
        ->call('openTeamSchedule');
}

function teamSheetFor(Tenant $tenant, Location $location, string $month = '2026-10-01')
{
    return app(ListPublishedLocationRosterSheetAction::class)->handle((int) $tenant->id, (int) $location->id, $month, 'nl');
}

it('zet gepubliceerde diensten van de hele maand op het blad, zonder concepten', function () {
    $this->travelTo(Carbon::parse('2026-10-19 12:00:00'));
    [$tenant, $team, , $worker, $location] = teamSheetTenant();
    $colleague = teamSheetColleague($tenant, $team, 'Iris', 'Vandamme', $location);
    $type = ShiftType::factory()->create([
        'tenant_id' => $tenant->id, 'code' => 'VR', 'color' => ShiftTypeColor::Blue,
        'start_time' => '06:00', 'end_time' => '14:00',
    ]);
    teamSheetShift($tenant, $colleague, '2026-10-02', ['shift_type_id' => $type->id]);
    teamSheetShift($tenant, $worker, '2026-10-20', ['start_time' => '08:00', 'end_time' => '16:00']);
    teamSheetShift($tenant, $colleague, '2026-10-21', [
        'start_time' => '18:00', 'end_time' => '22:00', 'status' => PlannedShiftStatus::Draft,
    ]);

    $sheet = teamSheetFor($tenant, $location);

    expect($sheet->dates)->toHaveCount(31)
        ->and($sheet->locationName)->toBe('Abdij')
        ->and(collect($sheet->rows)->where('type', 'worker')->pluck('name')->all())->toBe(['Iris Vandamme', 'Jan Janssen'])
        ->and($sheet->cells[$colleague->id.':2026-10-02'])->toMatchArray(['display' => 'VR', 'color' => 'blue', 'absent' => false])
        ->and($sheet->cells[$worker->id.':2026-10-20']['display'])->toBe('08:00-16:00')
        ->and($sheet->cells)->not->toHaveKey($colleague->id.':2026-10-21')
        ->and($sheet->legend)->toBe([['code' => 'VR', 'hours' => '06:00–14:00', 'color' => 'blue']]);
});

it('toont afwezigheid zonder code', function () {
    $this->travelTo(Carbon::parse('2026-10-19 12:00:00'));
    [$tenant, $team, , , $location] = teamSheetTenant();
    $colleague = teamSheetColleague($tenant, $team, 'Zieke', 'Collega', $location);
    teamSheetShift($tenant, $colleague, '2026-10-22', [
        'kind' => ShiftTypeKind::Sick, 'start_time' => null, 'end_time' => null,
    ]);

    expect(teamSheetFor($tenant, $location)->cells[$colleague->id.':2026-10-22'])
        ->toBe(['display' => '', 'color' => 'none', 'multi' => false, 'absent' => true]);
});

it('neemt van invallers alleen de diensten op deze locatie', function () {
    $this->travelTo(Carbon::parse('2026-10-19 12:00:00'));
    [$tenant, $team, , , $location] = teamSheetTenant();
    $elsewhere = Location::factory()->create(['tenant_id' => $tenant->id]);
    $invaller = teamSheetColleague($tenant, $team, 'Vlinder', 'Invaller');
    teamSheetShift($tenant, $invaller, '2026-10-20', [
        'location_id' => $location->id, 'start_time' => '09:00', 'end_time' => '13:00',
    ]);
    teamSheetShift($tenant, $invaller, '2026-10-21', [
        'location_id' => $elsewhere->id, 'start_time' => '14:00', 'end_time' => '19:00',
    ]);

    $sheet = teamSheetFor($tenant, $location);

    expect($sheet->cells)->toHaveKey($invaller->id.':2026-10-20')
        ->and($sheet->cells)->not->toHaveKey($invaller->id.':2026-10-21');
});

it('biedt de lopende maand en de volgende gepubliceerde maanden aan, hoogstens twee vooruit', function () {
    $this->travelTo(Carbon::parse('2026-10-19 12:00:00'));
    [$tenant, , , $worker, $location] = teamSheetTenant();
    teamSheetShift($tenant, $worker, '2026-11-05');
    teamSheetShift($tenant, $worker, '2026-12-05');
    teamSheetShift($tenant, $worker, '2027-01-05');

    $options = app(ListTeamRosterSheetPdfOptionsAction::class)->handle($tenant->id, [$location->id], null, 'nl');

    expect(array_column($options->months, 'month'))->toBe(['2026-10', '2026-11', '2026-12']);
});

it('stopt bij een maand zonder gepubliceerde diensten', function () {
    $this->travelTo(Carbon::parse('2026-10-19 12:00:00'));
    [$tenant, , , $worker, $location] = teamSheetTenant();
    teamSheetShift($tenant, $worker, '2026-11-05', ['status' => PlannedShiftStatus::Draft]);
    teamSheetShift($tenant, $worker, '2026-12-05');

    $options = app(ListTeamRosterSheetPdfOptionsAction::class)->handle($tenant->id, [$location->id], null, 'nl');

    expect(array_column($options->months, 'month'))->toBe(['2026-10']);
});

it('valt terug op een eigen locatie bij een vreemde locatie', function () {
    [$tenant, , , , $location] = teamSheetTenant();
    $foreign = Location::factory()->create(['tenant_id' => $tenant->id]);

    $options = app(ListTeamRosterSheetPdfOptionsAction::class)->handle($tenant->id, [$location->id], $foreign->id, 'nl');

    expect($options->locationId)->toBe((int) $location->id)
        ->and($options->locations)->toBe([['id' => (int) $location->id, 'name' => 'Abdij']]);
});

it('toont in het teamrooster een PDF-knop per maand met een ondertekende link', function () {
    $this->travelTo(Carbon::parse('2026-10-19 12:00:00'));
    [$tenant, , $clockPoint, $worker, $location] = teamSheetTenant();
    teamSheetShift($tenant, $worker, '2026-11-05');

    $locale = app()->getLocale();
    $label = fn (string $date) => Carbon::parse($date)->locale($locale)->translatedFormat('F Y');

    teamSheetPortal($clockPoint)
        ->assertSee(__('time.portal.team_schedule.pdf_button').' · '.$label('2026-10-01'), false)
        ->assertSee(__('time.portal.team_schedule.pdf_button').' · '.$label('2026-11-01'), false)
        ->assertSee('/team-sheet/'.$tenant->id.'/'.$location->id.'/2026-10/'.$locale, false)
        ->assertSee('signature=', false)
        ->assertDontSee('wire:model.live="teamPdfLocationId"', false);
});

it('toont een keuzelijst bij meerdere locaties', function () {
    $this->travelTo(Carbon::parse('2026-10-19 12:00:00'));
    [$tenant, , $clockPoint, $worker, $location] = teamSheetTenant();
    $second = Location::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Zeedijk']);
    $worker->locations()->attach($second->id);

    teamSheetPortal($clockPoint)
        ->assertSee('wire:model.live="teamPdfLocationId"', false)
        ->assertSet('teamPdfLocationId', $location->id)
        ->assertSee('/team-sheet/'.$tenant->id.'/'.$location->id.'/2026-10/', false)
        ->set('teamPdfLocationId', $second->id)
        ->assertSee('/team-sheet/'.$tenant->id.'/'.$second->id.'/2026-10/', false);
});
