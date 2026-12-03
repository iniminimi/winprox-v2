<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Models\Camera;
use App\Models\CameraEnrollmentTicket;
use App\Models\User;
use App\Support\Tenancy;
use Livewire\Livewire;

afterEach(fn () => Tenancy::forget());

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
        ->assertSee(__('time.clock_displays.linked.camera_title'))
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
        ->assertSee(__('ops.devices.camera_status_never_seen'));

    // De camera zit op wifi en vraagt op haar MAC naar opdrachten, maar heeft nog geen sleutel.
    $this->getJson(route('api.v1.cameras.card.show', 'E072A1FB4AE4'))->assertOk();
    Livewire::actingAs($superuser)->test(\App\Livewire\Platform\CameraWifiStatus::class, ['deviceId' => $device->id])
        ->assertSee(__('ops.devices.camera_status_waiting'))
        ->assertSee(now()->timezone(config('app.timezone'))->format('d/m/Y H:i'));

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
        ->assertSee($cameraId)
        ->assertSee($point->name);

    $this->travel(5)->minutes();
    Livewire::actingAs($superuser)->test(\App\Livewire\Platform\Devices::class)
        ->assertSee(__('ops.devices.camera_status_offline'));
});

it('geeft per camera de wifi-status met laatste contact', function () {
    $action = app(\App\Actions\Ops\ResolveCameraStatusesAction::class);
    $never = \App\Models\HardwareDevice::factory()->create([
        'type' => \App\Enums\HardwareDeviceType::Camera->value,
        'mac' => 'E072A1FB4AE1',
    ]);
    $onWifi = \App\Models\HardwareDevice::factory()->create([
        'type' => \App\Enums\HardwareDeviceType::Camera->value,
        'mac' => 'E072A1FB4AE2',
        'last_seen_at' => now()->subSeconds(20),
    ]);
    $silent = \App\Models\HardwareDevice::factory()->create([
        'type' => \App\Enums\HardwareDeviceType::Camera->value,
        'mac' => 'E072A1FB4AE3',
        'last_seen_at' => now()->subHour(),
    ]);
    $clock = \App\Models\HardwareDevice::factory()->create([
        'type' => \App\Enums\HardwareDeviceType::ClockDisplay->value,
        'last_seen_at' => now(),
    ]);

    $statuses = $action->handle([$never, $onWifi, $silent, $clock]);

    expect($statuses)->toHaveCount(3)
        ->and($statuses[$never->id]['status'])->toBe(\App\Enums\CameraLinkStatus::NeverSeen)
        ->and($statuses[$never->id]['last_seen'])->toBeNull()
        ->and($statuses[$onWifi->id]['status'])->toBe(\App\Enums\CameraLinkStatus::Waiting)
        ->and($statuses[$silent->id]['status'])->toBe(\App\Enums\CameraLinkStatus::Offline)
        ->and($statuses[$silent->id]['last_seen']->equalTo($silent->last_seen_at))->toBeTrue();
});

it('weigert een ticket uit de factory dat al gebruikt is', function () {
    $ticket = CameraEnrollmentTicket::factory()->create(['used_at' => now()]);
    expect($ticket->isOpen())->toBeFalse();
});

it('vervangt de camera vanaf het clock point: camera los, scherm blijft, scherm deelt opnieuw', function () {
    $tenant = displayTenant();
    $tenant->update(['employees_may_manage_screens' => true]);
    Tenancy::actAs($tenant->id);
    $point = displayPoint($tenant);
    $token = linkDisplay($point);
    $issued = Camera::issueToken();
    $camera = new Camera;
    $camera->tenant_id = $tenant->id;
    $camera->clock_point_id = $point->id;
    $camera->device_hint = 'E072A1FB4AE4';
    $camera->token_hash = $issued['hash'];
    $camera->token_prefix = $issued['prefix'];
    $camera->key_fingerprint = str_repeat('a', 64);
    $camera->paired_at = now();
    $camera->last_seen_at = now();
    $camera->save();
    Tenancy::forget();

    // Een camera met eigen sleutel: het scherm deelt niet.
    expect($this->getJson(route('api.v1.time.clock-displays.ping'), ['X-WinProx-Clock-Key' => $token])
        ->json('camera_share'))->toBeFalse();

    // Een medewerker mag het scherm beheren, maar de camera niet vervangen.
    Tenancy::actAs($tenant->id);
    $employee = User::factory()->employee()->create(['tenant_id' => $tenant->id]);
    Livewire::actingAs($employee)
        ->test(\App\Livewire\Time\ClockDisplayPair::class, ['clockPoint' => $point->fresh()])
        ->assertDontSee(__('time.clock_displays.linked.replace_camera'))
        ->call('replaceCamera')
        ->assertForbidden();
    expect($camera->fresh()->isLinked())->toBeTrue();

    // Een tenantbeheerder ziet alleen de status en dat een technieker vervangt; 403 bij een poging.
    $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id]);
    Livewire::actingAs($admin)
        ->test(\App\Livewire\Time\ClockDisplayPair::class, ['clockPoint' => $point->fresh()])
        ->assertDontSee(__('time.clock_displays.linked.replace_camera'))
        ->assertSee(__('time.clock_displays.linked.last_seen'))
        ->assertSee(__('time.clock_displays.linked.replace_by_technician'))
        ->call('replaceCamera')
        ->assertForbidden();
    expect($camera->fresh()->isLinked())->toBeTrue();

    // De technieker (superuser in de context van de tenant) vervangt de camera.
    $technician = User::factory()->superuser()->create();
    \App\Support\Platform\SupportTenantContext::start($tenant->id);
    $this->actingAs($technician)
        ->get(route('time.clock-displays.pair', $point))
        ->assertOk()
        ->assertSee(__('time.clock_displays.linked.replace_camera'));
    \App\Support\Platform\SupportTenantContext::stop();
    Tenancy::actAs($tenant->id);
    Livewire::actingAs($technician)
        ->test(\App\Livewire\Time\ClockDisplayPair::class, ['clockPoint' => $point->fresh()])
        ->assertSee(__('time.clock_displays.linked.replace_camera'))
        ->assertDontSee(__('time.clock_displays.linked.replace_by_technician'))
        ->set('confirmReplaceCamera', true)
        ->assertSee(__('time.clock_displays.replace_camera_modal.title'))
        ->assertSee(__('time.clock_displays.replace_camera_modal.step_status'))
        ->call('replaceCamera')
        ->assertSet('confirmReplaceCamera', false)
        ->assertSee(__('time.clock_displays.linked.camera_waiting'));

    expect($camera->fresh()->isLinked())->toBeFalse()
        ->and($point->fresh()->hasLinkedDisplay())->toBeTrue()
        ->and(AuditLog::query()->where('action', 'camera.unlinked')->where('model_id', $camera->id)->exists())->toBeTrue();

    // De beheerder ziet intussen dat de doos op een nieuwe camera wacht.
    Livewire::actingAs($admin)
        ->test(\App\Livewire\Time\ClockDisplayPair::class, ['clockPoint' => $point->fresh()])
        ->assertSee(__('time.clock_displays.linked.camera_waiting'));
    Tenancy::forget();

    // Het scherm geeft de nieuwe camera weer wifi en een ticket.
    expect($this->getJson(route('api.v1.time.clock-displays.ping'), ['X-WinProx-Clock-Key' => $token])
        ->assertOk()->json('camera_share'))->toBeTrue();

    // De nieuwe camera schrijft zich in: de pagina toont haar met "laatst gezien".
    $pair = cameraKeypair();
    $ticket = $this->postJson(route('api.v1.time.clock-displays.camera-ticket'), [
        'public_key' => $pair['public'],
    ], ['X-WinProx-Clock-Key' => $token])->assertOk()->json('ticket');
    $this->postJson(route('api.v1.cameras.enroll'), [
        'ticket' => $ticket,
        'public_key' => $pair['public'],
        'signature' => cameraSign($pair, 'winprox-enroll:'.$ticket),
        'mac' => 'E0:72:A1:FB:4A:E5',
    ])->assertOk();

    Tenancy::actAs($tenant->id);
    expect($camera->fresh()->isLinked())->toBeTrue();
    Livewire::actingAs($admin)
        ->test(\App\Livewire\Time\ClockDisplayPair::class, ['clockPoint' => $point->fresh()])
        ->assertDontSee(__('time.clock_displays.linked.camera_waiting'))
        ->assertSeeHtml(e(__('time.clock_displays.linked.last_seen')).': <strong>'.e(now()->diffForHumans()).'</strong>');
});
