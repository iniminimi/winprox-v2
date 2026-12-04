<?php

declare(strict_types=1);

use App\Enums\HardwareDeviceType;
use App\Livewire\Platform\Devices;
use App\Models\HardwareDevice;
use App\Models\User;
use App\Support\Tenancy;
use Livewire\Livewire;

function healthPingToken(): string
{
    $tenant = displayTenant();
    Tenancy::actAs($tenant->id);
    $point = displayPoint($tenant);
    $token = linkDisplay($point);
    Tenancy::forget();

    return $token;
}

it('bewaart firmwareversie en geheugen uit de ping bij het toestel', function () {
    $clock = HardwareDevice::factory()->create([
        'type' => HardwareDeviceType::ClockDisplay->value,
        'serial_number' => 'CLK-HEALTH-1',
        'mac' => 'AABBCCDDEE01',
    ]);
    $token = healthPingToken();

    $this->getJson('/api/v1/time/clock-displays/ping', [
        'X-WinProx-Clock-Key' => $token,
        'X-WinProx-Mac' => 'AA:BB:CC:DD:EE:01',
        'X-WinProx-Firmware' => 'be7d8e6',
        'X-WinProx-Heap-Free' => '63408',
        'X-WinProx-Heap-Max' => '53236',
    ])->assertOk();

    $clock->refresh();
    expect($clock->firmware_version)->toBe('be7d8e6')
        ->and($clock->heap_free)->toBe(63408)
        ->and($clock->heap_max_alloc)->toBe(53236)
        ->and($clock->last_ping_at)->not->toBeNull()
        ->and($clock->lowMemory())->toBeFalse()
        ->and($clock->pingStale())->toBeFalse();
});

it('oude firmware zonder versie of geheugen: alleen het tijdstip, rommel wordt genegeerd', function () {
    $clock = HardwareDevice::factory()->create([
        'type' => HardwareDeviceType::ClockDisplay->value,
        'serial_number' => 'CLK-HEALTH-2',
        'mac' => 'AABBCCDDEE02',
    ]);
    $token = healthPingToken();

    $this->getJson('/api/v1/time/clock-displays/ping', [
        'X-WinProx-Clock-Key' => $token,
        'X-WinProx-Mac' => 'AABBCCDDEE02',
        'X-WinProx-Firmware' => '<script>',
        'X-WinProx-Heap-Max' => '-5',
    ])->assertOk();

    $clock->refresh();
    expect($clock->last_ping_at)->not->toBeNull()
        ->and($clock->firmware_version)->toBeNull()
        ->and($clock->heap_free)->toBeNull()
        ->and($clock->heap_max_alloc)->toBeNull();
});

it('een camera met dezelfde MAC krijgt geen schermping', function () {
    $camera = HardwareDevice::factory()->create([
        'type' => HardwareDeviceType::Camera->value,
        'serial_number' => 'CAM-HEALTH-1',
        'mac' => 'AABBCCDDEE03',
    ]);
    $token = healthPingToken();

    $this->getJson('/api/v1/time/clock-displays/ping', [
        'X-WinProx-Clock-Key' => $token,
        'X-WinProx-Mac' => 'AABBCCDDEE03',
        'X-WinProx-Firmware' => 'abc1234',
    ])->assertOk();

    expect($camera->refresh()->last_ping_at)->toBeNull();
});

it('Toestellen toont versie en geheugen, en waarschuwt bij weinig geheugen of geen ping', function () {
    $superuser = User::factory()->superuser()->create();
    HardwareDevice::factory()->create([
        'type' => HardwareDeviceType::ClockDisplay->value,
        'serial_number' => 'CLK-HEALTH-OK',
        'mac' => 'AABBCCDDEE04',
        'last_ping_at' => now()->subMinute(),
        'firmware_version' => 'be7d8e6',
        'heap_free' => 63408,
        'heap_max_alloc' => 53236,
    ]);
    $low = HardwareDevice::factory()->create([
        'type' => HardwareDeviceType::ClockDisplay->value,
        'serial_number' => 'CLK-HEALTH-LOW',
        'mac' => 'AABBCCDDEE05',
        'last_ping_at' => now()->subMinutes(12),
        'firmware_version' => '8108110',
        'heap_free' => 30000,
        'heap_max_alloc' => 18000,
    ]);

    expect($low->lowMemory())->toBeTrue()->and($low->pingStale())->toBeTrue();

    Livewire::actingAs($superuser)
        ->test(Devices::class)
        ->assertSee(__('ops.devices.firmware', ['version' => 'be7d8e6']))
        ->assertSee(__('ops.devices.memory', ['free' => 63, 'block' => 53]))
        ->assertSee(__('ops.devices.memory_low', ['block' => 18, 'min' => 25]))
        ->assertSee(__('ops.devices.ping_stale', ['minutes' => 5, 'ago' => $low->last_ping_at->diffForHumans()]));
});

it('de ping blijft 200 als het bewaren van de telemetrie faalt', function () {
    HardwareDevice::factory()->create([
        'type' => HardwareDeviceType::ClockDisplay->value,
        'serial_number' => 'CLK-HEALTH-FAIL',
        'mac' => 'AABBCCDDEE06',
    ]);
    $token = healthPingToken();
    app()->bind(\App\Actions\Ops\RecordHardwareDevicePingAction::class, function () {
        throw new RuntimeException("SQLSTATE[42S22]: Unknown column 'last_ping_at'");
    });

    $this->getJson('/api/v1/time/clock-displays/ping', [
        'X-WinProx-Clock-Key' => $token,
        'X-WinProx-Mac' => 'AABBCCDDEE06',
        'X-WinProx-Firmware' => 'be7d8e6',
    ])->assertOk()->assertJsonStructure(['state', 'bluetooth', 'camera_share']);
});

it('zonder de nieuwe kolommen doet de telemetrie niets en faalt niet', function () {
    \App\Actions\Ops\RecordHardwareDevicePingAction::forgetColumnCheck();
    Illuminate\Support\Facades\Schema::shouldReceive('hasColumns')->andReturn(false);

    expect(app(\App\Actions\Ops\RecordHardwareDevicePingAction::class)->handle('AABBCCDDEE07', 'abc', '1', '2'))->toBeNull();

    \App\Actions\Ops\RecordHardwareDevicePingAction::forgetColumnCheck();
});
