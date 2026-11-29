<?php

declare(strict_types=1);

use App\Enums\HardwareDeviceType;
use App\Livewire\Platform\Devices;
use App\Models\AuditLog;
use App\Models\CameraCardFile;
use App\Models\HardwareDevice;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

it('laat een superuser de kaart van een camera opvragen', function () {
    Storage::fake('local');
    $superuser = User::factory()->superuser()->create();
    $admin = User::factory()->admin()->create();
    $camera = HardwareDevice::factory()->create([
        'type' => HardwareDeviceType::Camera->value,
        'serial_number' => 'CAM-CARD-1',
        'mac' => 'E072A1FB4AE4',
    ]);
    $clock = HardwareDevice::factory()->create([
        'serial_number' => 'CLK-CARD-1',
        'mac' => 'AABBCCDDEEFF',
    ]);

    $this->actingAs($admin)->get(route('platform.devices'))->assertForbidden();

    Livewire::actingAs($superuser)
        ->test(Devices::class)
        ->assertSee('wire:click="openCameraCard('.$camera->id.')"', false)
        ->assertDontSee('wire:click="openCameraCard('.$clock->id.')"', false)
        ->call('openCameraCard', $clock->id)
        ->assertForbidden();

    Livewire::actingAs($superuser)
        ->test(Devices::class)
        ->call('openCameraCard', $camera->id)
        ->call('pullCameraCard')
        ->assertHasNoErrors();

    $camera->refresh();
    expect($camera->card_pull)->toBe('files');

    $audit = AuditLog::query()->where('action', 'hardware_device.camera_card_requested')->first();
    expect($audit)->not->toBeNull()
        ->and($audit->tenant_id)->toBeNull()
        ->and($audit->payload['mac'])->toBe('E072A1FB4AE4');

    $this->getJson(route('api.v1.cameras.card.show', ['mac' => 'E072A1FB4AE4']))
        ->assertOk()
        ->assertJsonPath('data.pull', 'files');

    $this->postJson(route('api.v1.cameras.card.list', ['mac' => 'E072A1FB4AE4']), [
        'files' => [
            ['name' => 'p0002.jpg', 'bytes' => 4],
            ['name' => 'p0001.jpg', 'bytes' => 4],
        ],
    ])->assertOk()->assertJsonPath('data.next', 'p0001.jpg');

    $this->call('POST', route('api.v1.cameras.card.file', ['mac' => 'E072A1FB4AE4']), [], [], [], [
        'CONTENT_TYPE' => 'application/octet-stream',
        'HTTP_ACCEPT' => 'application/json',
        'HTTP_X-WinProx-File' => 'p0001.jpg',
    ], "\xFF\xD8\xFF\xD9")
        ->assertOk()
        ->assertJsonPath('data.next', 'p0002.jpg');

    $this->call('POST', route('api.v1.cameras.card.file', ['mac' => 'E072A1FB4AE4']), [], [], [], [
        'CONTENT_TYPE' => 'application/octet-stream',
        'HTTP_ACCEPT' => 'application/json',
        'HTTP_X-WinProx-File' => 'p0002.jpg',
    ], "\xFF\xD8\xFF\xD9")
        ->assertOk()
        ->assertJsonPath('data.next', null);

    $camera->refresh();
    expect($camera->card_pull)->toBeNull();

    $stored = CameraCardFile::query()->where('hardware_device_id', $camera->id)->orderBy('name')->get();
    expect($stored)->toHaveCount(2)
        ->and($stored[0]->path)->toBe('camera-cards/'.$camera->id.'/p0001.jpg');
    Storage::disk('local')->assertExists('camera-cards/'.$camera->id.'/p0001.jpg');

    $this->actingAs($superuser)
        ->get(route('platform.camera-card.show', $stored[0]))
        ->assertOk();

    $this->actingAs($admin)
        ->get(route('platform.camera-card.show', $stored[0]))
        ->assertForbidden();
});

it('weigert de kaart zonder mac en zonder open vraag', function () {
    $superuser = User::factory()->superuser()->create();
    $camera = HardwareDevice::factory()->create([
        'type' => HardwareDeviceType::Camera->value,
        'serial_number' => 'CAM-CARD-2',
    ]);

    Livewire::actingAs($superuser)
        ->test(Devices::class)
        ->call('openCameraCard', $camera->id)
        ->call('pullCameraCard')
        ->assertHasErrors(['cameraCard']);

    $camera->mac = 'E072A1FB4AE4';
    $camera->save();

    $this->getJson(route('api.v1.cameras.card.show', ['mac' => 'E072A1FB4AE4']))
        ->assertOk()
        ->assertJsonPath('data.pull', 'idle');

    $this->postJson(route('api.v1.cameras.card.list', ['mac' => 'E072A1FB4AE4']), [
        'files' => [],
    ])->assertStatus(422);

    $this->getJson(route('api.v1.cameras.card.show', ['mac' => '001122334455']))
        ->assertNotFound();
});

it('stuurt een testfoto over wifi naar de superuser', function () {
    Storage::fake('local');
    $superuser = User::factory()->superuser()->create();
    $camera = HardwareDevice::factory()->create([
        'type' => HardwareDeviceType::Camera->value,
        'serial_number' => 'CAM-CARD-3',
        'mac' => 'E072A1FB4AE4',
    ]);

    Livewire::actingAs($superuser)
        ->test(Devices::class)
        ->call('openCameraTest', $camera->id)
        ->call('requestCameraTest', 'snap')
        ->assertHasNoErrors();

    $camera->refresh();
    expect($camera->card_pull)->toBe('snap');

    $this->getJson(route('api.v1.cameras.card.show', ['mac' => 'E072A1FB4AE4']))
        ->assertOk()
        ->assertJsonPath('data.pull', 'snap');

    $this->call('POST', route('api.v1.cameras.card.file', ['mac' => 'E072A1FB4AE4']), [], [], [], [
        'CONTENT_TYPE' => 'application/octet-stream',
        'HTTP_ACCEPT' => 'application/json',
        'HTTP_X-WinProx-File' => 's0001.jpg',
    ], "\xFF\xD8\xFF\xD9")
        ->assertOk()
        ->assertJsonPath('data.next', null);

    $camera->refresh();
    expect($camera->card_pull)->toBeNull();
    Storage::disk('local')->assertExists('camera-cards/'.$camera->id.'/s0001.jpg');

    $camera->card_pull = 'snap';
    $camera->save();
    $this->postJson(route('api.v1.cameras.card.fail', ['mac' => 'E072A1FB4AE4']))
        ->assertOk();
    $camera->refresh();
    expect($camera->card_pull)->toBe('fail-snap');

    $this->getJson(route('api.v1.cameras.card.show', ['mac' => 'E072A1FB4AE4']))
        ->assertOk()
        ->assertJsonPath('data.pull', 'idle');
});

it('vraagt de kaart op nadat de camera de foto heeft gezet', function () {
    $camera = HardwareDevice::factory()->create([
        'type' => HardwareDeviceType::Camera->value,
        'serial_number' => 'CAM-CARD-4',
        'mac' => 'E072A1FB4AE4',
        'card_pull' => 'snap',
    ]);

    $this->postJson(route('api.v1.cameras.card.saved', ['mac' => 'E072A1FB4AE4']), [
        'name' => 'p0001.jpg',
    ])->assertOk()->assertJsonPath('data.pull', 'files');

    $camera->refresh();
    expect($camera->card_pull)->toBe('files');

    $this->postJson(route('api.v1.cameras.card.list', ['mac' => 'E072A1FB4AE4']), [
        'files' => [],
    ])->assertOk()->assertJsonPath('data.next', 'p0001.jpg');

    $camera->refresh();
    expect($camera->card_pull)->toBe('files');

    Storage::fake('local');
    $this->call('POST', route('api.v1.cameras.card.file', ['mac' => 'E072A1FB4AE4']), [], [], [], [
        'CONTENT_TYPE' => 'application/octet-stream',
        'HTTP_ACCEPT' => 'application/json',
        'HTTP_X-WinProx-File' => 'p0001.jpg',
    ], "\xFF\xD8\xFF\xD9")
        ->assertOk()
        ->assertJsonPath('data.next', null);

    $camera->refresh();
    expect($camera->card_pull)->toBeNull();
    Storage::disk('local')->assertExists('camera-cards/'.$camera->id.'/p0001.jpg');

    $camera->card_pull = null;
    $camera->save();

    $this->postJson(route('api.v1.cameras.card.saved', ['mac' => 'E072A1FB4AE4']), [
        'name' => 'p0001.jpg',
    ])->assertStatus(422);
});
