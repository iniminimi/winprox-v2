<?php

use App\Actions\Notifications\SaveWorkerPushSubscriptionAction;
use App\Events\Time\SchedulePublished;
use App\Models\AuditLog;
use App\Models\InternalTeam;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Worker;
use App\Models\WorkerDevice;
use App\Support\Tenancy;
use Illuminate\Support\Facades\Event;

afterEach(fn () => Tenancy::forget());

/**
 * @return array{0: Tenant, 1: User}
 */
function readableAuditAdmin(): array
{
    $tenant = Tenant::factory()->create(['has_time_module' => true]);
    Tenancy::actAs($tenant->id);
    $admin = User::factory()->create([
        'tenant_id' => $tenant->id,
        'role' => User::ROLE_ADMIN,
        'name' => 'Jan Peeters',
    ]);

    return [$tenant, $admin];
}

it('registreert elke listener in app/Listeners precies één keer', function () {
    $raw = Event::getRawListeners();
    $counts = [];
    foreach ($raw as $listeners) {
        foreach ($listeners as $listener) {
            if (is_string($listener)) {
                $class = explode('@', $listener)[0];
                $counts[$class] = ($counts[$class] ?? 0) + 1;
            }
        }
    }

    foreach (glob(app_path('Listeners/*.php')) as $file) {
        $class = 'App\\Listeners\\'.basename($file, '.php');
        $events = $class === \App\Listeners\PrerenderTeamRosterSheetPdfs::class ? 2 : 1;

        expect($counts[$class] ?? 0)->toBe($events, $class);
    }
});

it('schrijft precies één auditregel per gepubliceerd uurrooster', function () {
    [$tenant, $admin] = readableAuditAdmin();

    event(new SchedulePublished(
        tenantId: $tenant->id,
        actorUserId: $admin->id,
        weekStart: '2026-12-14',
        workerIds: [1, 2, 3],
        count: 12,
    ));

    expect(AuditLog::query()->where('action', 'time.schedule.published')->count())->toBe(1);
});

it('toont wie het uurrooster publiceerde, met week, diensten en uitvoerders', function () {
    [$tenant, $admin] = readableAuditAdmin();

    AuditLog::create([
        'user_id' => $admin->id,
        'tenant_id' => $tenant->id,
        'action' => 'time.schedule.published',
        'payload' => ['week_start' => '2026-12-14', 'worker_ids' => [1, 2, 3], 'count' => 12, 'actor_user_id' => $admin->id],
        'created_at' => now(),
    ]);

    $this->actingAs($admin)
        ->get(route('activity.index'))
        ->assertOk()
        ->assertSee('Jan Peeters publiceerde het uurrooster', false)
        ->assertSee('Week van 14 dec. · 12 diensten · 3 uitvoerders', false);
});

it('toont bij één opgeslagen dag de uitvoerder en de datum', function () {
    [$tenant, $admin] = readableAuditAdmin();
    $worker = Worker::factory()->create(['tenant_id' => $tenant->id, 'first_name' => 'Iris', 'last_name' => 'Vandamme']);

    AuditLog::create([
        'user_id' => $admin->id,
        'tenant_id' => $tenant->id,
        'action' => 'time.schedule.saved',
        'payload' => ['week_start' => '2026-12-14', 'worker_ids' => [$worker->id], 'dates' => ['2026-12-14'], 'count' => 1, 'actor_user_id' => $admin->id],
        'created_at' => now(),
    ]);

    $this->actingAs($admin)
        ->get(route('activity.index'))
        ->assertOk()
        ->assertSee('Jan Peeters sloeg het uurrooster op', false)
        ->assertSee('Iris Vandamme · ma. 14 dec.', false);
});

it('toont de uitvoerder die zelf pushmeldingen aanzette, met het toestel', function () {
    [$tenant, $admin] = readableAuditAdmin();
    $worker = Worker::factory()->create(['tenant_id' => $tenant->id, 'first_name' => 'Lina', 'last_name' => 'Uren']);
    $device = WorkerDevice::factory()->create(['tenant_id' => $tenant->id, 'worker_id' => $worker->id]);

    AuditLog::create([
        'user_id' => null,
        'tenant_id' => $tenant->id,
        'action' => 'worker.push_subscribed',
        'model_type' => WorkerDevice::class,
        'model_id' => $device->id,
        'payload' => ['worker_id' => $worker->id, 'device_id' => $device->id],
        'created_at' => now(),
    ]);

    $this->actingAs($admin)
        ->get(route('activity.index'))
        ->assertOk()
        ->assertSee('Lina Uren zette pushmeldingen aan op de gsm', false)
        ->assertSee('Toestel #'.$device->id, false)
        ->assertDontSee('Verwijderde', false)
        ->assertDontSee('Systeemactie', false);
});

it('valt bij een verdwenen toestel terug op de uitvoerder uit de payload', function () {
    [$tenant, $admin] = readableAuditAdmin();
    $worker = Worker::factory()->create(['tenant_id' => $tenant->id, 'first_name' => 'Lina', 'last_name' => 'Uren']);

    AuditLog::create([
        'user_id' => null,
        'tenant_id' => $tenant->id,
        'action' => 'worker.push_subscribed',
        'model_type' => WorkerDevice::class,
        'model_id' => 999,
        'payload' => ['worker_id' => $worker->id, 'device_id' => 999],
        'created_at' => now(),
    ]);

    $this->actingAs($admin)
        ->get(route('activity.index'))
        ->assertOk()
        ->assertSee('Lina Uren zette pushmeldingen aan op de gsm', false)
        ->assertDontSee('Verwijderde', false);
});

it('noemt een onbekend type nooit verwijderd en toont altijd wie het deed', function () {
    [$tenant, $admin] = readableAuditAdmin();

    AuditLog::create([
        'user_id' => null,
        'tenant_id' => $tenant->id,
        'action' => 'sense_point.deleted',
        'model_type' => 'App\\Models\\SensePoint',
        'model_id' => 7,
        'payload' => [],
        'created_at' => now(),
    ]);

    $this->actingAs($admin)
        ->get(route('activity.index'))
        ->assertOk()
        ->assertSee('Sense verwijderd', false)
        ->assertSee('Automatisch (systeem)', false)
        ->assertDontSee('Verwijderde', false);
});

it('logt een herhaald push-abonnement met hetzelfde endpoint niet opnieuw', function () {
    $tenant = Tenant::factory()->create(['has_time_module' => true]);
    Tenancy::actAs($tenant->id);
    $team = InternalTeam::factory()->create(['tenant_id' => $tenant->id]);
    $worker = Worker::factory()->create(['tenant_id' => $tenant->id, 'internal_team_id' => $team->id, 'is_active' => true]);
    $device = WorkerDevice::factory()->create(['tenant_id' => $tenant->id, 'worker_id' => $worker->id]);
    $worker->forceFill(['clock_device_id' => $device->id])->save();

    $save = fn (string $endpoint) => app(SaveWorkerPushSubscriptionAction::class)
        ->handle($device->device_token, $endpoint, 'publickeyvalue', 'authtokenvalue', 'nl');

    $save('https://push.example.test/a');
    $save('https://push.example.test/a');
    $save('https://push.example.test/b');

    expect(AuditLog::query()->where('action', 'worker.push_subscribed')->count())->toBe(2);
});

it('ruimt alleen exacte dubbele auditregels op en laat er één staan', function () {
    [$tenant, $admin] = readableAuditAdmin();
    $row = [
        'user_id' => $admin->id,
        'tenant_id' => $tenant->id,
        'action' => 'time.schedule.saved',
        'payload' => ['week_start' => '2026-12-14', 'count' => 3],
        'created_at' => '2026-12-18 11:14:05',
    ];
    $first = AuditLog::create($row);
    AuditLog::create($row);
    AuditLog::create([...$row, 'created_at' => '2026-12-18 11:14:06']);
    AuditLog::create([...$row, 'payload' => ['week_start' => '2026-12-14', 'count' => 4]]);

    (require database_path('migrations/2026_12_18_110000_remove_duplicate_audit_logs.php'))->up();

    expect(AuditLog::query()->where('action', 'time.schedule.saved')->count())->toBe(3)
        ->and(AuditLog::query()->whereKey($first->id)->exists())->toBeTrue();
});
