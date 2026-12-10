<?php

use App\Actions\Time\ListPublishedLocationRosterSheetAction;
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
function teamSheetHtml(string $html): string
{
    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html, LIBXML_NOERROR);
    $node = (new DOMXPath($dom))->query('//div[contains(concat(" ", normalize-space(@class), " "), " wp-team-sheet ")]')->item(0);

    return $node === null ? '' : (string) $dom->saveHTML($node);
}

function teamSheetOpen(ClockPoint $clockPoint): mixed
{
    return Livewire::test(TimePortal::class, ['token' => $clockPoint->qr_token])
        ->set('first_name', 'Jan')
        ->set('last_name', 'Janssen')
        ->call('identifyWorker')
        ->set('sign_in_icon_slug', 'heart')
        ->call('signInWithIcon')
        ->call('openTeamSchedule')
        ->call('openTeamSheet');
}

it('toont het maandblad met gepubliceerde diensten, ook van voorbije dagen', function () {
    $this->travelTo(Carbon::parse('2026-10-19 12:00:00'));
    [$tenant, $team, $clockPoint, $worker, $location] = teamSheetTenant();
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

    $component = teamSheetOpen($clockPoint)
        ->assertSet('teamSheetOpen', true)
        ->assertSee(__('time.portal.team_schedule.sheet_button'), false)
        ->assertSee('Iris Vandamme', false)
        ->assertSee('VR', false)
        ->assertSee('wp-roster-cell--blue', false)
        ->assertSee('08:00-16:00', false)
        ->assertSee('06:00–14:00', false) // legende
        ->assertDontSee('18:00-22:00', false); // concept nooit zichtbaar

    expect(substr_count($component->html(), '<th scope="row"'))->toBe(2);
});

it('toont afwezigheid grijs gestreept zonder code', function () {
    $this->travelTo(Carbon::parse('2026-10-19 12:00:00'));
    [$tenant, $team, $clockPoint, $worker, $location] = teamSheetTenant();
    $colleague = teamSheetColleague($tenant, $team, 'Zieke', 'Collega', $location);
    teamSheetShift($tenant, $colleague, '2026-10-22', [
        'kind' => ShiftTypeKind::Sick, 'start_time' => null, 'end_time' => null,
    ]);

    $html = teamSheetHtml(teamSheetOpen($clockPoint)->html());

    expect($html)
        ->toContain('Zieke Collega')
        ->toContain('wp-team-sheet__absent')
        ->not->toContain('SICK')
        ->not->toContain(__('time.schedule.types.kinds.'.ShiftTypeKind::Sick->value));
});

it('toont van invallers alleen de diensten op deze locatie', function () {
    $this->travelTo(Carbon::parse('2026-10-19 12:00:00'));
    [$tenant, $team, $clockPoint, $worker, $location] = teamSheetTenant();
    $elsewhere = Location::factory()->create(['tenant_id' => $tenant->id]);
    $invaller = teamSheetColleague($tenant, $team, 'Vlinder', 'Invaller');

    teamSheetShift($tenant, $invaller, '2026-10-20', [
        'location_id' => $location->id, 'start_time' => '09:00', 'end_time' => '13:00',
    ]);
    teamSheetShift($tenant, $invaller, '2026-10-21', [
        'location_id' => $elsewhere->id, 'start_time' => '14:00', 'end_time' => '19:00',
    ]);

    teamSheetOpen($clockPoint)
        ->assertSee('Vlinder Invaller', false)
        ->assertSee('09:00-13:00', false)
        ->assertDontSee('14:00-19:00', false);
});

it('bladert alleen naar gepubliceerde maanden, hoogstens twee vooruit', function () {
    $this->travelTo(Carbon::parse('2026-10-19 12:00:00'));
    [$tenant, $team, $clockPoint, $worker, $location] = teamSheetTenant();
    teamSheetShift($tenant, $worker, '2026-11-05', ['start_time' => '05:00', 'end_time' => '11:00']);
    teamSheetShift($tenant, $worker, '2026-12-05', ['start_time' => '06:00', 'end_time' => '12:00']);
    teamSheetShift($tenant, $worker, '2027-01-05', ['start_time' => '07:00', 'end_time' => '13:00']);

    $component = teamSheetOpen($clockPoint)->assertSet('teamSheetCanGoNext', true);

    $component->call('nextTeamSheetMonth')
        ->assertSet('teamSheetMonth', '2026-11-01')
        ->assertSee('05:00-11:00', false)
        ->call('nextTeamSheetMonth')
        ->assertSet('teamSheetMonth', '2026-12-01')
        ->assertSee('06:00-12:00', false)
        ->assertSet('teamSheetCanGoNext', false)
        ->call('nextTeamSheetMonth')
        ->assertSet('teamSheetMonth', '2026-12-01')
        ->call('previousTeamSheetMonth')
        ->call('previousTeamSheetMonth')
        ->call('previousTeamSheetMonth')
        ->assertSet('teamSheetMonth', '2026-10-01');
});

it('stopt bij een maand zonder gepubliceerde diensten', function () {
    $this->travelTo(Carbon::parse('2026-10-19 12:00:00'));
    [$tenant, $team, $clockPoint, $worker, $location] = teamSheetTenant();
    teamSheetShift($tenant, $worker, '2026-11-05', ['status' => PlannedShiftStatus::Draft]);

    teamSheetOpen($clockPoint)
        ->assertSet('teamSheetCanGoNext', false)
        ->call('nextTeamSheetMonth')
        ->assertSet('teamSheetMonth', '2026-10-01');
});

it('toont een keuzelijst bij meerdere locaties', function () {
    $this->travelTo(Carbon::parse('2026-10-19 12:00:00'));
    [$tenant, $team, $clockPoint, $worker, $location] = teamSheetTenant();
    $second = Location::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Zeedijk']);
    $worker->locations()->attach($second->id);
    $abdij = teamSheetColleague($tenant, $team, 'Anna', 'Abdij', $location);
    $zee = teamSheetColleague($tenant, $team, 'Zeno', 'Zee', $second);
    teamSheetShift($tenant, $abdij, '2026-10-20');
    teamSheetShift($tenant, $zee, '2026-10-20');

    teamSheetOpen($clockPoint)
        ->assertSee('wp-team-sheet__location', false)
        ->assertSet('teamSheetLocationId', $location->id)
        ->assertSee('Anna Abdij', false)
        ->assertDontSee('Zeno Zee', false)
        ->set('teamSheetLocationId', $second->id)
        ->assertSee('Zeno Zee', false)
        ->assertDontSee('Anna Abdij', false);
});

it('valt terug op een eigen locatie bij een vreemde locatie', function () {
    $this->travelTo(Carbon::parse('2026-10-19 12:00:00'));
    [$tenant, $team, $clockPoint, $worker, $location] = teamSheetTenant();
    $foreign = Location::factory()->create(['tenant_id' => $tenant->id]);

    $sheet = app(ListPublishedLocationRosterSheetAction::class)->handle(
        $worker,
        (int) $tenant->id,
        [(int) $location->id],
        (int) $foreign->id,
        '2026-10-01',
    );

    expect($sheet->locationId)->toBe((int) $location->id)
        ->and($sheet->locations)->toHaveCount(1)
        ->and($sheet->dates)->toHaveCount(31)
        ->and($sheet->dates[0])->toBe('2026-10-01');
});

it('toont een PDF-knop met een ondertekende link', function () {
    $this->travelTo(Carbon::parse('2026-10-19 12:00:00'));
    [$tenant, $team, $clockPoint, $worker, $location] = teamSheetTenant();
    teamSheetShift($tenant, $worker, '2026-10-20');

    teamSheetOpen($clockPoint)
        ->assertSee(__('time.portal.team_schedule.pdf_button'), false)
        ->assertSee('/team-sheet/'.$tenant->id.'/'.$location->id.'/2026-10/', false)
        ->assertSee('signature=', false);
});
