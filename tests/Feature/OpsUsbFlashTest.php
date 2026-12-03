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
