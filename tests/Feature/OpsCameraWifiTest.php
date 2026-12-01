<?php

declare(strict_types=1);

use App\Enums\HardwareDeviceType;
use App\Livewire\Platform\Devices;
use App\Models\AuditLog;
use App\Models\HardwareDevice;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

it('zet het wifinetwerk op de camera in bewerk', function () {
    $superuser = User::factory()->superuser()->create();
    $admin = User::factory()->admin()->create();
    $camera = HardwareDevice::factory()->create([
        'type' => HardwareDeviceType::Camera->value,
        'serial_number' => 'CAM-WIFI-1',
    ]);
    $clock = HardwareDevice::factory()->create([
        'serial_number' => 'CLK-WIFI-1',
    ]);

    $this->actingAs($admin)->get(route('platform.devices'))->assertForbidden();

    Livewire::actingAs($superuser)
        ->test(Devices::class)
        ->call('openEdit', $clock->id)
        ->assertDontSee('data-wp-camera-wifi', false)
        ->call('saveWifi')
        ->assertForbidden();

    Livewire::actingAs($superuser)
        ->test(Devices::class)
        ->call('openEdit', $camera->id)
        // Wifi via USB was voor de oude losse camera; de camera in de doos krijgt wifi van het scherm.
        ->assertDontSee('data-wp-camera-wifi', false)
        ->assertDontSee('wire:click="requestEditCameraSnap"', false)
        ->set('wifiSsid', 'Kantoor')
        ->set('wifiPassword', 'geheim-wachtwoord')
        ->call('saveWifi')
        ->assertHasNoErrors()
        ->assertSet('wifiPassword', '');

    $camera->refresh();
    expect($camera->wifi_ssid)->toBe('Kantoor')
        ->and($camera->wifi_password)->toBe('geheim-wachtwoord');

    $stored = DB::table('hardware_devices')->where('id', $camera->id)->value('wifi_password');
    expect($stored)->not->toContain('geheim-wachtwoord');

    $audit = AuditLog::query()->where('action', 'hardware_device.camera_wifi_updated')->first();
    expect($audit)->not->toBeNull()
        ->and($audit->tenant_id)->toBeNull()
        ->and(json_encode($audit->payload))->not->toContain('geheim-wachtwoord')
        ->and($audit->payload['ssid'])->toBe('Kantoor');
});

it('toont de cameratest naast bewerken alleen bij een camera', function () {
    $superuser = User::factory()->superuser()->create();
    $admin = User::factory()->admin()->create();
    $camera = HardwareDevice::factory()->create([
        'type' => HardwareDeviceType::Camera->value,
        'serial_number' => 'CAM-TEST-1',
        'model' => 'XIAO ESP32-S3 Sense',
    ]);
    $clock = HardwareDevice::factory()->create([
        'serial_number' => 'CLK-TEST-1',
    ]);

    $this->actingAs($admin)->get(route('platform.devices'))->assertForbidden();

    Livewire::actingAs($superuser)
        ->test(Devices::class)
        ->assertSee('wire:click="openCameraTest('.$camera->id.')"', false)
        ->assertDontSee('wire:click="openCameraTest('.$clock->id.')"', false)
        ->assertSee(__('ops.devices.camera_test'), false)
        ->assertDontSee('wire:click="requestCameraTest(\'arm\')"', false)
        ->assertDontSee(__('ops.devices.camera_arm'), false)
        ->call('openCameraTest', $camera->id)
        ->assertSet('cameraTestId', $camera->id)
        ->assertSee('wire:click="requestCameraTest(\'arm\')"', false)
        // Geen kaart meer in de camera: geen knop voor een foto op de kaart.
        ->assertDontSee('wire:click="requestCameraTest(\'snap\')"', false)
        ->assertSee(__('ops.devices.camera_arm'), false)
        ->assertSee(__('ops.devices.camera_test_title', ['device' => 'CAM-TEST-1 · XIAO ESP32-S3 Sense']), false)
        ->call('closeCameraTest')
        ->assertSet('cameraTestId', null)
        ->call('openCameraTest', $clock->id)
        ->assertForbidden();
});
