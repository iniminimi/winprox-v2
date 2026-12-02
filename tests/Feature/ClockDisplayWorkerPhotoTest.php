<?php

declare(strict_types=1);

use App\Actions\Time\ConfirmClockDisplayClaimAction;
use App\Actions\Time\IssueClockDisplayPairingCodeAction;
use App\Actions\Time\SetWorkerClockPinAction;
use App\Actions\Time\SubmitClockDisplayClaimAction;
use App\Models\ClockPoint;
use App\Models\Location;
use App\Models\Tenant;
use App\Models\Worker;
use App\Support\Tenancy;
use Illuminate\Support\Facades\Storage;

afterEach(function () {
    Tenancy::forget();
});

/** Minimale geldige JPEG-kop + wat bytes. */
function photoJpegBytes(string $tail = 'x'): string
{
    return "\xFF\xD8\xFF\xE0".str_repeat($tail, 64)."\xFF\xD9";
}

/**
 * @return array{0: ClockPoint, 1: string}
 */
function photoPairedPoint(Tenant $tenant, ?int $locationId = null): array
{
    $point = ClockPoint::factory()->create([
        'tenant_id' => $tenant->id,
        'location_id' => $locationId,
    ]);

    $code = app(IssueClockDisplayPairingCodeAction::class)->handle($point, $tenant->id, null);
    $claim = app(SubmitClockDisplayClaimAction::class)->handle($code, 'esp32-ddeeff', null);
    app(ConfirmClockDisplayClaimAction::class)->handle($claim, $tenant->id, null);

    return [$point->fresh(), $claim->fresh()->issued_token];
}

function photoWorker(Tenant $tenant, ?Location $location = null, ?string $photoPath = null): Worker
{
    $worker = Worker::factory()->create(['tenant_id' => $tenant->id]);
    if ($location !== null) {
        $worker->forceFill(['clocks_all_locations' => false])->save();
        $worker->locations()->sync([$location->id]);
    }
    if ($photoPath !== null) {
        Storage::disk('public')->put($photoPath, photoJpegBytes());
        $worker->forceFill(['photo_path' => $photoPath])->save();
    }

    return $worker->fresh();
}

beforeEach(function () {
    Storage::fake('public');
});

it('geeft de werkerfoto als jpeg aan het gekoppelde klokscherm', function () {
    $tenant = Tenant::factory()->create(['has_time_module' => true]);
    Tenancy::actAs($tenant->id);
    $location = Location::factory()->create(['tenant_id' => $tenant->id]);
    [, $token] = photoPairedPoint($tenant, $location->id);
    $worker = photoWorker($tenant, $location, 'worker-photos/a1.jpg');
    Tenancy::forget();

    $response = $this->get("/api/v1/time/clock-displays/workers/{$worker->id}/photo", [
        'X-WinProx-Clock-Key' => $token,
    ]);

    $response->assertOk()
        ->assertHeader('Content-Type', 'image/jpeg')
        ->assertHeader('Content-Length', (string) strlen(photoJpegBytes()));
    expect($response->getContent())->toBe(photoJpegBytes())
        ->and($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and($response->headers->get('Cache-Control'))->toContain('private')
        ->and($response->headers->has('Location'))->toBeFalse();
});

it('geeft 404 voor een worker van een andere tenant', function () {
    $tenant = Tenant::factory()->create(['has_time_module' => true]);
    $other = Tenant::factory()->create(['has_time_module' => true]);
    Tenancy::actAs($tenant->id);
    [, $token] = photoPairedPoint($tenant);
    Tenancy::forget();
    Tenancy::actAs($other->id);
    $foreign = photoWorker($other, null, 'worker-photos/foreign.jpg');
    Tenancy::forget();

    $this->get("/api/v1/time/clock-displays/workers/{$foreign->id}/photo", [
        'X-WinProx-Clock-Key' => $token,
    ])->assertNotFound();
});

it('geeft 404 voor een worker buiten de locatie van het klokpunt', function () {
    $tenant = Tenant::factory()->create(['has_time_module' => true]);
    Tenancy::actAs($tenant->id);
    $location = Location::factory()->create(['tenant_id' => $tenant->id]);
    $otherLocation = Location::factory()->create(['tenant_id' => $tenant->id]);
    [, $token] = photoPairedPoint($tenant, $location->id);
    $elsewhere = photoWorker($tenant, $otherLocation, 'worker-photos/elders.jpg');
    $inactive = photoWorker($tenant, $location, 'worker-photos/inactief.jpg');
    $inactive->forceFill(['is_active' => false])->save();
    Tenancy::forget();

    foreach ([$elsewhere, $inactive] as $worker) {
        $this->get("/api/v1/time/clock-displays/workers/{$worker->id}/photo", [
            'X-WinProx-Clock-Key' => $token,
        ])->assertNotFound();
    }
});

it('geeft 404 zonder foto of met een niet-jpeg bestand', function () {
    $tenant = Tenant::factory()->create(['has_time_module' => true]);
    Tenancy::actAs($tenant->id);
    [, $token] = photoPairedPoint($tenant);
    $noPhoto = photoWorker($tenant);
    $png = photoWorker($tenant);
    Storage::disk('public')->put('worker-photos/p.png', "\x89PNG\r\n\x1a\n");
    $png->forceFill(['photo_path' => 'worker-photos/p.png'])->save();
    $missing = photoWorker($tenant);
    $missing->forceFill(['photo_path' => 'worker-photos/weg.jpg'])->save();
    Tenancy::forget();

    foreach ([$noPhoto, $png, $missing] as $worker) {
        $this->get("/api/v1/time/clock-displays/workers/{$worker->id}/photo", [
            'X-WinProx-Clock-Key' => $token,
        ])->assertNotFound();
    }
});

it('vereist een geldige klok-sleutel voor de foto', function () {
    $tenant = Tenant::factory()->create(['has_time_module' => true]);
    Tenancy::actAs($tenant->id);
    $worker = photoWorker($tenant, null, 'worker-photos/b.jpg');
    Tenancy::forget();

    $url = "/api/v1/time/clock-displays/workers/{$worker->id}/photo";
    $this->getJson($url)->assertUnauthorized();
    $this->getJson($url, ['X-WinProx-Clock-Key' => 'wpclk_ongeldig'])->assertUnauthorized();
});

it('zet photo_rev in de workerlijst en wijzigt die bij een nieuwe foto', function () {
    $tenant = Tenant::factory()->create(['has_time_module' => true]);
    Tenancy::actAs($tenant->id);
    [, $token] = photoPairedPoint($tenant);
    $worker = photoWorker($tenant, null, 'worker-photos/eerste.jpg');
    $noPhoto = photoWorker($tenant);
    Tenancy::forget();

    $headers = ['X-WinProx-Clock-Key' => $token];
    $list = fn () => collect($this->getJson('/api/v1/time/clock-displays/workers', $headers)
        ->assertOk()->json('workers'));

    $first = $list()->firstWhere('id', $worker->id)['photo_rev'];
    expect($first)->toBeString()->toMatch('/^[0-9a-f]{8}$/')
        ->and($list()->firstWhere('id', $noPhoto->id)['photo_rev'])->toBeNull()
        ->and($list()->firstWhere('id', $worker->id))->toHaveKey('photo_url');

    $worker->forceFill(['photo_path' => 'worker-photos/tweede.jpg'])->save();

    expect($list()->firstWhere('id', $worker->id)['photo_rev'])->toBeString()->not->toBe($first);
});

it('geeft worker_id terug na pin-clock en pin-setup', function () {
    $tenant = Tenant::factory()->create(['has_time_module' => true]);
    Tenancy::actAs($tenant->id);
    [, $token] = photoPairedPoint($tenant);
    $withPin = photoWorker($tenant);
    app(SetWorkerClockPinAction::class)->handle($withPin, '1234', $tenant->id);
    $withoutPin = photoWorker($tenant);
    Tenancy::forget();

    $headers = ['X-WinProx-Clock-Key' => $token];

    $this->postJson('/api/v1/time/clock-displays/pin-clock', [
        'worker_id' => $withPin->id,
        'pin' => '1234',
    ], $headers)->assertOk()->assertJsonPath('worker_id', $withPin->id);

    $this->postJson('/api/v1/time/clock-displays/pin-setup', [
        'worker_id' => $withoutPin->id,
        'pin' => '4826',
        'pin_confirm' => '4826',
    ], $headers)->assertOk()->assertJsonPath('worker_id', $withoutPin->id);
});
