<?php

declare(strict_types=1);

use App\Actions\Cameras\AnnounceBoxCameraAction;
use App\Actions\Time\ConfirmClockDisplayClaimAction;
use App\Actions\Time\IssueClockDisplayPairingCodeAction;
use App\Actions\Time\SubmitClockDisplayClaimAction;
use App\Models\AuditLog;
use App\Models\Camera;
use App\Models\User;
use App\Support\Tenancy;
use Livewire\Livewire;

it('koppelt de camera in de doos mee als het scherm bevestigd wordt', function () {
    $tenant = displayTenant();
    Tenancy::actAs($tenant->id);
    $point = displayPoint($tenant);
    $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id]);
    $code = app(IssueClockDisplayPairingCodeAction::class)->handle($point, $tenant->id, $admin->id);
    $claim = app(SubmitClockDisplayClaimAction::class)->handle($code, 'AABBCCDDEEFF', null);

    $waiting = app(AnnounceBoxCameraAction::class)->handle('AA:BB:CC:DD:EE:FF', 'E072A1FB4AE4');
    expect($waiting['status'])->toBe('waiting')
        ->and($waiting['camera_key'])->toBeNull();

    $this->actingAs($admin)
        ->get(route('time.clock-displays.pair', $point))
        ->assertOk()
        ->assertSee(__('time.clock_displays.pending.camera'));

    app(ConfirmClockDisplayClaimAction::class)->handle($claim, $tenant->id, $admin->id);

    $camera = Camera::query()->withoutGlobalScopes()->where('clock_point_id', $point->id)->first();
    expect($camera)->not->toBeNull()
        ->and($camera->device_hint)->toBe('E072A1FB4AE4')
        ->and($camera->unit_id)->toBeNull()
        ->and($camera->isLinked())->toBeTrue();

    $paired = $this->postJson(route('api.v1.cameras.box'), [
        'screen' => 'AABBCCDDEEFF',
        'camera' => 'E072A1FB4AE4',
    ])->assertOk()->json('data');

    expect($paired['status'])->toBe('paired')
        ->and($paired['camera_key'])->toStartWith('wpcam_');

    $replaced = app(AnnounceBoxCameraAction::class)->handle('AABBCCDDEEFF', '112233445566');
    expect($replaced['camera_key'])->not->toBe($paired['camera_key']);
    expect(Camera::query()->withoutGlobalScopes()->where('clock_point_id', $point->id)->count())->toBe(1);
    expect(Camera::query()->withoutGlobalScopes()->where('clock_point_id', $point->id)->first()->device_hint)
        ->toBe('112233445566');

    $payload = AuditLog::query()->where('action', 'camera.replaced_on_screen')->first()?->payload;
    expect($payload)->not->toHaveKey('camera_key')
        ->and($payload)->not->toHaveKey('password');

    Livewire::actingAs($admin)
        ->test(\App\Livewire\Time\ClockDisplayPair::class, ['clockPoint' => $point->fresh()])
        ->assertSee('11:22:33:44:55:66');
});
