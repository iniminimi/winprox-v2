<?php

declare(strict_types=1);

use App\Actions\Dashboard\BuildDashboardIntentHubAction;
use App\Actions\Time\ListBalanceBatchCandidatesAction;
use App\Actions\Time\SaveWorkerBalanceCheckpointAction;
use App\Actions\Time\SaveWorkerBalanceCheckpointBatchAction;
use App\Actions\Time\WorkerRecupBalanceAction;
use App\Data\Time\SaveBalanceCheckpointBatchData;
use App\Data\Time\SaveBalanceCheckpointData;
use App\Enums\BalanceCheckpointReason;
use App\Livewire\Time\OvertimeBatch;
use App\Models\InternalTeam;
use App\Models\Location;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Worker;
use App\Models\WorkerBalanceCheckpoint;
use App\Support\Tenancy;
use Carbon\Carbon;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

afterEach(function () {
    Carbon::setTestNow();
    Tenancy::forget();
});

/**
 * @return array{0: Tenant, 1: Location, 2: InternalTeam, 3: User}
 */
function batchTenant(string $now = '2027-01-10 09:00:00'): array
{
    Carbon::setTestNow(Carbon::parse($now));
    $tenant = Tenant::factory()->create(['has_time_module' => true]);
    Tenancy::actAs($tenant->id);
    $location = Location::factory()->create(['tenant_id' => $tenant->id, 'is_active' => true]);
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id, 'clocks_all_locations' => false]);
    $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id]);

    return [$tenant, $location, $team, $admin];
}

function batchWorker(Tenant $tenant, InternalTeam $team, ?Location $location, string $last, int $startMinutes = 0, bool $everywhere = false): Worker
{
    $worker = Worker::factory()->create([
        'tenant_id' => $tenant->id,
        'internal_team_id' => $team->id,
        'first_name' => 'Test',
        'last_name' => $last,
        'is_active' => true,
        'clocks_all_locations' => $everywhere,
    ]);
    if ($location !== null) {
        $worker->locations()->attach($location->id);
    }
    app(SaveWorkerBalanceCheckpointAction::class)->handle(
        $tenant,
        new SaveBalanceCheckpointData((int) $worker->id, '2026-12-14', BalanceCheckpointReason::Start, $startMinutes, null),
        null,
    );

    return $worker;
}

it('toont per locatie alleen haar uitvoerders en wie overal inklokt apart', function () {
    [$tenant, $location, $team] = batchTenant();
    $other = Location::factory()->create(['tenant_id' => $tenant->id]);
    $here = batchWorker($tenant, $team, $location, 'Hier');
    batchWorker($tenant, $team, $other, 'Elders');
    $everywhere = batchWorker($tenant, $team, $location, 'Overal', 0, true);
    $allTeam = InternalTeam::factory()->create(['tenant_id' => $tenant->id, 'clocks_all_locations' => true]);
    $teamWide = batchWorker($tenant, $allTeam, null, 'Teambreed');

    $list = app(ListBalanceBatchCandidatesAction::class);
    $atLocation = collect($list->handle($tenant, (int) $location->id, '2027-01-01', BalanceCheckpointReason::Payout, null))
        ->map(fn ($row) => (int) $row['worker']->id)->all();
    $all = collect($list->handle($tenant, null, '2027-01-01', BalanceCheckpointReason::Payout, null))
        ->map(fn ($row) => (int) $row['worker']->id)->sort()->values()->all();

    expect($atLocation)->toBe([(int) $here->id])
        ->and($all)->toBe(collect([(int) $everywhere->id, (int) $teamWide->id])->sort()->values()->all());
});

it('betaalt alles boven 30 uur uit in één keer', function () {
    [$tenant, $location, $team, $admin] = batchTenant();
    $high = batchWorker($tenant, $team, $location, 'Aerts', 40 * 60);
    $low = batchWorker($tenant, $team, $location, 'Bos', 20 * 60);
    $mid = batchWorker($tenant, $team, $location, 'Claes', 35 * 60);

    Livewire::actingAs($admin)
        ->test(OvertimeBatch::class)
        ->call('openBatch')
        ->set('location', (string) $location->id)
        ->set('reason', BalanceCheckpointReason::Payout->value)
        ->set('date', '2027-01-01')
        ->call('selectAll')
        ->set('cap', '30')
        ->call('applyCap')
        ->assertSet('amounts.'.$high->id, '30:00')
        ->assertSet('checked.'.$low->id, false)
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('balance-batch-saved');

    $saved = WorkerBalanceCheckpoint::query()->where('reason', BalanceCheckpointReason::Payout)->get();
    $balance = app(WorkerRecupBalanceAction::class);

    expect($saved)->toHaveCount(2)
        ->and($saved->pluck('batch_id')->unique())->toHaveCount(1)
        ->and($saved->firstWhere('worker_id', $high->id)->calculated_minutes)->toBe(2400)
        ->and($balance->handle($tenant, $high))->toBe(1800)
        ->and($balance->handle($tenant, $mid))->toBe(1800)
        ->and($balance->handle($tenant, $low))->toBe(1200);
});

it('zet aangevinkten op 0 en draait de reeks terug', function () {
    [$tenant, $location, $team, $admin] = batchTenant();
    $a = batchWorker($tenant, $team, $location, 'Aerts', 600);
    $b = batchWorker($tenant, $team, $location, 'Bos', 300);

    $component = Livewire::actingAs($admin)
        ->test(OvertimeBatch::class)
        ->call('openBatch')
        ->set('location', (string) $location->id)
        ->set('date', '2027-01-01')
        ->call('selectAll')
        ->call('setZero')
        ->call('save')
        ->assertHasNoErrors();

    expect(app(WorkerRecupBalanceAction::class)->handle($tenant, $a))->toBe(0)
        ->and(app(WorkerRecupBalanceAction::class)->handle($tenant, $b))->toBe(0);

    $batchId = WorkerBalanceCheckpoint::query()->whereNotNull('batch_id')->value('batch_id');
    $component->call('undo', $batchId)->assertDispatched('balance-batch-saved');

    expect(WorkerBalanceCheckpoint::query()->whereNotNull('batch_id')->count())->toBe(0)
        ->and(app(WorkerRecupBalanceAction::class)->handle($tenant, $a))->toBe(600);
});

it('slaat wie al een ijkpunt op die dag heeft over', function () {
    [$tenant, $location, $team, $admin] = batchTenant();
    $a = batchWorker($tenant, $team, $location, 'Aerts', 600);
    $b = batchWorker($tenant, $team, $location, 'Bos', 300);
    app(SaveWorkerBalanceCheckpointAction::class)->handle(
        $tenant,
        new SaveBalanceCheckpointData((int) $b->id, '2027-01-01', BalanceCheckpointReason::Correction, 120, null),
        null,
    );

    $rows = app(ListBalanceBatchCandidatesAction::class)->handle($tenant, (int) $location->id, '2027-01-01', BalanceCheckpointReason::Payout, null);
    expect(collect($rows)->firstWhere(fn ($row) => (int) $row['worker']->id === (int) $b->id)['problem'])->toBe('exists_on_day');

    $result = app(SaveWorkerBalanceCheckpointBatchAction::class)->handle(
        $tenant,
        new SaveBalanceCheckpointBatchData('2027-01-01', BalanceCheckpointReason::Payout, [
            ['worker_id' => (int) $a->id, 'balance_minutes' => 0],
            ['worker_id' => (int) $b->id, 'balance_minutes' => 0],
        ], null),
        (int) $admin->id,
    );

    expect($result['saved'])->toBe(1)
        ->and($result['skipped'])->toBe([(int) $b->id])
        ->and(app(WorkerRecupBalanceAction::class)->handle($tenant, $b))->toBe(120);
});

it('bewaart niets als één lijn niet kan', function () {
    [$tenant, $location, $team, $admin] = batchTenant();
    $a = batchWorker($tenant, $team, $location, 'Aerts', 600);
    $late = Worker::factory()->create(['tenant_id' => $tenant->id, 'internal_team_id' => $team->id]);
    app(SaveWorkerBalanceCheckpointAction::class)->handle(
        $tenant,
        new SaveBalanceCheckpointData((int) $late->id, '2027-02-01', BalanceCheckpointReason::Start, 0, null),
        null,
    );

    expect(fn () => app(SaveWorkerBalanceCheckpointBatchAction::class)->handle(
        $tenant,
        new SaveBalanceCheckpointBatchData('2027-01-01', BalanceCheckpointReason::Payout, [
            ['worker_id' => (int) $a->id, 'balance_minutes' => 0],
            ['worker_id' => (int) $late->id, 'balance_minutes' => 0],
        ], null),
        (int) $admin->id,
    ))->toThrow(ValidationException::class);

    expect(WorkerBalanceCheckpoint::query()->where('reason', BalanceCheckpointReason::Payout)->count())->toBe(0);
});

it('zet en draait een reeks terug via de API', function () {
    [$tenant, $location, $team, $admin] = batchTenant();
    $a = batchWorker($tenant, $team, $location, 'Aerts', 600);
    $token = $admin->createToken('batch', ['time:read', 'time:write'])->plainTextToken;

    $batchId = $this->withToken($token)
        ->postJson('/api/v1/time/balance-checkpoints/batch', [
            'date' => '2027-01-01',
            'reason' => 'payout',
            'rows' => [['worker_id' => $a->id, 'balance_minutes' => 0]],
        ])
        ->assertCreated()
        ->assertJsonPath('data.saved', 1)
        ->json('data.batch_id');

    $this->withToken($token)
        ->deleteJson('/api/v1/time/balance-checkpoints/batch/'.$batchId)
        ->assertOk()
        ->assertJsonPath('data.deleted', 1);

    expect(app(WorkerRecupBalanceAction::class)->handle($tenant, $a))->toBe(600);
});

it('toont de tegel Overurencorrectie op de startpagina en opent de popup meteen', function () {
    [$tenant, , , $admin] = batchTenant();
    $hub = app(BuildDashboardIntentHubAction::class)->handle($tenant, $admin);
    $tile = collect($hub->tiles)->firstWhere('key', 'overtime_correction');
    expect($tile)->not->toBeNull()
        ->and($tile['href'])->toBe(route('time.overtime.index', ['correction' => 1]));

    $this->actingAs($admin)
        ->get(route('time.overtime.index', ['correction' => 1]))
        ->assertOk()
        ->assertSee(__('time.balance.batch.help'));

    $this->actingAs($admin)
        ->get(route('time.overtime.index'))
        ->assertOk()
        ->assertDontSee(__('time.balance.batch.help'));
});

it('toont de tegel Overurencorrectie niet zonder uurrooster', function () {
    [$tenant, , , $admin] = batchTenant();
    $tenant->forceFill(['has_time_module' => false])->save();

    $hub = app(BuildDashboardIntentHubAction::class)->handle($tenant->fresh(), $admin);

    expect(collect($hub->tiles)->pluck('key'))->not->toContain('overtime_correction');
});

it('toont de tegel Overuren bekijken op de startpagina en opent Overuren', function () {
    [$tenant, , , $admin] = batchTenant();
    $hub = app(BuildDashboardIntentHubAction::class)->handle($tenant, $admin);
    $tile = collect($hub->tiles)->firstWhere('key', 'overtime');

    expect($tile)->not->toBeNull()
        ->and($tile['icon'])->toBe('hourglass')
        ->and($tile['title'])->toBe('dashboard.intent.tiles.overtime.title')
        ->and($tile['href'])->toBe(route('time.overtime.index'));

    $this->actingAs($admin)
        ->get($tile['href'])
        ->assertOk();
});

it('toont de tegel Overuren bekijken niet zonder uurrooster', function () {
    [$tenant, , , $admin] = batchTenant();
    $tenant->forceFill(['has_time_module' => false])->save();

    $hub = app(BuildDashboardIntentHubAction::class)->handle($tenant->fresh(), $admin);

    expect(collect($hub->tiles)->pluck('key'))->not->toContain('overtime');
});
