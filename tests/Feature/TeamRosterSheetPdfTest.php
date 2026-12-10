<?php

use App\Actions\Time\PrerenderTeamRosterSheetPdfsAction;
use App\Actions\Time\RenderTeamRosterSheetPdfAction;
use App\Enums\PlannedShiftStatus;
use App\Enums\ShiftTypeKind;
use App\Events\Time\SchedulePublished;
use App\Events\Time\ScheduleSaved;
use App\Jobs\PrerenderTeamRosterSheetPdfsJob;
use App\Models\InternalTeam;
use App\Models\Location;
use App\Models\PlannedShift;
use App\Models\Tenant;
use App\Models\Worker;
use App\Support\Portal\WorkerDeviceSession;
use App\Support\Tenancy;
use Carbon\Carbon;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

function teamPdfTenant(): array
{
    $tenant = Tenant::factory()->create(['has_time_module' => true, 'time_team_roster' => true]);
    Tenancy::actAs($tenant->id);
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    $location = Location::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Abdij']);
    $worker = Worker::factory()->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $team->id,
        'first_name' => 'Iris',
        'last_name' => 'Vandamme',
    ]);
    $worker->locations()->attach($location->id);

    return [$tenant, $team, $location, $worker];
}

function teamPdfShift(Tenant $tenant, Worker $worker, string $date, array $overrides = []): PlannedShift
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

it('maakt één PDF per locatie, maand en taal en hergebruikt die tot het rooster wijzigt', function () {
    Storage::fake('local');
    $this->travelTo(Carbon::parse('2026-10-19 12:00:00'));
    [$tenant, , $location, $worker] = teamPdfTenant();
    $shift = teamPdfShift($tenant, $worker, '2026-10-20');
    $render = app(RenderTeamRosterSheetPdfAction::class);

    $first = $render->handle($tenant->id, $location->id, '2026-10-01', 'nl');
    expect($first->rendered)->toBeTrue()
        ->and(Storage::disk('local')->get($first->path))->toStartWith('%PDF');

    $again = $render->handle($tenant->id, $location->id, '2026-10-01', 'nl');
    expect($again->rendered)->toBeFalse()->and($again->path)->toBe($first->path);

    $shift->update(['start_time' => '08:00', 'end_time' => '16:00']);
    $changed = $render->handle($tenant->id, $location->id, '2026-10-01', 'nl');
    expect($changed->rendered)->toBeTrue()
        ->and($changed->path)->not->toBe($first->path)
        ->and(Storage::disk('local')->exists($first->path))->toBeFalse()
        ->and(Storage::disk('local')->files('team-sheets/'.$tenant->id.'/'.$location->id))->toHaveCount(1);
});

it('neemt concepten niet op in de PDF', function () {
    Storage::fake('local');
    $this->travelTo(Carbon::parse('2026-10-19 12:00:00'));
    [$tenant, , $location, $worker] = teamPdfTenant();
    teamPdfShift($tenant, $worker, '2026-10-20');
    $render = app(RenderTeamRosterSheetPdfAction::class);

    $before = $render->handle($tenant->id, $location->id, '2026-10-01', 'nl');
    teamPdfShift($tenant, $worker, '2026-10-21', ['status' => PlannedShiftStatus::Draft]);
    $after = $render->handle($tenant->id, $location->id, '2026-10-01', 'nl');

    expect($after->rendered)->toBeFalse()->and($after->path)->toBe($before->path);
});

it('zet na publiceren en wijzigen een PDF klaar op de achtergrond', function () {
    [$tenant, , , $worker] = teamPdfTenant();

    event(new SchedulePublished($tenant->id, null, '2026-10-19', [$worker->id], 3));
    event(new ScheduleSaved($tenant->id, null, '2026-10-19', [$worker->id], ['2026-10-21'], 1));

    Queue::assertPushed(PrerenderTeamRosterSheetPdfsJob::class, 2);
});

it('rendert vooraf voor de locaties en maanden die het rooster raakt', function () {
    Storage::fake('local');
    $this->travelTo(Carbon::parse('2026-10-19 12:00:00'));
    [$tenant, , $location, $worker] = teamPdfTenant();
    $elsewhere = Location::factory()->create(['tenant_id' => $tenant->id]);
    teamPdfShift($tenant, $worker, '2026-11-03', ['location_id' => $elsewhere->id]);

    $count = app(PrerenderTeamRosterSheetPdfsAction::class)->handle(
        $tenant->id,
        [$worker->id],
        ['2026-09-30', '2026-10-20', '2026-11-03', '2027-02-01'],
    );

    // Abdij + andere locatie × oktober + november; september en februari vallen buiten.
    expect($count)->toBe(4)
        ->and(Storage::disk('local')->files('team-sheets/'.$tenant->id.'/'.$location->id))->toHaveCount(2)
        ->and(Storage::disk('local')->files('team-sheets/'.$tenant->id.'/'.$elsewhere->id))->toHaveCount(2);
});

it('rendert niets vooraf als het teamrooster uit staat', function () {
    Storage::fake('local');
    [$tenant, , , $worker] = teamPdfTenant();
    $tenant->update(['time_team_roster' => false]);

    expect(app(PrerenderTeamRosterSheetPdfsAction::class)->handle($tenant->id, [$worker->id], [now()->toDateString()]))
        ->toBe(0);
});

it('geeft de PDF alleen via een ondertekende link aan een aangemelde uitvoerder', function () {
    Storage::fake('local');
    $this->travelTo(Carbon::parse('2026-10-19 12:00:00'));
    [$tenant, $team, $location, $worker] = teamPdfTenant();
    teamPdfShift($tenant, $worker, '2026-10-20');
    $params = ['tenant' => $tenant->id, 'location' => $location->id, 'month' => '2026-10', 'locale' => 'nl'];
    $signed = URL::temporarySignedRoute('portal.team-sheet.pdf', now()->addHour(), $params);

    $this->get(route('portal.team-sheet.pdf', $params))->assertForbidden();
    $this->get($signed)->assertForbidden();

    WorkerDeviceSession::bindRememberedWorker($team, $worker);
    $response = $this->get($signed)->assertOk();
    expect($response->headers->get('Content-Type'))->toBe('application/pdf')
        ->and((string) $response->headers->get('Content-Disposition'))->toStartWith('inline');
});
