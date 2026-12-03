<?php

declare(strict_types=1);

use App\Actions\Screens\ConfirmScreenClaimAction;
use App\Actions\Screens\EnsureUnitScreenAction;
use App\Actions\Screens\IssueScreenPairingCodeAction;
use App\Enums\HardwareDeviceType;
use App\Models\Camera;
use App\Models\HardwareDevice;
use App\Livewire\Screens\Pair;
use App\Models\Location;
use App\Models\ScreenClaim;
use App\Models\SensePoint;
use App\Models\Tenant;
use App\Models\Unit;
use App\Models\User;
use App\Support\Tenancy;
use Livewire\Livewire;

afterEach(fn () => Tenancy::forget());

it('koppelt een scherm aan een lokaal en geeft de sleutel alleen aan het toestel', function () {
    $tenant = Tenant::factory()->create();
    $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id]);
    seedTenantPastOnboarding($tenant);
    Tenancy::actAs($tenant->id);

    $location = Location::factory()->create(['tenant_id' => $tenant->id]);
    $unit = Unit::factory()->create([
        'tenant_id' => $tenant->id,
        'location_id' => $location->id,
        'name' => 'Babylokaal',
    ]);

    $this->actingAs($admin)
        ->get(route('locations.show', $location))
        ->assertOk()
        ->assertSee(route('screens.pair', $unit), false);

    $page = Livewire::actingAs($admin)
        ->test(Pair::class, ['unit' => $unit])
        ->assertSee('Babylokaal')
        ->call('issueCode');

    $code = $page->get('pairingCode');
    expect($code)->toHaveLength(8);
    $page->assertDontSee('wpsense_');

    $this->postJson(route('api.v1.screens.claim'), [
        'code' => substr($code, 0, 4).'-'.substr($code, 4),
        'device_hint' => 'D1S-babylokaal',
    ])->assertCreated();

    // Sense kan pas aan zodra het scherm gekoppeld is.
    $page->call('confirmClaim', ScreenClaim::query()->first()->id)
        ->call('toggleSense')
        ->assertDontSee('wpsense_');

    // Opnieuw koppelen met Sense aan geeft de sleutel alleen aan het toestel.
    $page->call('issueCode');
    $code = $page->get('pairingCode');
    $claim = $this->postJson(route('api.v1.screens.claim'), [
        'code' => substr($code, 0, 4).'-'.substr($code, 4),
        'device_hint' => 'D1S-babylokaal',
    ])->assertCreated()->json('data.claim_token');

    $page->call('confirmClaim', ScreenClaim::query()->latest('id')->first()->id)
        ->assertDontSee('wpsense_');

    $status = $this->getJson(route('api.v1.screens.claim-status', $claim))->assertOk();
    $key = $status->json('data.sense_key');
    expect($key)->toStartWith('wpsense_');

    $point = SensePoint::query()->where('unit_id', $unit->id)->first();
    expect($point)->not->toBeNull();
    expect($point->matchesToken($key))->toBeTrue();

    $this->withHeader('X-WinProx-Sense-Key', $key)
        ->postJson(route('api.v1.sense.readings.store'), [
            'temperature' => 21.5,
            'humidity' => 50,
            'co2' => 800,
            'voc' => 40,
            'recorded_at' => now()->toIso8601String(),
        ])
        ->assertCreated();
});

it('verbergt het scherm voor een medewerker als de organisatie het uitzet, en voor checkmate', function () {
    $tenant = Tenant::factory()->create(['employees_may_manage_screens' => false]);
    $employee = User::factory()->employee()->create(['tenant_id' => $tenant->id]);
    $location = Location::factory()->create(['tenant_id' => $tenant->id]);
    $unit = Unit::factory()->create([
        'tenant_id' => $tenant->id,
        'location_id' => $location->id,
    ]);

    $this->actingAs($employee)->get(route('screens.pair', $unit))->assertForbidden();

    $checkmate = Tenant::factory()->create(['checkmate_mode' => true]);
    $admin = User::factory()->admin()->create(['tenant_id' => $checkmate->id]);
    $checkLocation = Location::factory()->create(['tenant_id' => $checkmate->id]);
    $checkUnit = Unit::factory()->create([
        'tenant_id' => $checkmate->id,
        'location_id' => $checkLocation->id,
    ]);

    $this->actingAs($admin)->get(route('screens.pair', $checkUnit))->assertNotFound();
});

it('bladert bovenaan tussen de scherminstellingen van lokalen', function () {
    $tenant = Tenant::factory()->create();
    $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id]);
    seedTenantPastOnboarding($tenant);
    Tenancy::actAs($tenant->id);
    $location = Location::factory()->create(['tenant_id' => $tenant->id]);
    $first = Unit::factory()->create([
        'tenant_id' => $tenant->id,
        'location_id' => $location->id,
        'name' => 'Alfa',
    ]);
    $second = Unit::factory()->create([
        'tenant_id' => $tenant->id,
        'location_id' => $location->id,
        'name' => 'Beta',
    ]);

    $this->actingAs($admin)
        ->get(route('screens.pair', $first))
        ->assertOk()
        ->assertSee(__('screen.title', ['name' => 'Alfa']), false)
        ->assertSee('images/icons/screens.png', false)
        ->assertSee(route('screens.pair', $second), false)
        ->assertDontSee('aria-label="'.__('common.detail_nav.first').'"', false);
});

it('bewaart de uren per scherm en laat de QR van een lokaal een uur meegaan', function () {
    $tenant = Tenant::factory()->create();
    $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id]);
    seedTenantPastOnboarding($tenant);
    Tenancy::actAs($tenant->id);

    $location = Location::factory()->create(['tenant_id' => $tenant->id]);
    $first = Unit::factory()->create([
        'tenant_id' => $tenant->id,
        'location_id' => $location->id,
        'name' => 'Babylokaal',
    ]);
    $second = Unit::factory()->create([
        'tenant_id' => $tenant->id,
        'location_id' => $location->id,
        'name' => 'Slaaplokaal',
    ]);

    $page = Livewire::actingAs($admin)
        ->test(Pair::class, ['unit' => $first])
        ->call('issueCode');

    $this->postJson(route('api.v1.screens.claim'), [
        'code' => $page->get('pairingCode'),
        'device_hint' => 'D1S-babylokaal',
    ])->assertCreated();

    $page->call('confirmClaim', ScreenClaim::query()->first()->id);

    // Uren instellen kan pas zodra het scherm gekoppeld is.
    Livewire::actingAs($admin)
        ->test(Pair::class, ['unit' => $first])
        ->assertSee('Screen settings')
        ->assertSee('once an hour')
        ->set('displayOnFrom', '06:00')
        ->set('displayOnUntil', '19:00')
        ->call('saveSchedule');

    $screen = $first->fresh()->screen;
    $other = $second->fresh()->screen;
    expect($screen->qr_window_seconds)->toBe(3600)
        ->and(substr((string) $screen->display_on_from, 0, 5))->toBe('06:00')
        ->and($other)->toBeNull();

    $phone = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Mobile/15E148 Safari/604.1';
    $token = \App\Support\Screens\ScreenQr::tokenFor($screen);

    $this->withHeader('User-Agent', $phone)
        ->get(route('public.unit-portal', $token))
        ->assertOk()
        ->assertSee('Babylokaal');

    $stale = \App\Support\Screens\ScreenQr::tokenFor($screen, time() - 7200);
    $this->withHeader('User-Agent', $phone)
        ->get(route('public.unit-portal', $stale))
        ->assertNotFound();
});

it('aanvaardt een lokaalcode op het toestel dat de prikklok-koppeling gebruikt', function () {
    $tenant = Tenant::factory()->create();
    $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id]);
    seedTenantPastOnboarding($tenant);
    Tenancy::actAs($tenant->id);

    $location = Location::factory()->create(['tenant_id' => $tenant->id, 'name' => 'De Duinhummeltjes']);
    $unit = Unit::factory()->create([
        'tenant_id' => $tenant->id,
        'location_id' => $location->id,
        'name' => 'Babylokaal',
    ]);

    $code = app(IssueScreenPairingCodeAction::class)->handle($unit, (int) $tenant->id, (int) $admin->id);

    $claimToken = $this->postJson(route('api.v1.time.clock-displays.claim'), [
        'code' => substr($code, 0, 4).'-'.substr($code, 4),
        'device_hint' => 'AABBCCDDEEFF',
    ])->assertCreated()->json('claim_token');

    expect($claimToken)->toBeString()->not->toBeEmpty();

    app(ConfirmScreenClaimAction::class)->handle(
        ScreenClaim::query()->where('claim_token', $claimToken)->first(),
        (int) $tenant->id,
        (int) $admin->id,
    );
    // Sense kan pas aan zodra het scherm gekoppeld is.
    app(\App\Actions\Screens\EnableSenseOnScreenAction::class)->handle($unit->fresh()->screen, (int) $tenant->id, (int) $admin->id);

    $status = $this->getJson(route('api.v1.time.clock-displays.claim-status', $claimToken))->assertOk();
    $device = $status->json('device_token');
    expect($device)->toStartWith('wpscr_')
        ->and($status->json('portal_url_template'))->toContain('/melden/__TOKEN__')
        ->and($status->json('rotation_seconds'))->toBe(3600)
        ->and($status->json('sense.enabled'))->toBeTrue();

    $this->withHeader('X-WinProx-Clock-Key', $device)
        ->getJson(route('api.v1.time.clock-displays.ping'))
        ->assertOk()
        ->assertJsonPath('sense.enabled', true)
        ->assertJsonPath('sense.words.cold', 'Te koud')
        ->assertJsonPath('clock_point_name', 'Babylokaal');

    SensePoint::query()->where('unit_id', $unit->id)->update(['display_locale' => 'en']);

    $this->withHeader('X-WinProx-Clock-Key', $device)
        ->getJson(route('api.v1.time.clock-displays.ping'))
        ->assertOk()
        ->assertJsonPath('sense.locale', 'en')
        ->assertJsonPath('sense.words.cold', 'Too cold')
        ->assertJsonPath('sense.words.optimal', 'Optimal');

    $this->withHeader('X-WinProx-Clock-Key', $device)
        ->postJson(route('api.v1.time.clock-displays.sense'), [
            'temperature' => 21.5,
            'humidity' => 50,
            'co2' => 800,
            'voc' => 40,
            'recorded_at' => now()->toIso8601String(),
        ])
        ->assertCreated();
});

it('toont een toestel van de prikklok niet nog eens bij het lokaal', function () {
    $tenant = Tenant::factory()->create(['has_time_module' => true]);
    $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id]);
    seedTenantPastOnboarding($tenant);
    Tenancy::actAs($tenant->id);

    $location = Location::factory()->create(['tenant_id' => $tenant->id]);
    $unit = Unit::factory()->create([
        'tenant_id' => $tenant->id,
        'location_id' => $location->id,
        'name' => 'Groep 1',
    ]);
    $point = \App\Models\ClockPoint::factory()->forLocation($location)->create([
        'name' => 'Prikklok Groep 1',
        'unit_id' => $unit->id,
        'display_device_hint' => '7C4FAD1F6CE8',
        'display_paired_at' => now(),
        'display_id' => 'disp-groep-1',
        'display_secret' => 'secret',
    ]);
    $screen = app(EnsureUnitScreenAction::class)->handle($unit, (int) $tenant->id);
    $screen->update([
        'device_hint' => '7C:4F:AD:1F:6C:E8',
        'paired_at' => now(),
    ]);
    Camera::query()->create([
        'tenant_id' => $tenant->id,
        'clock_point_id' => $point->id,
        'device_hint' => 'E072A1FB4AE4',
        'paired_at' => now(),
        'token_hash' => hash('sha256', 'wpcam_clock'),
        'token_prefix' => 'wpcam_clock',
    ]);
    Camera::query()->create([
        'tenant_id' => $tenant->id,
        'unit_id' => $unit->id,
        'device_hint' => 'E072A1FB4AE4',
        'paired_at' => now(),
        'token_hash' => hash('sha256', 'wpcam_unit'),
        'token_prefix' => 'wpcam_unit',
    ]);
    HardwareDevice::factory()->create([
        'type' => HardwareDeviceType::Camera,
        'mac' => 'E072A1FB4AE4',
        'serial_number' => 'SN-CAM-1',
        'tenant_id' => $tenant->id,
    ]);

    Livewire::actingAs($admin)
        ->test(Pair::class, ['unit' => $unit])
        ->assertDontSee(__('screen.linked.title'))
        ->assertDontSee('SN-CAM-1')
        ->assertDontSee('7C:4F:AD:1F:6C:E8');

    Livewire::actingAs($admin)
        ->test(\App\Livewire\Cameras\Show::class, ['unit' => $unit])
        ->assertDontSee(__('camera.linked.title'))
        ->assertDontSee('E0:72:A1:FB:4A:E4');

    Livewire::actingAs($admin)
        ->test(\App\Livewire\Time\ClockDisplayPair::class, ['clockPoint' => $point])
        ->assertSee(__('screen.linked.serial'), false)
        ->assertSee('SN-CAM-1')
        ->assertSee('E0:72:A1:FB:4A:E4');
});

it('toont serienummer naast de mac en de gekoppelde camera', function () {
    $tenant = Tenant::factory()->create();
    $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id]);
    seedTenantPastOnboarding($tenant);
    Tenancy::actAs($tenant->id);

    $location = Location::factory()->create(['tenant_id' => $tenant->id]);
    $unit = Unit::factory()->create([
        'tenant_id' => $tenant->id,
        'location_id' => $location->id,
        'name' => 'Babylokaal',
    ]);

    $screen = app(EnsureUnitScreenAction::class)->handle($unit, (int) $tenant->id);
    $screen->update([
        'device_hint' => 'AABBCCDDEEFF',
        'paired_at' => now(),
    ]);
    HardwareDevice::factory()->create([
        'type' => HardwareDeviceType::ClockDisplay,
        'mac' => 'AABBCCDDEEFF',
        'serial_number' => 'SN-SCHERM-1',
        'tenant_id' => $tenant->id,
    ]);

    Camera::query()->create([
        'tenant_id' => $tenant->id,
        'unit_id' => $unit->id,
        'device_hint' => '112233445566',
        'paired_at' => now(),
        'token_hash' => hash('sha256', 'wpcam_test'),
        'token_prefix' => 'wpcam_test',
    ]);
    HardwareDevice::factory()->create([
        'type' => HardwareDeviceType::Camera,
        'mac' => '112233445566',
        'serial_number' => 'SN-CAMERA-1',
        'tenant_id' => $tenant->id,
    ]);

    Livewire::actingAs($admin)
        ->test(Pair::class, ['unit' => $unit])
        ->assertSee('AA:BB:CC:DD:EE:FF')
        ->assertSee('SN-SCHERM-1')
        ->assertSee('11:22:33:44:55:66')
        ->assertSee('SN-CAMERA-1')
        ->assertSee(__('screen.linked.camera'));
});

it('geeft een oude koppeling van hetzelfde toestel vrij bij opnieuw koppelen', function () {
    $tenant = Tenant::factory()->create(['has_time_module' => true]);
    $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id]);
    seedTenantPastOnboarding($tenant);
    Tenancy::actAs($tenant->id);

    $location = Location::factory()->create(['tenant_id' => $tenant->id]);
    $unit = Unit::factory()->create([
        'tenant_id' => $tenant->id,
        'location_id' => $location->id,
    ]);
    $point = \App\Models\ClockPoint::factory()->forLocation($location)->create();

    // Eerst bij het lokaal.
    $code = app(IssueScreenPairingCodeAction::class)->handle($unit, (int) $tenant->id, (int) $admin->id);
    $screenToken = $this->postJson(route('api.v1.time.clock-displays.claim'), [
        'code' => $code,
        'device_hint' => '7C:4F:AD:1F:6C:E8',
    ])->assertCreated()->json('claim_token');
    app(ConfirmScreenClaimAction::class)->handle(
        ScreenClaim::query()->where('claim_token', $screenToken)->first(),
        (int) $tenant->id,
        (int) $admin->id,
    );
    expect($unit->fresh()->screen->isLinked())->toBeTrue();

    // Daarna hetzelfde toestel bij het Clock Point: het lokaal laat los.
    $pointCode = app(\App\Actions\Time\IssueClockDisplayPairingCodeAction::class)->handle($point, (int) $tenant->id, null);
    $claim = app(\App\Actions\Time\SubmitClockDisplayClaimAction::class)->handle($pointCode, '7C4FAD1F6CE8', null);
    app(\App\Actions\Time\ConfirmClockDisplayClaimAction::class)->handle($claim, (int) $tenant->id, (int) $admin->id);

    expect($unit->fresh()->screen->isLinked())->toBeFalse()
        ->and($point->fresh()->hasLinkedDisplay())->toBeTrue();

    // En terug naar het lokaal: het Clock Point laat los, zijn instellingen tonen niet meer.
    $code = app(IssueScreenPairingCodeAction::class)->handle($unit, (int) $tenant->id, (int) $admin->id);
    $screenToken = $this->postJson(route('api.v1.time.clock-displays.claim'), [
        'code' => $code,
        'device_hint' => '7C4FAD1F6CE8',
    ])->assertCreated()->json('claim_token');
    app(ConfirmScreenClaimAction::class)->handle(
        ScreenClaim::query()->where('claim_token', $screenToken)->first(),
        (int) $tenant->id,
        (int) $admin->id,
    );

    expect($unit->fresh()->screen->isLinked())->toBeTrue()
        ->and($point->fresh()->hasLinkedDisplay())->toBeFalse();
});
