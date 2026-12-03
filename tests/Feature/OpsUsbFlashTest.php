<?php

declare(strict_types=1);

use App\Actions\Ops\BindHardwareDeviceMacAction;
use App\Actions\Ops\RegisterHardwareDeviceAction;
use App\Data\Ops\BindHardwareDeviceMacData;
use App\Data\Ops\RegisterHardwareDeviceData;
use App\Enums\HardwareDeviceType;
use App\Livewire\Platform\Devices;
use App\Models\AuditLog;
use App\Models\HardwareDevice;
use App\Models\User;
use App\Support\Ops\UsbClockBridge;
use Livewire\Livewire;

class FakeUsbClockBridge extends UsbClockBridge
{
    public int $flashCalls = 0;

    public int $reads = 0;

    public ?string $flashedBoard = null;

    public function __construct(
        public bool $ready = true,
        public array $ports = ['COM3'],
        public ?string $mac = 'AABBCCDDEE01',
        public ?string $macAfter = null,
        public bool $flashed = true,
    ) {}

    public function available(?string $board = null): bool
    {
        return $this->ready;
    }

    public ?string $portsBoard = null;

    public function clockPorts(string $board = 'd1s'): array
    {
        $this->portsBoard = $board;

        return $this->ready ? $this->ports : [];
    }

    public function readMac(string $port): ?string
    {
        $this->reads++;

        if ($this->reads > 1 && $this->macAfter !== null) {
            return $this->macAfter;
        }

        return $this->mac;
    }

    public function flash(string $port, string $board): bool
    {
        $this->flashCalls++;
        $this->flashedBoard = $board;

        return $this->flashed;
    }
}

function flashClock(string $serial = 'SN-FLASH-1'): HardwareDevice
{
    $super = opsSuperuser();

    return app(RegisterHardwareDeviceAction::class)->handle(
        RegisterHardwareDeviceData::fromValidated([
            'serial_number' => $serial,
            'brand' => 'Seeed',
            'type' => HardwareDeviceType::ClockDisplay->value,
            'model' => 'Indicator D1',
        ]),
        (int) $super->id,
    );
}

it('vraagt bevestiging en flasht het klokscherm aan usb', function () {
    $super = opsSuperuser();
    $device = flashClock();
    app(BindHardwareDeviceMacAction::class)->handle(
        $device,
        BindHardwareDeviceMacData::fromValidated(['mac' => 'AA:BB:CC:DD:EE:01']),
        (int) $super->id,
    );
    $fake = new FakeUsbClockBridge;
    app()->instance(UsbClockBridge::class, $fake);

    $type = 'D1';
    $mac = 'AA:BB:CC:DD:EE:01';

    Livewire::actingAs($super)
        ->test(Devices::class)
        ->assertSee(__('ops.devices.flash_d1'))
        ->assertSee(__('ops.devices.flash_d1s'))
        ->call('detectFlash', 'd1')
        ->assertSet('showFlashConfirm', true)
        ->assertSee(__('ops.devices.flash_confirm', ['type' => $type, 'mac' => $mac]))
        ->call('cancelFlash')
        ->assertSet('showFlashConfirm', false);

    expect($fake->flashCalls)->toBe(0);

    Livewire::actingAs($super)
        ->test(Devices::class)
        ->call('detectFlash', 'd1')
        ->call('confirmFlash')
        ->assertSet('showFlashConfirm', false)
        ->assertSee(__('ops.devices.flash_ok', ['type' => $type, 'mac' => $mac]));

    expect($fake->flashCalls)->toBe(1)
        ->and($fake->flashedBoard)->toBe('d1')
        ->and($device->fresh()->events()->where('event_type', 'flashed')->count())->toBe(1)
        ->and($device->fresh()->flashed_at)->not->toBeNull()
        ->and(AuditLog::query()->where('action', 'hardware_device.flashed')->count())->toBe(1);
});

it('flasht de camera in de doos via usb met de knop CAM OV3660', function () {
    $super = opsSuperuser();
    $fake = new FakeUsbClockBridge;
    app()->instance(UsbClockBridge::class, $fake);

    Livewire::actingAs($super)
        ->test(Devices::class)
        ->assertSee(__('ops.devices.flash_cam'))
        ->call('detectFlash', 'cam')
        ->assertSet('showFlashConfirm', true)
        ->assertSee(__('ops.devices.flash_confirm', ['type' => 'CAM OV3660', 'mac' => 'AA:BB:CC:DD:EE:01']))
        ->call('confirmFlash')
        ->assertSee(__('ops.devices.flash_ok', ['type' => 'CAM OV3660', 'mac' => 'AA:BB:CC:DD:EE:01']));

    expect($fake->flashedBoard)->toBe('cam')
        ->and($fake->portsBoard)->toBe('cam');
});

it('meldt een mislukte flash', function () {
    $super = opsSuperuser();
    $fake = new FakeUsbClockBridge(flashed: false);
    app()->instance(UsbClockBridge::class, $fake);

    Livewire::actingAs($super)
        ->test(Devices::class)
        ->call('detectFlash', 'd1')
        ->call('confirmFlash')
        ->assertSee(__('ops.devices.flash_failed', [
            'type' => 'D1',
            'mac' => 'AA:BB:CC:DD:EE:01',
        ]));

    expect(AuditLog::query()->where('action', 'hardware_device.flash_failed')->count())->toBe(1);
});

it('flasht niet wanneer het toestel aan usb wisselt', function () {
    $super = opsSuperuser();
    $fake = new FakeUsbClockBridge(macAfter: 'AABBCCDDEE02');
    app()->instance(UsbClockBridge::class, $fake);

    Livewire::actingAs($super)
        ->test(Devices::class)
        ->call('detectFlash', 'd1')
        ->call('confirmFlash')
        ->assertSee(__('ops.devices.flash_changed'));

    expect($fake->flashCalls)->toBe(0);
});

it('meldt wanneer er geen klokscherm aan usb hangt', function () {
    $super = opsSuperuser();
    app()->instance(UsbClockBridge::class, new FakeUsbClockBridge(ports: []));

    Livewire::actingAs($super)
        ->test(Devices::class)
        ->call('detectFlash', 'd1')
        ->assertSet('showFlashConfirm', false)
        ->assertSee(__('ops.devices.flash_none'));
});

it('flasht via deze computer wanneer de pagina erom vraagt', function () {
    app()->instance(UsbClockBridge::class, new FakeUsbClockBridge);

    $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
        ->postJson('/platform/usb-flash/detect', ['board' => 'd1s'], ['Origin' => 'https://winprox.app'])
        ->assertOk()
        ->assertJsonPath('status', 'found')
        ->assertJsonPath('type', 'D1S')
        ->assertJsonPath('mac', 'AA:BB:CC:DD:EE:01');

    $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
        ->postJson('/platform/usb-flash/run', [
            'board' => 'd1s',
            'mac' => 'AABBCCDDEE01',
        ], ['Origin' => 'https://winprox.app'])
        ->assertOk()
        ->assertJsonPath('status', 'ok');
});

it('weigert usb-flash van een ander adres of een andere site', function () {
    app()->instance(UsbClockBridge::class, new FakeUsbClockBridge);

    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.8'])
        ->postJson('/platform/usb-flash/detect', [], ['Origin' => 'https://winprox.app'])
        ->assertForbidden();

    $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
        ->postJson('/platform/usb-flash/detect', [], ['Origin' => 'https://example.test'])
        ->assertForbidden();
});

it('laat een medewerker niet flashen', function () {
    $employee = User::factory()->employee()->create();

    expect($employee->can('flash', HardwareDevice::class))->toBeFalse();

    Livewire::actingAs($employee)
        ->test(Devices::class)
        ->assertForbidden();
});

it('geeft de voortgang van het flashen aan deze computer', function () {
    \Illuminate\Support\Facades\Cache::put(UsbClockBridge::PROGRESS_KEY, ['step' => 3, 'steps' => 3, 'percent' => 45], 600);

    $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
        ->postJson('/platform/usb-flash/progress', [], ['Origin' => 'https://winprox.app'])
        ->assertOk()
        ->assertJsonPath('progress.step', 3)
        ->assertJsonPath('progress.percent', 45);

    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.9'])
        ->postJson('/platform/usb-flash/progress', [], ['Origin' => 'https://winprox.app'])
        ->assertForbidden();
});

it('zet geflasht op het toestel na een flash via de lokale brug', function () {
    $super = opsSuperuser();
    $camera = HardwareDevice::factory()->create([
        'type' => HardwareDeviceType::Camera->value,
        'serial_number' => 'CAM-FLASH-1',
        'mac' => '68EE8F4F5748',
        'last_seen_at' => null,
    ]);

    // Voor de flash: nog nooit gezien.
    Livewire::actingAs($super)
        ->test(\App\Livewire\Platform\CameraWifiStatus::class, ['deviceId' => $camera->id])
        ->assertSee(__('ops.devices.camera_status_never_seen'));

    $this->travelTo(now()->setTime(19, 45));
    Livewire::actingAs($super)
        ->test(Devices::class)
        ->call('recordLocalFlash', '68EE8F4F5748', 'cam')
        ->assertDontSee(__('ops.devices.flash_not_in_inventory', ['mac' => '68:EE:8F:4F:57:48']));

    $camera->refresh();
    expect($camera->flashed_at)->not->toBeNull()
        ->and($camera->events()->where('event_type', 'flashed')->count())->toBe(1)
        ->and(AuditLog::query()->where('action', 'hardware_device.flashed')->where('model_id', $camera->id)->exists())->toBeTrue();

    Livewire::actingAs($super)
        ->test(\App\Livewire\Platform\CameraWifiStatus::class, ['deviceId' => $camera->id])
        ->assertSee(__('ops.devices.camera_status_flashed', [
            'time' => $camera->flashed_at->timezone(config('app.timezone'))->format('d/m/Y H:i'),
        ]))
        ->assertDontSee(__('ops.devices.camera_status_never_seen'));
});

it('zegt na een flash dat de mac niet in de inventaris staat', function () {
    $super = opsSuperuser();
    $camera = HardwareDevice::factory()->create([
        'type' => HardwareDeviceType::Camera->value,
        'serial_number' => 'CAM-FLASH-2',
        'mac' => 'C156357618DE',
    ]);

    Livewire::actingAs($super)
        ->test(Devices::class)
        ->set('flashMessage', __('ops.devices.flash_ok', ['type' => 'CAM OV3660', 'mac' => '68:EE:8F:4F:57:48']))
        ->call('recordLocalFlash', '68EE8F4F5748', 'cam')
        ->assertSet('flashType', 'error')
        ->assertSee(__('ops.devices.flash_not_in_inventory', ['mac' => '68:EE:8F:4F:57:48']));

    expect($camera->fresh()->flashed_at)->toBeNull();
});

it('laat de superuser een verkeerde mac corrigeren, met audit', function () {
    $super = opsSuperuser();
    $camera = HardwareDevice::factory()->create([
        'type' => HardwareDeviceType::Camera->value,
        'serial_number' => 'CAM-MAC-1',
        'mac' => 'C156357618DE',
    ]);
    $other = HardwareDevice::factory()->create([
        'type' => HardwareDeviceType::Camera->value,
        'serial_number' => 'CAM-MAC-2',
        'mac' => 'E072A1FB4AE4',
    ]);

    $page = Livewire::actingAs($super)
        ->test(Devices::class)
        ->call('openEdit', $camera->id)
        ->assertSet('editMacLocked', true)
        ->assertSee('wire:click="startMacCorrection"', false)
        ->call('startMacCorrection')
        ->assertSet('editMacCorrecting', true)
        ->assertSee(__('ops.devices.mac_correct_hint'));

    // Ongeldig, multicast, of al bij een ander toestel: geweigerd.
    $page->set('editMac', 'niet-een-mac')->call('saveEdit')->assertHasErrors('editMac');
    $page->set('editMac', 'C1:56:35:76:18:DF')->call('saveEdit')
        ->assertHasErrors(['editMac'])->assertSee(__('ops.errors.mac_not_unicast'));
    $page->set('editMac', 'E0:72:A1:FB:4A:E4')->call('saveEdit')
        ->assertSee(__('ops.errors.mac_already_linked'));
    expect($camera->fresh()->mac)->toBe('C156357618DE');

    $page->set('editMac', '68:ee:8f:4f:57:48')->call('saveEdit')->assertHasNoErrors();

    expect($camera->fresh()->mac)->toBe('68EE8F4F5748')
        ->and($other->fresh()->mac)->toBe('E072A1FB4AE4')
        ->and($camera->fresh()->events()->where('event_type', 'mac_corrected')->count())->toBe(1);

    $audit = AuditLog::query()->where('action', 'hardware_device.mac_corrected')->sole();
    expect($audit->model_id)->toBe($camera->id)
        ->and($audit->payload['old_mac'])->toBe('C156357618DE')
        ->and($audit->payload['mac'])->toBe('68EE8F4F5748');
});

it('wijzigt een gezette mac niet zonder mac corrigeren', function () {
    $super = opsSuperuser();
    $camera = HardwareDevice::factory()->create([
        'type' => HardwareDeviceType::Camera->value,
        'serial_number' => 'CAM-MAC-3',
        'mac' => 'C156357618DE',
    ]);

    Livewire::actingAs($super)
        ->test(Devices::class)
        ->call('openEdit', $camera->id)
        ->set('editMac', '68:EE:8F:4F:57:48')
        ->call('saveEdit');

    expect($camera->fresh()->mac)->toBe('C156357618DE')
        ->and(AuditLog::query()->where('action', 'hardware_device.mac_corrected')->exists())->toBeFalse();
});

it('leest de wifi-mac uit echte esptool-uitvoer', function () {
    // esptool 4.11 read_mac, camera in de doos (XIAO ESP32-S3 via eigen USB).
    $camera = <<<'OUT'
esptool.py v4.11.0
Serial port COM10
Connecting...
Chip is ESP32-S3 (QFN56) (revision v0.2)
Features: WiFi, BLE, Embedded PSRAM 8MB (AP_3v3)
Crystal is 40MHz
MAC: 68:ee:8f:4f:57:48
Uploading stub...
MAC: 68:ee:8f:4f:57:48
Hard resetting via RTS pin...
OUT;
    // D1S (ESP32-S3 via CH340).
    $d1s = <<<'OUT'
esptool.py v4.11.0
Serial port COM3
Connecting....
Chip is ESP32-S3 (QFN56) (revision v0.2)
Features: WiFi, BLE, Embedded PSRAM 8MB (AP_3v3)
Crystal is 40MHz
MAC: 68:ee:8f:51:90:94
MAC: 68:ee:8f:51:90:94
Hard resetting via RTS pin...
OUT;
    // Chip met EUI64: "MAC:" is 8 bytes, "BASE MAC:" is de wifi-MAC.
    $eui64 = "MAC: 40:4c:ca:ff:fe:4f:57:48\nBASE MAC: 40:4c:ca:4f:57:48\nMAC_EXT: ff:fe\n";

    expect(UsbClockBridge::parseMac($camera))->toBe('68EE8F4F5748')
        ->and(UsbClockBridge::parseMac($d1s))->toBe('68EE8F519094')
        ->and(UsbClockBridge::parseMac($eui64))->toBe('404CCA4F5748')
        // Multicast-bit (zoals C1:…): nooit de MAC van een toestel.
        ->and(UsbClockBridge::parseMac("MAC: c1:56:35:76:18:de\n"))->toBeNull()
        ->and(UsbClockBridge::parseMac("Crystal is 40MHz\n"))->toBeNull();
});
