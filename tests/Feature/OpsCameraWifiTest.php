<?php

declare(strict_types=1);

use App\Livewire\Platform\Devices;
use App\Models\AuditLog;
use App\Models\PlatformCameraWifi;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

it('laat een superuser het cameranetwerk zetten zonder een toestel te registreren', function () {
    $superuser = User::factory()->superuser()->create();
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->get(route('platform.devices'))->assertForbidden();

    Livewire::actingAs($superuser)
        ->test(Devices::class)
        ->assertSee('data-wp-camera-wifi', false)
        ->set('wifiSsid', 'Kantoor')
        ->set('wifiPassword', 'geheim-wachtwoord')
        ->call('saveWifi')
        ->assertHasNoErrors()
        ->assertSet('wifiPassword', '');

    $row = PlatformCameraWifi::current();
    expect($row)->not->toBeNull()
        ->and($row->ssid)->toBe('Kantoor')
        ->and($row->password)->toBe('geheim-wachtwoord');

    $stored = DB::table('platform_camera_wifi')->where('id', $row->id)->value('password');
    expect($stored)->not->toContain('geheim-wachtwoord');

    $audit = AuditLog::query()->where('action', 'platform_camera_wifi.updated')->first();
    expect($audit)->not->toBeNull()
        ->and($audit->tenant_id)->toBeNull()
        ->and(json_encode($audit->payload))->not->toContain('geheim-wachtwoord')
        ->and($audit->payload['ssid'])->toBe('Kantoor');
});
