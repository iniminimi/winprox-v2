<?php

declare(strict_types=1);

use App\Actions\Ops\AssignBoxCameraToScreenAction;
use App\Actions\Ops\ResolveCameraStatusesAction;
use App\Enums\CameraLinkStatus;
use App\Enums\HardwareDeviceType;
use App\Livewire\Platform\CameraWifiStatus;
use App\Livewire\Platform\Devices;
use App\Models\AuditLog;
use App\Models\Camera;
use App\Models\ClockPoint;
use App\Models\HardwareDevice;
use App\Models\User;
use App\Support\Tenancy;
use Livewire\Livewire;

afterEach(fn () => Tenancy::forget());

/** Clock Point met gekoppeld scherm (MAC 68EE8F519094) en een oude, ingeschreven camera. */
function assignSetup(): array
{
    $tenant = displayTenant();
    Tenancy::actAs($tenant->id);
    $point = displayPoint($tenant);
    $token = linkDisplay($point);
    Tenancy::forget();
    ClockPoint::query()->withoutGlobalScopes()->whereKey($point->id)
        ->update(['display_device_hint' => '68:ee:8f:51:90:94']);

    // Oude camera ingeschreven via ticket van het scherm.
    $old = cameraKeypair();
    $ticket = test()->postJson(route('api.v1.time.clock-displays.camera-ticket'), ['public_key' => $old['public']], ['X-WinProx-Clock-Key' => $token])->json('ticket');
    test()->postJson(route('api.v1.cameras.enroll'), [
        'ticket' => $ticket,
        'public_key' => $old['public'],
        'signature' => cameraSign($old, 'winprox-enroll:'.$ticket),
        'mac' => 'E0:72:A1:FB:4A:E4',
    ])->assertOk();

    $screen = HardwareDevice::factory()->create([
        'type' => HardwareDeviceType::ClockDisplay->value,
        'serial_number' => 'SCR-ASSIGN',
        'mac' => '68EE8F519094',
    ]);
    $camera = HardwareDevice::factory()->create([
        'type' => HardwareDeviceType::Camera->value,
        'serial_number' => 'CAM-NEW',
        'mac' => '68EE8F4F5748',
    ]);

    return compact('tenant', 'point', 'token', 'screen', 'camera');
}

it('koppelt in Toestellen een nieuwe camera aan een scherm en vervangt de oude', function () {
    ['point' => $point, 'token' => $token, 'screen' => $screen, 'camera' => $camera] = assignSetup();
    $superuser = User::factory()->superuser()->create();

    $this->getJson('/api/v1/time/clock-displays/ping', ['X-WinProx-Clock-Key' => $token])
        ->assertOk()->assertJsonPath('camera_share', false);

    Livewire::actingAs($superuser)
        ->test(Devices::class)
        ->call('openAssignCamera', $camera->id)
        ->assertSee(__('ops.devices.assign_to_screen'))
        ->assertSee(__('ops.devices.assign_fixed_camera', ['camera' => 'CAM-NEW']))
        ->assertSee($point->name.' · '.$point->tenant->name.' · SCR-ASSIGN')
        ->set('assignScreenId', (string) $screen->id)
        ->assertSee(__('ops.devices.assign_current', ['camera' => 'E0:72:A1:FB:4A:E4']))
        ->call('saveAssign')
        ->assertHasNoErrors()
        ->assertSet('assignFrom', '');

    $row = Camera::query()->withoutGlobalScopes()->where('clock_point_id', $point->id)->sole();
    expect($row->isLinked())->toBeFalse()
        ->and($row->expected_mac)->toBe('68EE8F4F5748');
    expect(AuditLog::query()->where('action', 'camera.unlinked')->count())->toBe(1);
    expect(AuditLog::query()->where('action', 'hardware_device.camera_assigned')->sole()->payload)
        ->toMatchArray(['camera_mac' => '68EE8F4F5748', 'replaced_mac' => 'E072A1FB4AE4']);

    // Scherm: camera delen + Bluetooth aan.
    $this->getJson('/api/v1/time/clock-displays/ping', ['X-WinProx-Clock-Key' => $token, 'X-WinProx-Mac' => '68EE8F519094'])
        ->assertOk()
        ->assertJsonPath('camera_share', true)
        ->assertJsonPath('bluetooth', true);

    $status = app(ResolveCameraStatusesAction::class)->handle([$camera])[$camera->id];
    expect($status['status'])->toBe(CameraLinkStatus::Expected)
        ->and($status['place'])->toBe($point->name);

    // Een andere camera (de oude, dichtbij) krijgt wel een ticket, maar mag zich niet inschrijven.
    $stranger = cameraKeypair();
    $ticket = $this->postJson(route('api.v1.time.clock-displays.camera-ticket'), ['public_key' => $stranger['public']], ['X-WinProx-Clock-Key' => $token])
        ->assertOk()->json('ticket');
    $this->postJson(route('api.v1.cameras.enroll'), [
        'ticket' => $ticket,
        'public_key' => $stranger['public'],
        'signature' => cameraSign($stranger, 'winprox-enroll:'.$ticket),
        'mac' => 'AA:BB:CC:DD:EE:01',
    ])->assertStatus(422)->assertJsonPath('error', 'camera_not_expected');

    // De klaargezette camera wel.
    $new = cameraKeypair();
    $ticket = $this->postJson(route('api.v1.time.clock-displays.camera-ticket'), ['public_key' => $new['public']], ['X-WinProx-Clock-Key' => $token])
        ->assertOk()->json('ticket');
    $this->postJson(route('api.v1.cameras.enroll'), [
        'ticket' => $ticket,
        'public_key' => $new['public'],
        'signature' => cameraSign($new, 'winprox-enroll:'.$ticket),
        'mac' => '68EE8F4F5748',
    ])->assertOk();

    $row->refresh();
    expect($row->isLinked())->toBeTrue()
        ->and($row->device_hint)->toBe('68EE8F4F5748')
        ->and($row->expected_mac)->toBeNull();

    Livewire::actingAs($superuser)
        ->test(CameraWifiStatus::class, ['deviceId' => $camera->id])
        ->assertSee(__('ops.devices.camera_status_linked'))
        ->assertSee($point->name);
    Livewire::actingAs($superuser)
        ->test(Devices::class)
        ->assertSee(__('ops.devices.screen_camera_linked', ['mac' => '68:EE:8F:4F:57:48']));
});

it('vervangt vanaf de rij van het scherm de camera', function () {
    ['point' => $point, 'screen' => $screen, 'camera' => $camera] = assignSetup();
    $superuser = User::factory()->superuser()->create();

    Livewire::actingAs($superuser)
        ->test(Devices::class)
        ->assertSee(__('ops.devices.assign_replace_camera'))
        ->call('openAssignCamera', $screen->id)
        ->assertSet('assignFrom', 'screen')
        ->assertSee('E0:72:A1:FB:4A:E4')
        ->set('assignCameraId', (string) $camera->id)
        ->call('saveAssign')
        ->assertHasNoErrors()
        ->assertSee(__('ops.devices.screen_camera_expected', ['mac' => '68:EE:8F:4F:57:48']));

    expect(Camera::query()->withoutGlobalScopes()->where('clock_point_id', $point->id)->sole()->expected_mac)
        ->toBe('68EE8F4F5748');
});

it('weigert een scherm zonder plek, geen camera en een gewone gebruiker', function () {
    ['screen' => $screen, 'camera' => $camera] = assignSetup();
    $superuser = User::factory()->superuser()->create();
    $loose = HardwareDevice::factory()->create([
        'type' => HardwareDeviceType::ClockDisplay->value,
        'serial_number' => 'SCR-LOOSE',
        'mac' => '68EE8F000001',
    ]);
    $oldCamera = HardwareDevice::factory()->create([
        'type' => HardwareDeviceType::Camera->value,
        'serial_number' => 'CAM-OLD',
        'mac' => 'E072A1FB4AE4',
    ]);

    $assign = app(AssignBoxCameraToScreenAction::class);
    expect(fn () => $assign->handle($camera, $loose, $superuser->id))->toThrow(InvalidArgumentException::class, 'assign_screen_unlinked');
    expect(fn () => $assign->handle($screen, $screen, $superuser->id))->toThrow(InvalidArgumentException::class, 'assign_not_camera');

    $admin = User::factory()->admin()->create();
    expect($admin->can('assignCamera', $camera))->toBeFalse();
});

it('dezelfde camera opnieuw aan haar scherm koppelen laat ze opnieuw inschrijven', function () {
    ['screen' => $screen] = assignSetup();
    $superuser = User::factory()->superuser()->create();
    $same = HardwareDevice::factory()->create([
        'type' => HardwareDeviceType::Camera->value,
        'serial_number' => 'CAM-SAME',
        'mac' => 'E072A1FB4AE4',
    ]);

    $result = app(AssignBoxCameraToScreenAction::class)->handle($same, $screen, $superuser->id);

    expect($result['replaced_mac'])->toBe('E072A1FB4AE4');
    $row = Camera::query()->withoutGlobalScopes()->where('expected_mac', 'E072A1FB4AE4')->first();
    expect($row)->not->toBeNull()
        ->and($row->isLinked())->toBeFalse();
});

it('ontkoppelt een camera van een prikklok zodat dezelfde camera aan een andere kan', function () {
    $tenant = displayTenant();
    Tenancy::actAs($tenant->id);
    $pointA = displayPoint($tenant);
    $tokenA = linkDisplay($pointA);
    Tenancy::forget();
    ClockPoint::query()->withoutGlobalScopes()->whereKey($pointA->id)
        ->update(['display_device_hint' => '68:ee:8f:51:90:94']);

    $key = cameraKeypair();
    $ticket = $this->postJson(route('api.v1.time.clock-displays.camera-ticket'), [
        'public_key' => $key['public'],
    ], ['X-WinProx-Clock-Key' => $tokenA])->assertOk()->json('ticket');
    $this->postJson(route('api.v1.cameras.enroll'), [
        'ticket' => $ticket,
        'public_key' => $key['public'],
        'signature' => cameraSign($key, 'winprox-enroll:'.$ticket),
        'mac' => 'E0:72:A1:FB:4A:E4',
    ])->assertOk();

    $camera = HardwareDevice::factory()->create([
        'type' => HardwareDeviceType::Camera->value,
        'serial_number' => 'CAM-MOVE',
        'mac' => 'E072A1FB4AE4',
    ]);
    $pointB = displayPoint($tenant);
    Tenancy::actAs($tenant->id);
    $tokenB = linkDisplay($pointB);
    Tenancy::forget();
    ClockPoint::query()->withoutGlobalScopes()->whereKey($pointB->id)
        ->update(['display_device_hint' => '68:ee:8f:51:90:95']);

    $superuser = User::factory()->superuser()->create();
    $admin = User::factory()->admin()->create();

    Livewire::actingAs($admin)
        ->test(Devices::class)
        ->assertForbidden();

    Livewire::actingAs($superuser)
        ->test(Devices::class)
        ->assertSee(__('ops.devices.unlink_camera'))
        ->call('openUnlinkCamera', $camera->id)
        ->assertSee(__('ops.devices.unlink_camera_body'))
        ->call('unlinkCamera')
        ->assertSet('unlinkDeviceId', null);

    $rowA = Camera::query()->withoutGlobalScopes()->where('clock_point_id', $pointA->id)->sole();
    expect($rowA->isLinked())->toBeFalse()
        ->and($rowA->key_fingerprint)->toBeNull()
        ->and($rowA->clock_point_id)->toBe($pointA->id);

    $ticket = $this->postJson(route('api.v1.time.clock-displays.camera-ticket'), [
        'public_key' => $key['public'],
    ], ['X-WinProx-Clock-Key' => $tokenB])->assertOk()->json('ticket');
    $this->postJson(route('api.v1.cameras.enroll'), [
        'ticket' => $ticket,
        'public_key' => $key['public'],
        'signature' => cameraSign($key, 'winprox-enroll:'.$ticket),
        'mac' => 'E0:72:A1:FB:4A:E4',
    ])->assertOk();

    expect(Camera::query()->withoutGlobalScopes()->where('clock_point_id', $pointB->id)->sole()->isLinked())->toBeTrue();
});

it('neemt bij koppelen aan een ander scherm de camera van het vorige scherm mee', function () {
    $tenant = displayTenant();
    Tenancy::actAs($tenant->id);
    $pointA = displayPoint($tenant);
    $tokenA = linkDisplay($pointA);
    Tenancy::forget();
    ClockPoint::query()->withoutGlobalScopes()->whereKey($pointA->id)
        ->update(['display_device_hint' => '68:ee:8f:51:90:94']);

    $key = cameraKeypair();
    $ticket = $this->postJson(route('api.v1.time.clock-displays.camera-ticket'), [
        'public_key' => $key['public'],
    ], ['X-WinProx-Clock-Key' => $tokenA])->assertOk()->json('ticket');
    $this->postJson(route('api.v1.cameras.enroll'), [
        'ticket' => $ticket,
        'public_key' => $key['public'],
        'signature' => cameraSign($key, 'winprox-enroll:'.$ticket),
        'mac' => 'E0:72:A1:FB:4A:E4',
    ])->assertOk();

    HardwareDevice::factory()->create([
        'type' => HardwareDeviceType::ClockDisplay->value,
        'serial_number' => 'SCR-A',
        'mac' => '68EE8F519094',
    ]);
    $camera = HardwareDevice::factory()->create([
        'type' => HardwareDeviceType::Camera->value,
        'serial_number' => 'CAM-MOVE',
        'mac' => 'E072A1FB4AE4',
    ]);
    $pointB = displayPoint($tenant);
    Tenancy::actAs($tenant->id);
    $tokenB = linkDisplay($pointB);
    Tenancy::forget();
    ClockPoint::query()->withoutGlobalScopes()->whereKey($pointB->id)
        ->update(['display_device_hint' => '68:ee:8f:51:90:95']);
    $screenB = HardwareDevice::factory()->create([
        'type' => HardwareDeviceType::ClockDisplay->value,
        'serial_number' => 'SCR-B',
        'mac' => '68EE8F519095',
    ]);

    $superuser = User::factory()->superuser()->create();
    app(AssignBoxCameraToScreenAction::class)->handle($camera, $screenB, $superuser->id);

    expect(Camera::query()->withoutGlobalScopes()->where('clock_point_id', $pointA->id)->sole()->key_fingerprint)->toBeNull();
    expect(Camera::query()->withoutGlobalScopes()->where('clock_point_id', $pointB->id)->sole()->expected_mac)->toBe('E072A1FB4AE4');

    $ticket = $this->postJson(route('api.v1.time.clock-displays.camera-ticket'), [
        'public_key' => $key['public'],
    ], ['X-WinProx-Clock-Key' => $tokenB])->assertOk()->json('ticket');
    $this->postJson(route('api.v1.cameras.enroll'), [
        'ticket' => $ticket,
        'public_key' => $key['public'],
        'signature' => cameraSign($key, 'winprox-enroll:'.$ticket),
        'mac' => 'E0:72:A1:FB:4A:E4',
    ])->assertOk();
});

it('probeert bij een camera die wacht opnieuw: bluetooth op scherm en camera', function () {
    ['screen' => $screen, 'camera' => $camera] = assignSetup();
    $superuser = User::factory()->superuser()->create();

    $page = Livewire::actingAs($superuser)->test(Devices::class);
    $page->assertDontSee(__('ops.devices.retry_enroll'));

    app(AssignBoxCameraToScreenAction::class)->handle($camera, $screen, (int) $superuser->id);
    $screen->forceFill(['ble_until' => null])->save();

    Livewire::actingAs($superuser)
        ->test(Devices::class)
        ->assertSee(__('ops.devices.retry_enroll'))
        ->call('retryCameraEnroll', $camera->id)
        ->assertSee(__('ops.devices.retry_done', ['screen' => 'SCR-ASSIGN']));

    expect($screen->fresh()->ble_until?->isFuture())->toBeTrue()
        ->and($camera->fresh()->ble_until?->isFuture())->toBeTrue();
    expect(Camera::query()->withoutGlobalScopes()->where('expected_mac', '68EE8F4F5748')->count())->toBe(1);

    // Bij het scherm is er geen "Opnieuw proberen".
    Livewire::actingAs($superuser)
        ->test(Devices::class)
        ->call('retryCameraEnroll', $screen->id)
        ->assertForbidden();
});

it('weigert opnieuw proberen bij een camera die niet wacht', function () {
    ['camera' => $camera] = assignSetup();
    $superuser = User::factory()->superuser()->create();

    Livewire::actingAs($superuser)
        ->test(Devices::class)
        ->call('retryCameraEnroll', $camera->id)
        ->assertSee(__('ops.devices.retry_not_expected'));

    expect($camera->fresh()->ble_until)->toBeNull();
});
