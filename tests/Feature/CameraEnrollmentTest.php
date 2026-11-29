<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Models\Camera;
use App\Models\CameraEnrollmentTicket;
use App\Models\User;
use App\Support\Tenancy;
use Livewire\Livewire;

afterEach(fn () => Tenancy::forget());

/** Sleutelpaar zoals de camera het maakt: P-256, publieke sleutel als ongecomprimeerd punt. */
function cameraKeypair(): array
{
    $options = ['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1'];
    // PHP op Windows vindt openssl.cnf niet vanzelf; op Linux is dit niet nodig.
    $cnf = dirname(PHP_BINARY).'/extras/ssl/openssl.cnf';
    if (is_file($cnf)) {
        $options['config'] = $cnf;
    }
    $key = openssl_pkey_new($options);
    $ec = openssl_pkey_get_details($key)['ec'];
    $raw = "\x04".str_pad($ec['x'], 32, "\0", STR_PAD_LEFT).str_pad($ec['y'], 32, "\0", STR_PAD_LEFT);

    return ['private' => $key, 'public' => base64_encode($raw)];
}

function cameraSign(array $pair, string $message): string
{
    openssl_sign($message, $signature, $pair['private'], OPENSSL_ALGO_SHA256);

    return base64_encode($signature);
}

it('schrijft de camera in de doos in met een ticket van het gekoppelde scherm', function () {
    $tenant = displayTenant();
    Tenancy::actAs($tenant->id);
    $point = displayPoint($tenant);
    $token = linkDisplay($point);
    Tenancy::forget();
    $pair = cameraKeypair();

    $this->postJson(route('api.v1.time.clock-displays.camera-ticket'), ['public_key' => $pair['public']])
        ->assertUnauthorized();

    $issued = $this->postJson(route('api.v1.time.clock-displays.camera-ticket'), [
        'public_key' => $pair['public'],
    ], ['X-WinProx-Clock-Key' => $token])->assertOk()->json();

    expect($issued['ticket'])->toStartWith('wptkt_')
        ->and($issued['camera_id'])->toMatch('/^[0-9A-F]{4}-[0-9A-F]{4}$/');
    expect(CameraEnrollmentTicket::query()->withoutGlobalScopes()->sole()->ticket_hash)
        ->toBe(hash('sha256', $issued['ticket']));

    $enrolled = $this->postJson(route('api.v1.cameras.enroll'), [
        'ticket' => $issued['ticket'],
        'public_key' => $pair['public'],
        'signature' => cameraSign($pair, 'winprox-enroll:'.$issued['ticket']),
        'mac' => 'E0:72:A1:FB:4A:E4',
    ])->assertOk()->json('data');

    expect($enrolled['camera_key'])->toStartWith('wpcam_')
        ->and($enrolled['camera_id'])->toBe($issued['camera_id']);

    $camera = Camera::query()->withoutGlobalScopes()->where('clock_point_id', $point->id)->sole();
    expect($camera->isLinked())->toBeTrue()
        ->and((int) $camera->tenant_id)->toBe($tenant->id)
        ->and($camera->device_hint)->toBe('E072A1FB4AE4')
        ->and($camera->token_hash)->toBe(hash('sha256', $enrolled['camera_key']));

    // Een ticket werkt één keer.
    $this->postJson(route('api.v1.cameras.enroll'), [
        'ticket' => $issued['ticket'],
        'public_key' => $pair['public'],
        'signature' => cameraSign($pair, 'winprox-enroll:'.$issued['ticket']),
    ])->assertStatus(422)->assertJsonPath('error', 'ticket_invalid');

    $payload = AuditLog::query()->where('action', 'camera.enrolled')->sole()->payload;
    expect(json_encode($payload))->not->toContain('wpcam_')->not->toContain('wptkt_');

    $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id]);
    Livewire::actingAs($admin)
        ->test(\App\Livewire\Time\ClockDisplayPair::class, ['clockPoint' => $point->fresh()])
        ->assertSee($issued['camera_id'])
        ->assertSee('E0:72:A1:FB:4A:E4');
});

it('weigert een andere sleutel, een valse handtekening en een verlopen ticket', function () {
    $tenant = displayTenant();
    Tenancy::actAs($tenant->id);
    $point = displayPoint($tenant);
    $token = linkDisplay($point);
    Tenancy::forget();
    $pair = cameraKeypair();
    $other = cameraKeypair();

    $ticket = $this->postJson(route('api.v1.time.clock-displays.camera-ticket'), [
        'public_key' => $pair['public'],
    ], ['X-WinProx-Clock-Key' => $token])->json('ticket');

    // Het ticket hoort bij de sleutel die het scherm las.
    $this->postJson(route('api.v1.cameras.enroll'), [
        'ticket' => $ticket,
        'public_key' => $other['public'],
        'signature' => cameraSign($other, 'winprox-enroll:'.$ticket),
    ])->assertStatus(422)->assertJsonPath('error', 'signature_invalid');

    $this->postJson(route('api.v1.cameras.enroll'), [
        'ticket' => $ticket,
        'public_key' => $pair['public'],
        'signature' => cameraSign($other, 'winprox-enroll:'.$ticket),
    ])->assertStatus(422)->assertJsonPath('error', 'signature_invalid');

    expect(AuditLog::query()->where('action', 'camera.enroll_refused')->count())->toBe(2);

    $this->travel(11)->minutes();
    $this->postJson(route('api.v1.cameras.enroll'), [
        'ticket' => $ticket,
        'public_key' => $pair['public'],
        'signature' => cameraSign($pair, 'winprox-enroll:'.$ticket),
    ])->assertStatus(422)->assertJsonPath('error', 'ticket_invalid');

    expect(Camera::query()->withoutGlobalScopes()->where('clock_point_id', $point->id)->exists())->toBeFalse();
});

it('vervangt een gekoppelde camera met een andere sleutel niet zomaar', function () {
    $tenant = displayTenant();
    Tenancy::actAs($tenant->id);
    $point = displayPoint($tenant);
    $token = linkDisplay($point);
    Tenancy::forget();
    $first = cameraKeypair();

    $ticket = $this->postJson(route('api.v1.time.clock-displays.camera-ticket'), [
        'public_key' => $first['public'],
    ], ['X-WinProx-Clock-Key' => $token])->json('ticket');
    $this->postJson(route('api.v1.cameras.enroll'), [
        'ticket' => $ticket,
        'public_key' => $first['public'],
        'signature' => cameraSign($first, 'winprox-enroll:'.$ticket),
    ])->assertOk();

    $this->postJson(route('api.v1.time.clock-displays.camera-ticket'), [
        'public_key' => cameraKeypair()['public'],
    ], ['X-WinProx-Clock-Key' => $token])->assertStatus(409)->assertJsonPath('error', 'camera_present');

    // Dezelfde camera na een reset mag terug op hetzelfde clock point.
    $this->postJson(route('api.v1.time.clock-displays.camera-ticket'), [
        'public_key' => $first['public'],
    ], ['X-WinProx-Clock-Key' => $token])->assertOk();

    $this->postJson(route('api.v1.time.clock-displays.camera-ticket'), [
        'public_key' => base64_encode(str_repeat('x', 65)),
    ], ['X-WinProx-Clock-Key' => $token])->assertStatus(422)->assertJsonPath('error', 'camera_key_invalid');
});

it('laat een oude camera die alleen op MAC gekoppeld is overnemen', function () {
    $tenant = displayTenant();
    Tenancy::actAs($tenant->id);
    $point = displayPoint($tenant);
    $token = linkDisplay($point);
    // Zoals de oude firmware ze koppelde: sleutel uitgegeven, geen eigen sleutelpaar.
    $token_ = Camera::issueToken();
    $legacy = new Camera;
    $legacy->tenant_id = $tenant->id;
    $legacy->clock_point_id = $point->id;
    $legacy->device_hint = 'E072A1FB4AE4';
    $legacy->token_hash = $token_['hash'];
    $legacy->token_prefix = $token_['prefix'];
    $legacy->paired_at = now();
    $legacy->last_seen_at = now();
    $legacy->save();
    Tenancy::forget();
    $pair = cameraKeypair();

    // Zonder eigen sleutel blijft het scherm de camera aanbieden.
    expect($this->getJson(route('api.v1.time.clock-displays.ping'), ['X-WinProx-Clock-Key' => $token])
        ->json('camera_share'))->toBeTrue();

    $ticket = $this->postJson(route('api.v1.time.clock-displays.camera-ticket'), [
        'public_key' => $pair['public'],
    ], ['X-WinProx-Clock-Key' => $token])->assertOk()->json('ticket');

    $this->postJson(route('api.v1.cameras.enroll'), [
        'ticket' => $ticket,
        'public_key' => $pair['public'],
        'signature' => cameraSign($pair, 'winprox-enroll:'.$ticket),
    ])->assertOk();

    expect(Camera::query()->withoutGlobalScopes()->where('clock_point_id', $point->id)->count())->toBe(1);

    // Een stille camera met eigen sleutel heropent het delen niet vanzelf.
    $this->travel(10)->minutes();
    expect($this->getJson(route('api.v1.time.clock-displays.ping'), ['X-WinProx-Clock-Key' => $token])
        ->json('camera_share'))->toBeFalse();
});

it('telt het camera-ticket apart van de camerapolls op hetzelfde netwerk', function () {
    $tenant = displayTenant();
    Tenancy::actAs($tenant->id);
    $point = displayPoint($tenant);
    $token = linkDisplay($point);
    Tenancy::forget();

    for ($i = 0; $i < 12; $i++) {
        $this->getJson(route('api.v1.cameras.card.show', 'E072A1FB4AE4'));
    }

    $this->postJson(route('api.v1.time.clock-displays.camera-ticket'), [
        'public_key' => cameraKeypair()['public'],
    ], ['X-WinProx-Clock-Key' => $token])->assertOk();
});

it('toont in Toestellen of de camera gekoppeld en online is', function () {
    $tenant = displayTenant();
    Tenancy::actAs($tenant->id);
    $point = displayPoint($tenant);
    $token = linkDisplay($point);
    Tenancy::forget();
    $pair = cameraKeypair();
    $device = \App\Models\HardwareDevice::factory()->create([
        'type' => \App\Enums\HardwareDeviceType::Camera->value,
        'serial_number' => 'CAM-STATUS-1',
        'mac' => 'E072A1FB4AE4',
    ]);
    $superuser = User::factory()->superuser()->create();

    Livewire::actingAs($superuser)->test(\App\Livewire\Platform\Devices::class)
        ->assertSee(__('ops.devices.camera_status_not_linked'));

    $ticket = $this->postJson(route('api.v1.time.clock-displays.camera-ticket'), [
        'public_key' => $pair['public'],
    ], ['X-WinProx-Clock-Key' => $token])->json('ticket');
    $cameraId = $this->postJson(route('api.v1.cameras.enroll'), [
        'ticket' => $ticket,
        'public_key' => $pair['public'],
        'signature' => cameraSign($pair, 'winprox-enroll:'.$ticket),
        'mac' => 'E072A1FB4AE4',
    ])->json('data.camera_id');

    Livewire::actingAs($superuser)->test(\App\Livewire\Platform\Devices::class)
        ->assertSee(__('ops.devices.camera_status_linked'))
        ->assertSee($cameraId);

    $this->travel(5)->minutes();
    Livewire::actingAs($superuser)->test(\App\Livewire\Platform\Devices::class)
        ->assertSee(__('ops.devices.camera_status_offline'));
});

it('weigert een ticket uit de factory dat al gebruikt is', function () {
    $ticket = CameraEnrollmentTicket::factory()->create(['used_at' => now()]);
    expect($ticket->isOpen())->toBeFalse();
});
