<?php

declare(strict_types=1);

use App\Actions\Screens\EnableSenseOnScreenAction;
use App\Actions\Screens\EnsureClockScreenAction;
use App\Actions\Sense\UpdateSenseDisplayLocaleAction;
use App\Actions\Time\ConfirmClockDisplayClaimAction;
use App\Actions\Time\DeleteClockDisplayImageAction;
use App\Actions\Time\DenyClockDisplayClaimAction;
use App\Actions\Time\ExpireClockDisplayClaimsAction;
use App\Actions\Time\IssueClockDisplayPairingCodeAction;
use App\Actions\Time\ListClockDisplayPairHistoryAction;
use App\Actions\Time\ResolveClockPointPortalTokenAction;
use App\Actions\Time\RotateClockPointDisplaySecretAction;
use App\Actions\Time\SubmitClockDisplayClaimAction;
use App\Actions\Time\UnlinkClockPointDisplayAction;
use App\Actions\Time\UpdateClockDisplayAlbumWindowsAction;
use App\Actions\Time\UpdateClockDisplayScheduleAction;
use App\Actions\Time\UpdateClockDisplaySoundAction;
use App\Actions\Time\UploadClockDisplayImageAction;
use App\Enums\ClockDisplayClaimStatus;
use App\Livewire\Time\ClockDisplayPair;
use App\Models\AuditLog;
use App\Models\ClockDisplayClaim;
use App\Models\ClockDisplayImage;
use App\Models\ClockPoint;
use App\Models\Location;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy;
use App\Support\Time\ClockDisplayQr;
use App\Support\Time\ClockPointPortalTokenResolution;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

afterEach(fn () => Tenancy::forget());

function fakeAlbumFile(string $name = 'album.jpg'): UploadedFile
{
    $jpeg = base64_decode(
        '/9j/4AAQSkZJRgABAQEAYABgAAD/2wBDAAgGBgcGBQgHBwcJCQgKDBQNDAsLDBkSEw8UHRofHh0aHBwgJC4nICIsIxwcKDcpLDAxNDQ0Hyc5PTgyPC4zNDL/2wBDAQkJCQwLDBgNDRgyIRwhMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjL/wAARCAABAAEDASIAAhEBAxEB/8QAFQABAQAAAAAAAAAAAAAAAAAAAAv/xAAUEAEAAAAAAAAAAAAAAAAAAAAA/8QAFQEBAQAAAAAAAAAAAAAAAAAAAAX/xAAUEQEAAAAAAAAAAAAAAAAAAAAA/9oADAMBAAIRAxEAPwCwAA8A0AAA/9k=',
        true,
    );

    return UploadedFile::fake()->createWithContent($name, $jpeg, 'image/jpeg');
}

it('geeft een 8-teken Crockford-code met TTL en auditeert de uitgifte', function () {
    $tenant = displayTenant();
    Tenancy::actAs($tenant->id);
    $point = displayPoint($tenant);
    $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id]);

    $code = app(IssueClockDisplayPairingCodeAction::class)->handle($point, $tenant->id, $admin->id);

    expect($code)->toMatch('/^[0-9A-HJKMNP-TV-Z]{8}$/');
    $point->refresh();
    expect($point->display_pairing_code)->toBe($code)
        ->and($point->display_pairing_expires_at->isFuture())->toBeTrue();
    expect(AuditLog::where('action', 'clock_point.display_pairing_issued')->exists())->toBeTrue();
});

it('maakt een pending claim aan met een geldige code', function () {
    $tenant = displayTenant();
    Tenancy::actAs($tenant->id);
    $point = displayPoint($tenant);
    $code = app(IssueClockDisplayPairingCodeAction::class)->handle($point, $tenant->id, null);

    expect(fn () => app(SubmitClockDisplayClaimAction::class)->handle('00000000', 'esp32-aabbcc', null))
        ->toThrow(InvalidArgumentException::class, 'pairing_code_invalid');

    $claim = app(SubmitClockDisplayClaimAction::class)->handle($code, 'esp32-aabbcc', '10.0.0.1');
    expect($claim->status)->toBe(ClockDisplayClaimStatus::Pending)
        ->and($claim->isPending())->toBeTrue()
        ->and($claim->clock_point_id)->toBe($point->id);
});

it('is idempotent voor hetzelfde device en conflicteert voor een ander', function () {
    $tenant = displayTenant();
    Tenancy::actAs($tenant->id);
    $point = displayPoint($tenant);
    $code = app(IssueClockDisplayPairingCodeAction::class)->handle($point, $tenant->id, null);

    $first = app(SubmitClockDisplayClaimAction::class)->handle($code, 'esp32-aabbcc', null);
    $retry = app(SubmitClockDisplayClaimAction::class)->handle($code, 'esp32-aabbcc', null);

    expect($retry->id)->toBe($first->id);

    expect(fn () => app(SubmitClockDisplayClaimAction::class)->handle($code, 'esp32-ddeeff', null))
        ->toThrow(InvalidArgumentException::class, 'claim_pending');

    expect(ClockDisplayClaim::where('clock_point_id', $point->id)->count())->toBe(1);
});

it('bevestigt een claim en schrijft display-credentials op het punt', function () {
    $tenant = displayTenant();
    Tenancy::actAs($tenant->id);
    $point = displayPoint($tenant);
    $code = app(IssueClockDisplayPairingCodeAction::class)->handle($point, $tenant->id, null);
    $claim = app(SubmitClockDisplayClaimAction::class)->handle($code, 'esp32-aabbcc', '10.0.0.1');

    $confirmed = app(ConfirmClockDisplayClaimAction::class)->handle($claim, $tenant->id, null);

    $point->refresh();
    expect($confirmed->status)->toBe(ClockDisplayClaimStatus::Confirmed)
        ->and($confirmed->issued_token)->toStartWith('wpclk_')
        ->and($point->hasLinkedDisplay())->toBeTrue()
        ->and(strlen($point->display_id))->toBe(24)
        ->and($point->display_secret)->not->toBeNull()
        ->and($point->display_last_seen_at)->not->toBeNull()
        ->and($point->display_pairing_code)->toBeNull();
    expect(AuditLog::where('action', 'clock_point.display_claim_confirmed')->exists())->toBeTrue();
});

it('weigert een claim als hij niet meer pending is', function () {
    $tenant = displayTenant();
    Tenancy::actAs($tenant->id);
    $point = displayPoint($tenant);
    $claim = ClockDisplayClaim::factory()->forPoint($point)->create([
        'status' => ClockDisplayClaimStatus::Denied->value,
    ]);

    expect(fn () => app(ConfirmClockDisplayClaimAction::class)->handle($claim, $tenant->id, null))
        ->toThrow(InvalidArgumentException::class, 'claim_not_pending');
});

it('doodt open pending-claims bij het heruitgeven van een code (code_reissued)', function () {
    $tenant = displayTenant();
    Tenancy::actAs($tenant->id);
    $point = displayPoint($tenant);
    $code = app(IssueClockDisplayPairingCodeAction::class)->handle($point, $tenant->id, null);
    $claim = app(SubmitClockDisplayClaimAction::class)->handle($code, 'esp32-aabbcc', null);

    app(IssueClockDisplayPairingCodeAction::class)->handle($point->fresh(), $tenant->id, null);

    $claim->refresh();
    expect($claim->status)->toBe(ClockDisplayClaimStatus::Denied)
        ->and($claim->denied_reason)->toBe('code_reissued')
        ->and($claim->isPending())->toBeFalse();
    expect(AuditLog::where('action', 'clock_point.display_claim_denied')->exists())->toBeTrue();

    // Stale admin-tab: de oude claim kan niet meer bevestigd worden.
    expect(fn () => app(ConfirmClockDisplayClaimAction::class)->handle($claim, $tenant->id, null))
        ->toThrow(InvalidArgumentException::class, 'claim_not_pending');
});

it('vervangt een gekoppeld scherm expliciet bij re-pair (unlinked + confirmed audit)', function () {
    $tenant = displayTenant();
    Tenancy::actAs($tenant->id);
    $point = displayPoint($tenant);
    $code = app(IssueClockDisplayPairingCodeAction::class)->handle($point, $tenant->id, null);
    $claim1 = app(SubmitClockDisplayClaimAction::class)->handle($code, 'esp32-oud001', null);
    app(ConfirmClockDisplayClaimAction::class)->handle($claim1, $tenant->id, null);

    $point->refresh();
    $oldSecret = $point->display_secret;
    $oldTokenHash = $point->display_token_hash;
    $displayId = $point->display_id;

    $code2 = app(IssueClockDisplayPairingCodeAction::class)->handle($point, $tenant->id, null);
    $claim2 = app(SubmitClockDisplayClaimAction::class)->handle($code2, 'esp32-nieuw1', null);
    app(ConfirmClockDisplayClaimAction::class)->handle($claim2, $tenant->id, null);

    $point->refresh();
    expect($point->display_id)->toBe($displayId)
        ->and($point->display_secret)->not->toBe($oldSecret)
        ->and($point->display_token_hash)->not->toBe($oldTokenHash)
        ->and($point->display_device_hint)->toBe('esp32-nieuw1');

    $auditActions = AuditLog::where('model_id', $point->id)
        ->whereIn('action', ['clock_point.display_unlinked', 'clock_point.display_claim_confirmed'])
        ->pluck('action');
    expect($auditActions)->toContain('clock_point.display_unlinked');
});

it('bewaart serienummers in de koppelgeschiedenis nieuwste eerst', function () {
    $tenant = displayTenant();
    Tenancy::actAs($tenant->id);
    $point = displayPoint($tenant);

    $code1 = app(IssueClockDisplayPairingCodeAction::class)->handle($point, $tenant->id, null);
    $claim1 = app(SubmitClockDisplayClaimAction::class)->handle($code1, 'AABBCCDDEE01', null);
    app(ConfirmClockDisplayClaimAction::class)->handle($claim1, $tenant->id, null);

    $code2 = app(IssueClockDisplayPairingCodeAction::class)->handle($point->fresh(), $tenant->id, null);
    $claim2 = app(SubmitClockDisplayClaimAction::class)->handle($code2, 'AABBCCDDEE02', null);
    app(ConfirmClockDisplayClaimAction::class)->handle($claim2, $tenant->id, null);

    $history = app(ListClockDisplayPairHistoryAction::class)->handle($point->fresh(), $tenant->id);

    expect($history)->toHaveCount(2)
        ->and($history->pluck('device_hint')->all())->toBe(['AABBCCDDEE02', 'AABBCCDDEE01']);

    $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id]);
    $this->actingAs($admin);

    // De beheerder ziet het gekoppelde scherm, maar niet de koppelgeschiedenis.
    Livewire::test(ClockDisplayPair::class, ['clockPoint' => $point->fresh()])
        ->assertSee('AA:BB:CC:DD:EE:02', false)
        ->assertSee(__('time.clock_displays.linked.serial'), false)
        ->assertDontSee(__('time.clock_displays.history.title'), false)
        ->assertDontSee('AA:BB:CC:DD:EE:01', false);

    // De technieker van WinProx (superuser) wel.
    Livewire::actingAs(User::factory()->superuser()->create())
        ->test(ClockDisplayPair::class, ['clockPoint' => $point->fresh()])
        ->assertSee(__('time.clock_displays.history.title'), false)
        ->assertSee('AA:BB:CC:DD:EE:01', false);
});

it('ontkoppelt een scherm en houdt display_id voor het audit-spoor', function () {
    $tenant = displayTenant();
    Tenancy::actAs($tenant->id);
    $point = displayPoint($tenant);
    $code = app(IssueClockDisplayPairingCodeAction::class)->handle($point, $tenant->id, null);
    $claim = app(SubmitClockDisplayClaimAction::class)->handle($code, 'esp32-aabbcc', null);
    app(ConfirmClockDisplayClaimAction::class)->handle($claim, $tenant->id, null);

    $point->refresh();
    $displayId = $point->display_id;

    app(UnlinkClockPointDisplayAction::class)->handle($point, $tenant->id, null);

    $point->refresh();
    expect($point->hasLinkedDisplay())->toBeFalse()
        ->and($point->display_secret)->toBeNull()
        ->and($point->display_token_hash)->toBeNull()
        ->and($point->display_id)->toBe($displayId);
    expect(AuditLog::where('action', 'clock_point.display_unlinked')->exists())->toBeTrue();
});

it('roteert secret en device-token en maakt het oude toestel onbruikbaar', function () {
    $tenant = displayTenant();
    Tenancy::actAs($tenant->id);
    $point = displayPoint($tenant);
    $code = app(IssueClockDisplayPairingCodeAction::class)->handle($point, $tenant->id, null);
    $claim = app(SubmitClockDisplayClaimAction::class)->handle($code, 'esp32-aabbcc', null);
    $claim = app(ConfirmClockDisplayClaimAction::class)->handle($claim, $tenant->id, null);
    $oldToken = $claim->issued_token;

    $point->refresh();
    $oldSecret = $point->display_secret;
    app(RotateClockPointDisplaySecretAction::class)->handle($point, $tenant->id, null);

    $point->refresh();
    expect($point->display_secret)->not->toBe($oldSecret)
        ->and($point->matchesDisplayToken($oldToken))->toBeFalse();
    expect(AuditLog::where('action', 'clock_point.display_secret_rotated')->exists())->toBeTrue();
});

it('laat verlopen pending-claims expireren via de cleanup en de predicate', function () {
    $tenant = displayTenant();
    Tenancy::actAs($tenant->id);
    $point = displayPoint($tenant);
    $claim = ClockDisplayClaim::factory()->forPoint($point)->create([
        'expires_at' => now()->subMinute(),
    ]);

    // Predicate faalt direct — ook zonder dat de cleanup al liep.
    expect($claim->isPending())->toBeFalse()
        ->and($claim->status)->toBe(ClockDisplayClaimStatus::Pending);

    $expired = app(ExpireClockDisplayClaimsAction::class)->handle();
    expect($expired)->toBe(1)
        ->and($claim->refresh()->status)->toBe(ClockDisplayClaimStatus::Expired);
});

it('stelt max claims per punt per uur in als cooldown', function () {
    $tenant = displayTenant();
    Tenancy::actAs($tenant->id);
    $point = displayPoint($tenant);
    $submit = app(SubmitClockDisplayClaimAction::class);
    $deny = app(DenyClockDisplayClaimAction::class);
    $issue = app(IssueClockDisplayPairingCodeAction::class);

    for ($i = 0; $i < 5; $i++) {
        $code = $issue->handle($point->fresh(), $tenant->id, null);
        $claim = $submit->handle($code, "esp32-000{$i}", null);
        $deny->handle($claim, $tenant->id, null);
    }

    $code = $issue->handle($point->fresh(), $tenant->id, null);
    expect(fn () => $submit->handle($code, 'esp32-0006', null))
        ->toThrow(InvalidArgumentException::class, 'claim_rate_limited');
});

it('lost een dynamische display-token op binnen het venster en blokkeert een verlopen', function () {
    $tenant = displayTenant();
    Tenancy::actAs($tenant->id);
    $point = displayPoint($tenant);
    $code = app(IssueClockDisplayPairingCodeAction::class)->handle($point, $tenant->id, null);
    $claim = app(SubmitClockDisplayClaimAction::class)->handle($code, 'esp32-aabbcc', null);
    app(ConfirmClockDisplayClaimAction::class)->handle($claim, $tenant->id, null);
    $point->refresh();

    $resolver = app(ResolveClockPointPortalTokenAction::class);
    $window = ClockDisplayQr::currentWindow();

    $valid = $point->display_id.ClockDisplayQr::dynFor($point->display_secret, $window);
    expect(strlen($valid))->toBe(ClockDisplayQr::TOKEN_LENGTH)
        ->and($resolver->handle($valid)->status)->toBe(ClockPointPortalTokenResolution::STATUS_CURRENT);

    // Oude firmware toont nog {display_id}{dyn:40} = 64 tekens.
    $legacy = $point->display_id.substr(
        hash_hmac('sha256', 'wpx:'.$window, $point->display_secret), 0, 40);
    expect($resolver->handle($legacy)->status)->toBe(ClockPointPortalTokenResolution::STATUS_CURRENT);

    // ±2 vensters binnen tolerantie (korte klokdrift).
    $prev = $point->display_id.ClockDisplayQr::dynFor($point->display_secret, $window - 2);
    expect($resolver->handle($prev)->status)->toBe(ClockPointPortalTokenResolution::STATUS_CURRENT);

    // Buiten tolerantie (stale foto van het scherm) → blocked, niet notFound.
    $stale = $point->display_id.ClockDisplayQr::dynFor($point->display_secret, $window - 5);
    $resolution = $resolver->handle($stale);
    expect($resolution->status)->toBe(ClockPointPortalTokenResolution::STATUS_BLOCKED)
        ->and($resolution->clockPoint->id)->toBe($point->id);

    // Onbekende display_id → notFound (nieuw én legacy formaat).
    expect($resolver->handle(str_repeat('a', 40))->status)
        ->toBe(ClockPointPortalTokenResolution::STATUS_NOT_FOUND)
        ->and($resolver->handle(str_repeat('a', 64))->status)
        ->toBe(ClockPointPortalTokenResolution::STATUS_NOT_FOUND);

    // Statische QR blijft gewoon werken.
    expect($resolver->handle($point->qr_token)->status)
        ->toBe(ClockPointPortalTokenResolution::STATUS_CURRENT);
});

it('opent het publieke portaal met een geldige dynamische token', function () {
    $tenant = displayTenant();
    Tenancy::actAs($tenant->id);
    $point = displayPoint($tenant);
    $code = app(IssueClockDisplayPairingCodeAction::class)->handle($point, $tenant->id, null);
    $claim = app(SubmitClockDisplayClaimAction::class)->handle($code, 'esp32-aabbcc', null);
    app(ConfirmClockDisplayClaimAction::class)->handle($claim, $tenant->id, null);
    $point->refresh();

    $token = $point->display_id.ClockDisplayQr::dynFor($point->display_secret, ClockDisplayQr::currentWindow());
    $this->withHeader('User-Agent', 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Mobile/15E148 Safari/604.1')
        ->get('/time/'.$token)
        ->assertOk()
        ->assertDontSee(__('time.portal.desktop.title'), false);
});

it('behandelt de claim- en status-endpoints end-to-end', function () {
    $tenant = displayTenant();
    Tenancy::actAs($tenant->id);
    $point = displayPoint($tenant);
    $code = app(IssueClockDisplayPairingCodeAction::class)->handle($point, $tenant->id, null);
    Tenancy::forget();

    $formatted = substr($code, 0, 4).'-'.substr($code, 4);
    $this->postJson('/api/v1/time/clock-displays/claim', [
        'code' => $formatted,
        'device_hint' => 'esp32-aabbcc',
    ])->assertCreated()->assertJsonPath('status', 'pending');

    $claim = ClockDisplayClaim::where('clock_point_id', $point->id)->sole();

    $this->getJson('/api/v1/time/clock-displays/claim-status/'.$claim->claim_token)
        ->assertOk()->assertJsonPath('status', 'pending');

    Tenancy::actAs($tenant->id);
    app(ConfirmClockDisplayClaimAction::class)->handle($claim, $tenant->id, null);
    Tenancy::forget();

    $status = $this->getJson('/api/v1/time/clock-displays/claim-status/'.$claim->claim_token)
        ->assertOk()
        ->assertJsonPath('status', 'confirmed')
        ->assertJsonStructure(['device_token', 'display_id', 'display_secret', 'server_time', 'portal_url_template'])
        ->json();

    $this->getJson('/api/v1/time/clock-displays/ping')
        ->assertUnauthorized();

    $ping = $this->getJson('/api/v1/time/clock-displays/ping', [
        'X-WinProx-Clock-Key' => $status['device_token'],
    ])->assertOk()->assertJsonPath('state', 'active')->json();

    expect($ping['server_time'])->not->toBeNull()
        ->and($ping['rotation_seconds'])->toBe(30);

    $point->refresh();
    expect($point->display_last_seen_at)->not->toBeNull();
});

it('geeft 404 op de koppelroute voor een Checkmate-tenant', function () {
    $tenant = Tenant::factory()->create([
        'has_time_module' => true,
        'checkmate_mode' => true,
    ]);
    $point = displayPoint($tenant);
    $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id]);

    $this->actingAs($admin)
        ->get(route('time.clock-displays.pair', $point))
        ->assertNotFound();

    // Een gewone tenant kan er wél bij.
    $normal = displayTenant();
    $point2 = displayPoint($normal);
    $admin2 = User::factory()->admin()->create(['tenant_id' => $normal->id]);
    $this->actingAs($admin2)
        ->get(route('time.clock-displays.pair', $point2))
        ->assertOk();
});

it('bewaart aan-uren en stuurt ze mee in de ping-config', function () {
    $tenant = displayTenant();
    Tenancy::actAs($tenant->id);
    $point = displayPoint($tenant);
    linkDisplay($point);
    $point->refresh();
    $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id]);

    app(UpdateClockDisplayScheduleAction::class)
        ->handle($point, $tenant->id, $admin->id, '06:00', '19:00');

    $point->refresh();
    expect(substr((string) $point->display_on_from, 0, 5))->toBe('06:00')
        ->and(substr((string) $point->display_on_until, 0, 5))->toBe('19:00');
    expect(AuditLog::where('action', 'clock_point.display_schedule_updated')->exists())->toBeTrue();

    // Één open uiteinde is ongeldig.
    expect(fn () => app(UpdateClockDisplayScheduleAction::class)
        ->handle($point, $tenant->id, $admin->id, '06:00', null))
        ->toThrow(InvalidArgumentException::class, 'schedule_incomplete');

    // Leeg/leeg = weer altijd aan.
    app(UpdateClockDisplayScheduleAction::class)
        ->handle($point, $tenant->id, $admin->id, null, null);
    expect($point->refresh()->display_on_from)->toBeNull();

    // Ping: gekoppeld scherm krijgt de velden mee.
    $code = app(IssueClockDisplayPairingCodeAction::class)->handle($point, $tenant->id, null);
    $claim = app(SubmitClockDisplayClaimAction::class)->handle($code, 'esp32-aabbcc', null);
    app(ConfirmClockDisplayClaimAction::class)->handle($claim, $tenant->id, null);
    Tenancy::forget();

    app(UpdateClockDisplayScheduleAction::class)
        ->handle($point->fresh(), $tenant->id, $admin->id, '06:00', '19:00');
    $token = $claim->fresh()->issued_token;

    $this->getJson('/api/v1/time/clock-displays/ping', [
        'X-WinProx-Clock-Key' => $token,
    ])->assertOk()
        ->assertJsonPath('display_on_from', '06:00')
        ->assertJsonPath('display_on_until', '19:00');
});

it('zet het geluid van het scherm uit en stuurt dat mee in de ping-config', function () {
    $tenant = displayTenant();
    Tenancy::actAs($tenant->id);
    $point = displayPoint($tenant);
    $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id]);
    $token = linkDisplay($point);

    // Standaard aan.
    expect($point->refresh()->display_sound_enabled)->toBeTrue();
    $this->getJson('/api/v1/time/clock-displays/ping', ['X-WinProx-Clock-Key' => $token])
        ->assertOk()
        ->assertJsonPath('sound_enabled', true);

    // Schakelaar op de Scherm-pagina bewaart meteen.
    Livewire::actingAs($admin)
        ->test(ClockDisplayPair::class, ['clockPoint' => $point])
        ->assertSet('displaySoundEnabled', true)
        ->set('displaySoundEnabled', false)
        ->assertSee(__('time.clock_displays.sound.saved'));

    expect($point->refresh()->display_sound_enabled)->toBeFalse();
    expect(AuditLog::where('action', 'clock_point.display_sound_updated')->exists())->toBeTrue();

    $this->getJson('/api/v1/time/clock-displays/ping', ['X-WinProx-Clock-Key' => $token])
        ->assertOk()
        ->assertJsonPath('sound_enabled', false);

    // Ander tenant-id wordt geweigerd.
    expect(fn () => app(UpdateClockDisplaySoundAction::class)
        ->handle($point, $tenant->id + 1, $admin->id, true))
        ->toThrow(InvalidArgumentException::class, 'tenant_mismatch');
});

it('toont een vertaalde melding bij een half ingevuld schermuren-paar', function () {
    $tenant = displayTenant();
    Tenancy::actAs($tenant->id);
    $point = displayPoint($tenant);
    linkDisplay($point);
    $point->refresh();
    $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id]);

    $expected = str_replace(':values', __('time.clock_displays.schedule.until'), __('validation.required_with'));

    Livewire::actingAs($admin)
        ->test(ClockDisplayPair::class, ['clockPoint' => $point])
        ->set('displayOnUntil', '19:00')
        ->call('saveSchedule')
        ->assertHasErrors('displayOnFrom')
        ->assertSee($expected)
        ->assertDontSee('validation.required_with', false);
});

it('bewaart max. 2 album-vensters en weigert een half paar', function () {
    $tenant = displayTenant();
    Tenancy::actAs($tenant->id);
    $point = displayPoint($tenant);
    linkDisplay($point);
    $point->refresh();
    $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id]);

    $windows = app(UpdateClockDisplayAlbumWindowsAction::class);
    $windows->handle($point, $tenant->id, $admin->id, '09:00', '12:00', '14:00', '17:00');

    $point->refresh();
    expect(substr((string) $point->album1_from, 0, 5))->toBe('09:00')
        ->and(substr((string) $point->album2_until, 0, 5))->toBe('17:00');
    expect(AuditLog::where('action', 'clock_point.album_windows_updated')->exists())->toBeTrue();

    expect(fn () => $windows->handle($point, $tenant->id, $admin->id, '09:00', null, null, null))
        ->toThrow(InvalidArgumentException::class, 'album_windows_incomplete');
    expect(fn () => $windows->handle($point, $tenant->id, $admin->id, null, null, null, '17:00'))
        ->toThrow(InvalidArgumentException::class, 'album_windows_incomplete');

    // Venster wissen: beide leeg per paar mag.
    $windows->handle($point, $tenant->id, $admin->id, null, null, null, null);
    expect($point->refresh()->album1_from)->toBeNull();
});

it('weigert album-vensters buiten de schermuren', function () {
    $tenant = displayTenant();
    Tenancy::actAs($tenant->id);
    $point = displayPoint($tenant);
    linkDisplay($point);
    $point->refresh();
    $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id]);
    $windows = app(UpdateClockDisplayAlbumWindowsAction::class);
    $schedule = app(UpdateClockDisplayScheduleAction::class);

    // Schermuren 08:00–18:00: venster erbinnen mag, erbuiten niet.
    $schedule->handle($point, $tenant->id, $admin->id, '08:00', '18:00');
    $windows->handle($point->fresh(), $tenant->id, $admin->id, '08:00', '18:00', null, null);
    expect(substr((string) $point->fresh()->album1_from, 0, 5))->toBe('08:00');

    expect(fn () => $windows->handle($point->fresh(), $tenant->id, $admin->id, '07:00', '12:00', null, null))
        ->toThrow(InvalidArgumentException::class, 'album_outside_schedule');
    expect(fn () => $windows->handle($point->fresh(), $tenant->id, $admin->id, '12:00', '19:00', null, null))
        ->toThrow(InvalidArgumentException::class, 'album_outside_schedule');
    // Over middernacht terwijl het scherm niet over middernacht aan is.
    expect(fn () => $windows->handle($point->fresh(), $tenant->id, $admin->id, '17:00', '09:00', null, null))
        ->toThrow(InvalidArgumentException::class, 'album_outside_schedule');

    // Nachtscherm 22:00–06:00: nachtalbum 23:00–05:00 mag, dagalbum niet.
    $schedule->handle($point->fresh(), $tenant->id, $admin->id, '22:00', '06:00');
    $windows->handle($point->fresh(), $tenant->id, $admin->id, '23:00', '05:00', null, null);
    expect(substr((string) $point->fresh()->album1_from, 0, 5))->toBe('23:00');
    expect(fn () => $windows->handle($point->fresh(), $tenant->id, $admin->id, '10:00', '12:00', null, null))
        ->toThrow(InvalidArgumentException::class, 'album_outside_schedule');
    expect(fn () => $windows->handle($point->fresh(), $tenant->id, $admin->id, '05:00', '23:00', null, null))
        ->toThrow(InvalidArgumentException::class, 'album_outside_schedule');

    // Altijd aan = geen grens.
    $schedule->handle($point->fresh(), $tenant->id, $admin->id, null, null);
    $windows->handle($point->fresh(), $tenant->id, $admin->id, '22:00', '07:00', null, null);
    expect(substr((string) $point->fresh()->album1_from, 0, 5))->toBe('22:00');
});

it('bewaart de album-modus en weigert een ongeldige', function () {
    $tenant = displayTenant();
    Tenancy::actAs($tenant->id);
    $point = displayPoint($tenant);
    $token = linkDisplay($point);
    $point->refresh();
    $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id]);

    // Nieuw clock point: geen rust-scherm, de QR-code blijft staan.
    expect($point->refresh()->album_mode)->toBe('none');
    Livewire::actingAs($admin)
        ->test(ClockDisplayPair::class, ['clockPoint' => $point])
        ->assertSet('albumMode', 'none');

    $windows = app(UpdateClockDisplayAlbumWindowsAction::class);
    $windows->handle($point, $tenant->id, $admin->id, null, null, null, null, 'clock');
    expect($point->refresh()->album_mode)->toBe('clock');

    $windows->handle($point, $tenant->id, $admin->id, null, null, null, null, 'flipclock');
    expect($point->refresh()->album_mode)->toBe('flipclock');

    // Zwart scherm: de keuze gaat mee naar het scherm in de ping.
    $windows->handle($point, $tenant->id, $admin->id, '12:00', '13:00', null, null, 'black');
    expect($point->refresh()->album_mode)->toBe('black');
    Tenancy::forget();
    $this->getJson('/api/v1/time/clock-displays/ping', ['X-WinProx-Clock-Key' => $token])
        ->assertOk()
        ->assertJsonPath('album.mode', 'black')
        ->assertJsonPath('album.windows.0', ['12:00', '13:00']);

    Tenancy::actAs($tenant->id);
    $windows->handle($point->fresh(), $tenant->id, $admin->id, '12:00', '13:00', null, null, 'sense');
    expect($point->refresh()->album_mode)->toBe('sense');
    Tenancy::forget();
    $this->getJson('/api/v1/time/clock-displays/ping', ['X-WinProx-Clock-Key' => $token])
        ->assertOk()
        ->assertJsonPath('album.mode', 'sense');

    expect(fn () => $windows->handle($point, $tenant->id, $admin->id, null, null, null, null, 'banana'))
        ->toThrow(InvalidArgumentException::class, 'album_mode_invalid');
});

it('bewaart de album-weekdagen als bitmask en weigert buiten 0-127', function () {
    $tenant = displayTenant();
    Tenancy::actAs($tenant->id);
    $point = displayPoint($tenant);
    linkDisplay($point);
    $point->refresh();
    $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id]);

    // Nieuw punt: default ma–vr (bit 0=ma … bit 6=zo) → 31.
    expect($point->refresh()->album_days)->toBe(31);

    $windows = app(UpdateClockDisplayAlbumWindowsAction::class);
    // Alleen ma + wo + vr aan → bits 0,2,4 = 21; weekend + di/do uit.
    $windows->handle($point, $tenant->id, $admin->id, '09:00', '12:00', null, null, 'photos', 21);
    expect($point->refresh()->album_days)->toBe(21);

    // Alles afvinken mag expliciet (rust-scherm dan nooit actief).
    $windows->handle($point, $tenant->id, $admin->id, '09:00', '12:00', null, null, 'photos', 0);
    expect($point->refresh()->album_days)->toBe(0);

    expect(fn () => $windows->handle($point, $tenant->id, $admin->id, null, null, null, null, 'photos', 128))
        ->toThrow(InvalidArgumentException::class, 'album_days_invalid');
    expect(fn () => $windows->handle($point, $tenant->id, $admin->id, null, null, null, null, 'photos', -1))
        ->toThrow(InvalidArgumentException::class, 'album_days_invalid');
});

it('uploadt, ordent en verwijdert album-foto\'s met audit', function () {
    Storage::fake('public');
    $tenant = displayTenant();
    Tenancy::actAs($tenant->id);
    $point = displayPoint($tenant);
    linkDisplay($point);
    $point->refresh();
    $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id]);

    $upload = app(UploadClockDisplayImageAction::class);
    $local = $upload->handle(fakeAlbumFile(), $point, $tenant->id, $admin->id);
    $global = $upload->handle(fakeAlbumFile('shared.jpg'), null, $tenant->id, $admin->id);

    expect($local->clock_point_id)->toBe($point->id)
        ->and($global->clock_point_id)->toBeNull()
        ->and($local->tenant_id)->toBe($tenant->id)
        ->and(Storage::disk('public')->exists($local->path))->toBeTrue();
    expect(AuditLog::where('action', 'clock_display.image_uploaded')->count())->toBe(2);

    // queryForPoint: eigen + globale, niet van andere punten/tenants.
    $otherPoint = displayPoint($tenant);
    linkDisplay($otherPoint);
    $otherPoint->refresh();
    $otherLocal = $upload->handle(fakeAlbumFile('other.jpg'), $otherPoint, $tenant->id, $admin->id);
    $foreign = displayTenant();
    $foreignImg = $upload->handle(fakeAlbumFile('foreign.jpg'), null, $foreign->id, $admin->id);

    $ids = ClockDisplayImage::queryForPoint($point->fresh())->pluck('id');
    expect($ids)->toContain($local->id)
        ->toContain($global->id)
        ->not->toContain($otherLocal->id)
        ->not->toContain($foreignImg->id);

    // Delete verwijdert rij én bestand.
    app(DeleteClockDisplayImageAction::class)->handle($local->fresh(), $tenant->id, $admin->id);
    expect(ClockDisplayImage::find($local->id))->toBeNull()
        ->and(Storage::disk('public')->exists($local->path))->toBeFalse();
    expect(AuditLog::where('action', 'clock_display.image_deleted')->exists())->toBeTrue();

    // Tenant-mismatch wordt geweigerd.
    expect(fn () => app(UploadClockDisplayImageAction::class)
        ->handle(fakeAlbumFile(), $point, $foreign->id, $admin->id))
        ->toThrow(InvalidArgumentException::class, 'tenant_mismatch');
});

it('toont een screensaverfoto van één klok ook op de andere klokken', function () {
    Storage::fake('public');
    $tenant = displayTenant();
    Tenancy::actAs($tenant->id);
    $point = displayPoint($tenant);
    $other = displayPoint($tenant);
    $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id]);
    $token = linkDisplay($other);

    Livewire::actingAs($admin)
        ->test(ClockDisplayPair::class, ['clockPoint' => $point])
        ->set('albumGlobal', true)
        ->set('albumPhoto', fakeAlbumFile('shared.jpg'))
        ->assertHasNoErrors();

    $image = ClockDisplayImage::query()->where('tenant_id', $tenant->id)->sole();
    expect($image->clock_point_id)->toBeNull()
        ->and($image->screen_id)->toBeNull();

    Tenancy::forget();

    $this->getJson('/api/v1/time/clock-displays/ping', [
        'X-WinProx-Clock-Key' => $token,
    ])->assertOk()
        ->assertJsonPath('album.images.0.id', $image->id);
});

it('beperkt het album tot '.ClockDisplayImage::MAX_PER_SCOPE.' foto\'s per scope', function () {
    Storage::fake('public');
    $tenant = displayTenant();
    Tenancy::actAs($tenant->id);
    $point = displayPoint($tenant);
    linkDisplay($point);
    $point->refresh();
    $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id]);

    $upload = app(UploadClockDisplayImageAction::class);
    for ($i = 0; $i < ClockDisplayImage::MAX_PER_SCOPE; $i++) {
        $upload->handle(fakeAlbumFile("p{$i}.jpg"), $point, $tenant->id, $admin->id);
    }

    expect(fn () => $upload->handle(fakeAlbumFile('overflow.jpg'), $point, $tenant->id, $admin->id))
        ->toThrow(InvalidArgumentException::class, 'album_full');
});

it('stuurt het album-manifest mee in de ping en past de versie aan', function () {
    Storage::fake('public');
    $tenant = displayTenant();
    Tenancy::actAs($tenant->id);
    $point = displayPoint($tenant);
    $token = linkDisplay($point);
    $point->refresh();
    $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id]);

    app(UpdateClockDisplayAlbumWindowsAction::class)
        ->handle($point, $tenant->id, $admin->id, '09:00', '12:00', null, null);
    $local = app(UploadClockDisplayImageAction::class)
        ->handle(fakeAlbumFile(), $point, $tenant->id, $admin->id);
    $global = app(UploadClockDisplayImageAction::class)
        ->handle(fakeAlbumFile('shared.jpg'), null, $tenant->id, $admin->id);

    // Andere tenant: globale foto mag NIET lekken.
    $foreign = displayTenant();
    app(UploadClockDisplayImageAction::class)
        ->handle(fakeAlbumFile('foreign.jpg'), null, $foreign->id, $admin->id);

    Tenancy::forget(); // device-context: geen tenant-scope

    $album = $this->getJson('/api/v1/time/clock-displays/ping', [
        'X-WinProx-Clock-Key' => $token,
    ])->assertOk()->assertJsonStructure([
        'album' => ['version', 'mode', 'windows', 'days', 'images'],
    ])->json('album');

    expect($album['mode'])->toBe('photos');
    expect($album['days'])->toBe(31);
    expect($album['windows'])->toBe([['09:00', '12:00']]);
    $ids = collect($album['images'])->pluck('id');
    expect($ids)->toContain($local->id)->toContain($global->id)->toHaveCount(2);
    expect($album['version'])->not->toBeNull();

    // Wijziging → nieuwe versie.
    app(DeleteClockDisplayImageAction::class)->handle($local->fresh(), $tenant->id, $admin->id);
    $album2 = $this->getJson('/api/v1/time/clock-displays/ping', [
        'X-WinProx-Clock-Key' => $token,
    ])->assertOk()->json('album');
    expect($album2['version'])->not->toBe($album['version']);
    expect(collect($album2['images'])->pluck('id'))->not->toContain($local->id);
});

it('bewaart een Sense-meting van het klokscherm wanneer Sense aan staat', function () {
    $tenant = displayTenant();
    Tenancy::actAs($tenant->id);
    $point = displayPoint($tenant);
    $token = linkDisplay($point);

    $this->postJson('/api/v1/time/clock-displays/sense', [
        'temperature' => 21.8,
        'humidity' => 48,
        'co2' => 642,
        'voc' => 95,
        'recorded_at' => '2026-11-27T16:00:00Z',
    ], ['X-WinProx-Clock-Key' => $token])->assertNotFound();

    $this->getJson('/api/v1/time/clock-displays/ping', [
        'X-WinProx-Clock-Key' => $token,
    ])->assertOk()->assertJsonPath('sense.enabled', false);

    $screen = app(EnsureClockScreenAction::class)->handle($point->fresh());
    app(EnableSenseOnScreenAction::class)->handle($screen, $tenant->id, null);

    $this->getJson('/api/v1/time/clock-displays/ping', [
        'X-WinProx-Clock-Key' => $token,
    ])->assertOk()
        ->assertJsonPath('sense.enabled', true)
        ->assertJsonPath('sense.locale', 'nl')
        ->assertJsonPath('sense.words.cold', 'Te koud')
        ->assertJsonPath('sense.words.optimal', 'Optimaal')
        ->assertJsonPath('sense.words.pure', 'Zuiver')
        ->assertJsonPath('sense.temperature_offset', -1)
        ->assertJsonPath('sense.humidity_offset', 4);

    $screen->refresh();
    $correct = app(\App\Actions\Sense\UpdateSenseCorrectionAction::class);
    $correct->handle($screen->sensePoint, 'temperature', '-1.5', $tenant->id, null);
    $correct->handle($screen->sensePoint->fresh(), 'humidity', '2.5', $tenant->id, null);
    $this->getJson('/api/v1/time/clock-displays/ping', [
        'X-WinProx-Clock-Key' => $token,
    ])->assertOk()
        ->assertJsonPath('sense.temperature_offset', -1.5)
        ->assertJsonPath('sense.humidity_offset', 2.5);

    $screen->refresh();
    app(UpdateSenseDisplayLocaleAction::class)
        ->handle($screen->sensePoint, 'fr', $tenant->id, null);

    $this->getJson('/api/v1/time/clock-displays/ping', [
        'X-WinProx-Clock-Key' => $token,
    ])->assertOk()
        ->assertJsonPath('sense.locale', 'fr')
        ->assertJsonPath('sense.words.cold', 'Trop froid')
        ->assertJsonPath('sense.words.high', 'Élevé');

    $this->postJson('/api/v1/time/clock-displays/sense', [
        'temperature' => 21.8,
        'humidity' => 48,
        'co2' => 642,
        'voc' => 95,
        'recorded_at' => '2026-11-27T16:00:00Z',
    ], ['X-WinProx-Clock-Key' => $token])
        ->assertCreated()
        ->assertJsonPath('created', true);

    $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id]);
    $this->actingAs($admin);
    Livewire::test(ClockDisplayPair::class, ['clockPoint' => $point->fresh()])
        ->assertSee(__('screen.sense.language'))
        ->call('saveSenseLocale', 'fr');
    expect($screen->fresh()->sensePoint->display_locale)->toBe('fr');

    $point = $screen->fresh()->sensePoint;
    expect($point)->not->toBeNull()
        ->and((float) $point->last_temperature)->toBe(21.8)
        ->and((int) $point->last_co2)->toBe(642)
        ->and((int) $point->last_voc)->toBe(95);
});

it('bewaart geen Sense-meting buiten de schermuren van het klokscherm', function () {
    $tenant = displayTenant();
    Tenancy::actAs($tenant->id);
    $point = displayPoint($tenant);
    $token = linkDisplay($point);
    $screen = app(EnsureClockScreenAction::class)->handle($point->fresh());
    app(EnableSenseOnScreenAction::class)->handle($screen, $tenant->id, null);
    $point->forceFill(['display_on_from' => '07:00', 'display_on_until' => '19:00'])->save();

    $reading = fn (string $at) => [
        'temperature' => 20.5,
        'humidity' => 50,
        'co2' => 600,
        'voc' => 90,
        'recorded_at' => $at,
    ];

    // 22:30 UTC = 23:30 in Brussel: scherm uit, niets bewaren, wel 200 (geen herhaling).
    $this->postJson('/api/v1/time/clock-displays/sense', $reading('2026-11-27T22:30:00Z'),
        ['X-WinProx-Clock-Key' => $token])
        ->assertOk()
        ->assertJsonPath('created', false)
        ->assertJsonPath('skipped', 'outside_display_hours');
    expect(\App\Models\SenseReading::query()->count())->toBe(0);

    // 05:30 UTC = 06:30 in Brussel: nog voor het begin.
    $this->postJson('/api/v1/time/clock-displays/sense', $reading('2026-11-28T05:30:00Z'),
        ['X-WinProx-Clock-Key' => $token])
        ->assertJsonPath('skipped', 'outside_display_hours');

    // 06:00 UTC = 07:00 in Brussel: scherm aan, meting bewaard.
    $this->postJson('/api/v1/time/clock-displays/sense', $reading('2026-11-28T06:00:00Z'),
        ['X-WinProx-Clock-Key' => $token])
        ->assertCreated();
    expect(\App\Models\SenseReading::query()->count())->toBe(1);
    $stored = \App\Models\SenseReading::query()->first();
    expect($stored)->not->toBeNull()
        ->and($stored->recorded_at->format('Y-m-d H:i'))->toBe('2026-11-28 07:00')
        ->and(\App\Support\Sense\SenseReadingLine::text($stored))->toContain('28-11-2026 07:00');

    $this->postJson('/api/v1/time/clock-displays/sense', $reading('2026-11-28T06:00:00Z'),
        ['X-WinProx-Clock-Key' => $token])
        ->assertOk()
        ->assertJsonPath('created', false);
    expect(\App\Models\SenseReading::query()->count())->toBe(1);

    // Zonder schermuren (altijd aan) blijft alles bewaard, ook 's nachts.
    $point->forceFill(['display_on_from' => null, 'display_on_until' => null])->save();
    $this->postJson('/api/v1/time/clock-displays/sense', $reading('2026-11-28T01:00:00Z'),
        ['X-WinProx-Clock-Key' => $token])
        ->assertCreated();

    // Zomer: 10:04 UTC is 12:04 in Brussel, niet het kale UTC-uur.
    $this->postJson('/api/v1/time/clock-displays/sense', $reading('2026-07-01T10:04:00Z'),
        ['X-WinProx-Clock-Key' => $token])
        ->assertCreated();
    $summer = \App\Models\SenseReading::query()->orderByDesc('id')->first();
    expect($summer)->not->toBeNull()
        ->and($summer->recorded_at->format('Y-m-d H:i'))->toBe('2026-07-01 12:04');
});

it('bladert bovenaan tussen de scherminstellingen van clock points', function () {
    $tenant = displayTenant();
    $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id]);
    $employee = User::factory()->employee()->create(['tenant_id' => $tenant->id]);
    Tenancy::actAs($tenant->id);
    $here = Location::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Hoofdgebouw']);
    $away = Location::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Tuin']);
    $employee->locations()->attach($here->id);
    $first = ClockPoint::factory()->forLocation($here)->create(['name' => 'Alfa', 'sort_order' => 1]);
    $second = ClockPoint::factory()->forLocation($here)->create(['name' => 'Beta', 'sort_order' => 2]);
    $other = ClockPoint::factory()->forLocation($away)->create(['name' => 'Gamma', 'sort_order' => 3]);

    $this->actingAs($admin)
        ->get(route('time.clock-displays.pair', $second))
        ->assertOk()
        ->assertSee(__('time.clock_displays.title', ['name' => 'Beta']), false)
        ->assertSee('images/icons/screens.png', false)
        ->assertSee(route('time.clock-displays.pair', $first), false)
        ->assertSee(route('time.clock-displays.pair', $other), false);

    $this->actingAs($employee)
        ->get(route('time.clock-displays.pair', $second))
        ->assertOk()
        ->assertSee(route('time.clock-displays.pair', $first), false)
        ->assertDontSee(route('time.clock-displays.pair', $other), false);

    $this->actingAs($employee)
        ->get(route('time.clock-displays.pair', $other))
        ->assertForbidden();
});

it('toont de diavoorstelling als niet beschikbaar zolang de UI-vlag uit staat', function () {
    $tenant = displayTenant();
    Tenancy::actAs($tenant->id);
    $point = displayPoint($tenant);
    linkDisplay($point);
    $point->refresh();
    $admin = User::factory()->admin()->create(['tenant_id' => $tenant->id]);
    $unavailable = __('time.clock_displays.album.mode_photos').' ('.__('time.clock_displays.album.mode_unavailable').')';

    config(['screens.slideshow_ui' => false]);
    Livewire::actingAs($admin)
        ->test(ClockDisplayPair::class, ['clockPoint' => $point])
        ->assertSeeHtml('<option value="photos" disabled>')
        ->assertSee($unavailable, false)
        ->assertDontSeeHtml('id="albumPhotoInput"');

    // Een scherm dat al op 'photos' staat, houdt die keuze zichtbaar en werkend.
    $point->forceFill(['album_mode' => 'photos'])->save();
    Livewire::actingAs($admin)
        ->test(ClockDisplayPair::class, ['clockPoint' => $point->fresh()])
        ->assertSet('albumMode', 'photos')
        ->assertSeeHtml('<option value="photos">')
        ->assertDontSeeHtml('<option value="photos" disabled>')
        ->assertDontSeeHtml('id="albumPhotoInput"');

    // Vlag aan: beheer van schermfoto's is terug.
    config(['screens.slideshow_ui' => true]);
    Livewire::actingAs($admin)
        ->test(ClockDisplayPair::class, ['clockPoint' => $point->fresh()])
        ->assertSeeHtml('id="albumPhotoInput"')
        ->assertDontSee($unavailable, false);
});
