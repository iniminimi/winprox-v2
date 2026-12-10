<?php

declare(strict_types=1);

use App\Actions\Ops\ArmHardwareBluetoothAction;
use App\Enums\HardwareDeviceType;
use App\Livewire\Platform\Devices;
use App\Models\AuditLog;
use App\Models\HardwareDevice;
use App\Models\User;
use App\Support\Tenancy;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

it('zet bluetooth een minuut aan voor het scherm, en via de action ook voor de camera', function () {
    $superuser = User::factory()->superuser()->create();
    $clock = HardwareDevice::factory()->create([
        'type' => HardwareDeviceType::ClockDisplay->value,
        'serial_number' => 'CLK-BLE-1',
        'mac' => 'AABBCCDDEEFF',
    ]);
    $camera = HardwareDevice::factory()->create([
        'type' => HardwareDeviceType::Camera->value,
        'serial_number' => 'CAM-BLE-1',
        'mac' => 'E072A1FB4AE4',
    ]);

    Livewire::actingAs($superuser)
        ->test(Devices::class)
        ->call('armBluetooth', $clock->id)
        ->assertSee(__('ops.devices.bluetooth_on'));

    // De knop staat alleen bij een prikklok; de camera gaat aan via "Opnieuw proberen".
    Livewire::actingAs($superuser)
        ->test(Devices::class)
        ->call('armBluetooth', $camera->id)
        ->assertForbidden();
    app(ArmHardwareBluetoothAction::class)->handle($camera, (int) $superuser->id);

    expect(AuditLog::query()->where('action', 'hardware_device.bluetooth_armed')->count())->toBe(2);
    expect(AuditLog::query()->where('action', 'hardware_device.bluetooth_armed')->first()->payload)
        ->not->toHaveKey('password');

    $this->getJson(route('api.v1.cameras.card.show', ['mac' => 'E072A1FB4AE4']))
        ->assertOk()
        ->assertJsonPath('data.bluetooth', true);

    $tenant = displayTenant();
    Tenancy::actAs($tenant->id);
    $point = displayPoint($tenant);
    $token = linkDisplay($point);
    Tenancy::forget();

    $this->getJson('/api/v1/time/clock-displays/ping', [
        'X-WinProx-Clock-Key' => $token,
        'X-WinProx-Mac' => 'AA:BB:CC:DD:EE:FF',
    ])->assertOk()->assertJsonPath('bluetooth', true);

    $clock->ble_until = now()->subMinute();
    $clock->save();

    $this->getJson('/api/v1/time/clock-displays/ping', [
        'X-WinProx-Clock-Key' => $token,
        'X-WinProx-Mac' => 'AABBCCDDEEFF',
    ])->assertOk()->assertJsonPath('bluetooth', false);

    $admin = User::factory()->admin()->create();
    $this->actingAs($admin)->get(route('platform.devices'))->assertForbidden();

    $sensor = HardwareDevice::factory()->create([
        'type' => HardwareDeviceType::Sensor->value,
        'serial_number' => 'SEN-BLE-1',
        'mac' => '001122334455',
    ]);
    Livewire::actingAs($superuser)
        ->test(Devices::class)
        ->call('armBluetooth', $sensor->id)
        ->assertForbidden();

    expect(fn () => app(ArmHardwareBluetoothAction::class)->handle($sensor, (int) $superuser->id))
        ->toThrow(ValidationException::class);
});
