<?php

declare(strict_types=1);

use App\Actions\Time\ConfirmClockDisplayClaimAction;
use App\Actions\Time\IssueClockDisplayPairingCodeAction;
use App\Actions\Time\SetWorkerClockPinAction;
use App\Actions\Time\SubmitClockDisplayClaimAction;
use App\Enums\WorkShiftStatus;
use App\Models\AuditLog;
use App\Models\ClockPoint;
use App\Models\Location;
use App\Models\Tenant;
use App\Models\Worker;
use App\Models\WorkShift;
use App\Support\Tenancy;
use Illuminate\Support\Carbon;

afterEach(function () {
    Tenancy::forget();
    Carbon::setTestNow();
});

function pinTenant(): Tenant
{
    return Tenant::factory()->create(['has_time_module' => true]);
}

/**
 * Koppelt een scherm aan een Clock Point en geeft [point, device_token].
 *
 * @return array{0: ClockPoint, 1: string}
 */
function pairedPinPoint(Tenant $tenant, ?int $locationId = null): array
{
    $point = ClockPoint::factory()->create([
        'tenant_id' => $tenant->id,
        'location_id' => $locationId,
    ]);

    $code = app(IssueClockDisplayPairingCodeAction::class)->handle($point, $tenant->id, null);
    $claim = app(SubmitClockDisplayClaimAction::class)->handle($code, 'esp32-aabbcc', null);
    app(ConfirmClockDisplayClaimAction::class)->handle($claim, $tenant->id, null);

    return [$point->fresh(), $claim->fresh()->issued_token];
}

function pinWorker(Tenant $tenant, ?Location $location = null, string $pin = '1234'): Worker
{
    $worker = Worker::factory()->create(['tenant_id' => $tenant->id]);
    if ($location !== null) {
        $worker->forceFill(['clocks_all_locations' => false])->save();
        $worker->locations()->sync([$location->id]);
    }
    app(SetWorkerClockPinAction::class)->handle($worker, $pin, $tenant->id);

    return $worker->fresh();
}

it('vereist een device-token voor de workerlijst en pin-klok', function () {
    $this->getJson('/api/v1/time/clock-displays/workers')->assertUnauthorized();
    $this->postJson('/api/v1/time/clock-displays/pin-clock', [
        'worker_id' => 1,
        'pin' => '1234',
    ])->assertUnauthorized();
});

it('lijst enkel actieve workers op de locatie van het Clock Point, met has_pin', function () {
    $tenant = pinTenant();
    Tenancy::actAs($tenant->id);
    $location = Location::factory()->create(['tenant_id' => $tenant->id]);
    $otherLocation = Location::factory()->create(['tenant_id' => $tenant->id]);
    [$point, $token] = pairedPinPoint($tenant, $location->id);

    $inge = pinWorker($tenant, $location);
    $inge->forceFill(['photo_path' => 'worker-photos/inge.jpg'])->save();
    pinWorker($tenant, $location, '5678');
    // Geen PIN → wél in de trie (scherm laat PIN instellen), gemarkeerd.
    $noPin = Worker::factory()->create(['tenant_id' => $tenant->id]);
    // Andere locatie → buiten scope.
    pinWorker($tenant, $otherLocation);
    // Inactief → buiten scope.
    $inactive = pinWorker($tenant, $location, '9999');
    $inactive->forceFill(['is_active' => false])->save();
    // Geen locatie gekoppeld → mag overal klokken → wél in de lijst.
    $everywhere = pinWorker($tenant, null, '4321');
    Tenancy::forget();

    $response = $this->getJson('/api/v1/time/clock-displays/workers', [
        'X-WinProx-Clock-Key' => $token,
    ])->assertOk()->json('workers');

    $ids = array_column($response, 'id');
    expect($ids)->toContain($inge->id)
        ->toContain($noPin->id)
        ->toContain($everywhere->id)
        ->toHaveCount(4)
        ->and($response[0])->toHaveKeys(['id', 'first_name', 'last_name', 'has_pin', 'photo_url', 'presence', 'can_break'])
        ->and($response[0])->not->toHaveKey('clock_pin_hash')
        ->not->toHaveKey('photo_path');
    expect(collect($response)->firstWhere('id', $noPin->id)['has_pin'])->toBeFalse();
    expect(collect($response)->firstWhere('id', $inge->id)['has_pin'])->toBeTrue();
    expect(collect($response)->firstWhere('id', $inge->id)['photo_url'])->toContain('inge.jpg');
    expect(collect($response)->firstWhere('id', $noPin->id)['photo_url'])->toBeNull();
    expect(collect($response)->firstWhere('id', $inge->id)['presence'])->toBe('out');
    expect(collect($response)->firstWhere('id', $inge->id)['can_break'])->toBeFalse();
});

it('klokt in en uit met een correcte PIN en auditeert de prik', function () {
    $tenant = pinTenant();
    Tenancy::actAs($tenant->id);
    [$point, $token] = pairedPinPoint($tenant);
    $worker = pinWorker($tenant);
    Tenancy::forget();

    $headers = ['X-WinProx-Clock-Key' => $token];
    $payload = ['worker_id' => $worker->id, 'pin' => '1234'];

    $this->postJson('/api/v1/time/clock-displays/pin-clock', $payload, $headers)
        ->assertOk()
        ->assertJsonPath('result', 'in')
        ->assertJsonPath('worker', $worker->displayName());

    expect(WorkShift::where('worker_id', $worker->id)
        ->where('status', WorkShiftStatus::Open)->exists())->toBeTrue();

    $this->postJson('/api/v1/time/clock-displays/pin-clock', $payload, $headers)
        ->assertOk()
        ->assertJsonPath('result', 'out');

    expect(WorkShift::where('worker_id', $worker->id)
        ->where('status', WorkShiftStatus::Closed)->exists())->toBeTrue();
    expect(AuditLog::where('action', 'worker.clock_display_punched')->count())->toBe(2);
    expect(WorkShift::where('worker_id', $worker->id)->sole()->clock_in_source->value)
        ->toBe('clock_display_pin');
});

it('weigert een foute PIN en lockt de worker na 2 pogingen voor 1 minuut', function () {
    $tenant = pinTenant();
    Tenancy::actAs($tenant->id);
    [$point, $token] = pairedPinPoint($tenant);
    $worker = pinWorker($tenant);
    $other = pinWorker($tenant, null, '9876');
    Tenancy::forget();

    $headers = ['X-WinProx-Clock-Key' => $token];

    $this->postJson('/api/v1/time/clock-displays/pin-clock', [
        'worker_id' => $worker->id,
        'pin' => '0000',
    ], $headers)->assertUnauthorized()->assertJsonPath('error', 'invalid_pin');

    $this->postJson('/api/v1/time/clock-displays/pin-clock', [
        'worker_id' => $worker->id,
        'pin' => '0000',
    ], $headers)->assertStatus(429)
        ->assertJsonPath('error', 'worker_locked')
        ->assertJsonPath('retry_after', fn ($v) => $v > 0 && $v <= 60);

    // Ook de juiste PIN is geblokkeerd zolang de lockout loopt.
    $this->postJson('/api/v1/time/clock-displays/pin-clock', [
        'worker_id' => $worker->id,
        'pin' => '1234',
    ], $headers)->assertStatus(429);

    // De lockout is per worker: een collega klokt gewoon door.
    $this->postJson('/api/v1/time/clock-displays/pin-clock', [
        'worker_id' => $other->id,
        'pin' => '9876',
    ], $headers)->assertOk()->assertJsonPath('result', 'in');

    expect(AuditLog::where('action', 'worker.clock_display_pin_failed')->count())->toBe(2);
    expect(AuditLog::where('action', 'worker.clock_display_pin_blocked_attempt')->exists())->toBeTrue();

    // Na de lockout-minuut werkt de juiste PIN weer (array-cache eert
    // Carbon::setTestNow via InteractsWithTime).
    Carbon::setTestNow(now()->addSeconds(61));

    $this->postJson('/api/v1/time/clock-displays/pin-clock', [
        'worker_id' => $worker->id,
        'pin' => '1234',
    ], $headers)->assertOk()->assertJsonPath('result', 'in');
});

it('verbergt workers buiten scope als not_found', function () {
    $tenant = pinTenant();
    $otherTenant = pinTenant();
    Tenancy::actAs($tenant->id);
    $location = Location::factory()->create(['tenant_id' => $tenant->id]);
    $otherLocation = Location::factory()->create(['tenant_id' => $tenant->id]);
    [$point, $token] = pairedPinPoint($tenant, $location->id);

    $otherLocationWorker = pinWorker($tenant, $otherLocation);
    Tenancy::forget();
    Tenancy::actAs($otherTenant->id);
    $foreignWorker = pinWorker($otherTenant);
    Tenancy::forget();

    $headers = ['X-WinProx-Clock-Key' => $token];

    $this->postJson('/api/v1/time/clock-displays/pin-clock', [
        'worker_id' => $otherLocationWorker->id,
        'pin' => '1234',
    ], $headers)->assertNotFound()->assertJsonPath('error', 'worker_not_found');

    $this->postJson('/api/v1/time/clock-displays/pin-clock', [
        'worker_id' => $foreignWorker->id,
        'pin' => '1234',
    ], $headers)->assertNotFound();

    $this->postJson('/api/v1/time/clock-displays/pin-clock', [
        'worker_id' => 999999,
        'pin' => '1234',
    ], $headers)->assertNotFound();
});

it('laat een worker zonder PIN zijn code zetten op het scherm en prikt meteen', function () {
    $tenant = pinTenant();
    Tenancy::actAs($tenant->id);
    [$point, $token] = pairedPinPoint($tenant);
    $worker = Worker::factory()->create(['tenant_id' => $tenant->id]);
    Tenancy::forget();

    $headers = ['X-WinProx-Clock-Key' => $token];

    // Bevestiging moet overeenkomen.
    $this->postJson('/api/v1/time/clock-displays/pin-setup', [
        'worker_id' => $worker->id,
        'pin' => '1357',
        'pin_confirm' => '9999',
    ], $headers)->assertUnprocessable();
    expect($worker->fresh()->hasClockPin())->toBeFalse();

    $this->postJson('/api/v1/time/clock-displays/pin-setup', [
        'worker_id' => $worker->id,
        'pin' => '1357',
        'pin_confirm' => '1357',
    ], $headers)->assertOk()->assertJsonPath('result', 'in');

    expect($worker->fresh()->hasClockPin())->toBeTrue();
    expect(WorkShift::where('worker_id', $worker->id)
        ->where('status', WorkShiftStatus::Open)->exists())->toBeTrue();
    expect(AuditLog::where('action', 'worker.clock_display_pin_set')->exists())->toBeTrue();

    // Bestaande PIN kan niet overschreven worden via het scherm.
    $this->postJson('/api/v1/time/clock-displays/pin-setup', [
        'worker_id' => $worker->id,
        'pin' => '0000',
        'pin_confirm' => '0000',
    ], $headers)->assertConflict()->assertJsonPath('error', 'pin_already_set');

    // En de nieuwe PIN werkt op de gewone pin-klok.
    $this->postJson('/api/v1/time/clock-displays/pin-clock', [
        'worker_id' => $worker->id,
        'pin' => '1357',
    ], $headers)->assertOk()->assertJsonPath('result', 'out');
});

it('verbergt pin-setup voor workers buiten scope', function () {
    $tenant = pinTenant();
    Tenancy::actAs($tenant->id);
    $location = Location::factory()->create(['tenant_id' => $tenant->id]);
    $otherLocation = Location::factory()->create(['tenant_id' => $tenant->id]);
    [$point, $token] = pairedPinPoint($tenant, $location->id);
    $worker = Worker::factory()->create(['tenant_id' => $tenant->id]);
    $worker->forceFill(['clocks_all_locations' => false])->save();
    $worker->locations()->sync([$otherLocation->id]);
    Tenancy::forget();

    $this->postJson('/api/v1/time/clock-displays/pin-setup', [
        'worker_id' => $worker->id,
        'pin' => '1357',
        'pin_confirm' => '1357',
    ], ['X-WinProx-Clock-Key' => $token])
        ->assertNotFound()->assertJsonPath('error', 'worker_not_found');
});

it('valideert het PIN-formaat', function () {
    $tenant = pinTenant();
    Tenancy::actAs($tenant->id);
    [$point, $token] = pairedPinPoint($tenant);
    $worker = pinWorker($tenant);
    Tenancy::forget();

    $this->postJson('/api/v1/time/clock-displays/pin-clock', [
        'worker_id' => $worker->id,
        'pin' => 'abcd',
    ], ['X-WinProx-Clock-Key' => $token])->assertUnprocessable();
});

it('start en stopt een pauze via pin-clock action en toont presence op workers', function () {
    $tenant = pinTenant();
    Tenancy::actAs($tenant->id);
    [$point, $token] = pairedPinPoint($tenant);
    $worker = pinWorker($tenant);
    Tenancy::forget();

    $headers = ['X-WinProx-Clock-Key' => $token];

    $this->postJson('/api/v1/time/clock-displays/pin-clock', [
        'worker_id' => $worker->id,
        'pin' => '1234',
        'action' => 'in',
    ], $headers)->assertOk()->assertJsonPath('result', 'in');

    $listed = $this->getJson('/api/v1/time/clock-displays/workers', $headers)
        ->assertOk()
        ->json('workers');
    $row = collect($listed)->firstWhere('id', $worker->id);
    expect($row['presence'])->toBe('in')->and($row['can_break'])->toBeTrue();

    $this->postJson('/api/v1/time/clock-displays/pin-clock', [
        'worker_id' => $worker->id,
        'pin' => '1234',
        'action' => 'break_start',
    ], $headers)->assertOk()->assertJsonPath('result', 'break_start');

    $listed = $this->getJson('/api/v1/time/clock-displays/workers', $headers)->json('workers');
    $row = collect($listed)->firstWhere('id', $worker->id);
    expect($row['presence'])->toBe('break')->and($row['can_break'])->toBeFalse();

    $this->postJson('/api/v1/time/clock-displays/pin-clock', [
        'worker_id' => $worker->id,
        'pin' => '1234',
        'action' => 'break_end',
    ], $headers)->assertOk()->assertJsonPath('result', 'break_end');

    // Eén pauze per dienst: tweede start weigeren.
    $this->postJson('/api/v1/time/clock-displays/pin-clock', [
        'worker_id' => $worker->id,
        'pin' => '1234',
        'action' => 'break_start',
    ], $headers)->assertStatus(409)->assertJsonPath('error', 'break_already_taken');

    $listed = $this->getJson('/api/v1/time/clock-displays/workers', $headers)->json('workers');
    $row = collect($listed)->firstWhere('id', $worker->id);
    expect($row['presence'])->toBe('in')->and($row['can_break'])->toBeFalse();

    $this->postJson('/api/v1/time/clock-displays/pin-clock', [
        'worker_id' => $worker->id,
        'pin' => '1234',
        'action' => 'out',
    ], $headers)->assertOk()->assertJsonPath('result', 'out');

    expect(AuditLog::where('action', 'worker.clock_display_punched')
        ->where('payload->direction', 'break_start')->exists())->toBeTrue();
    expect(AuditLog::where('action', 'worker.clock_display_punched')
        ->where('payload->direction', 'break_end')->exists())->toBeTrue();
});

it('wijzigt een bestaande code na de huidige code, zonder te prikken', function () {
    $tenant = pinTenant();
    Tenancy::actAs($tenant->id);
    [$point, $token] = pairedPinPoint($tenant);
    $worker = pinWorker($tenant, null, '1234');
    Tenancy::forget();

    $headers = ['X-WinProx-Clock-Key' => $token];

    $this->postJson('/api/v1/time/clock-displays/pin-change', [
        'worker_id' => $worker->id,
        'current_pin' => '0000',
        'new_pin' => '5678',
    ], $headers)->assertStatus(401)->assertJsonPath('error', 'invalid_pin');

    expect(WorkShift::where('worker_id', $worker->id)->exists())->toBeFalse();

    $this->postJson('/api/v1/time/clock-displays/pin-change', [
        'worker_id' => $worker->id,
        'current_pin' => '1234',
        'new_pin' => '5678',
    ], $headers)->assertOk()->assertJsonPath('result', 'changed');

    expect(WorkShift::where('worker_id', $worker->id)->exists())->toBeFalse();

    $this->postJson('/api/v1/time/clock-displays/pin-clock', [
        'worker_id' => $worker->id,
        'pin' => '1234',
    ], $headers)->assertStatus(401);

    $this->postJson('/api/v1/time/clock-displays/pin-clock', [
        'worker_id' => $worker->id,
        'pin' => '5678',
    ], $headers)->assertOk()->assertJsonPath('result', 'in');
});
