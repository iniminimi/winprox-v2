<?php

declare(strict_types=1);

use App\Actions\Ops\RecordHardwareDevicePingAction;
use App\Actions\Ota\ListOtaOverviewAction;
use App\Actions\Ota\RecordDeviceOtaReportAction;
use App\Actions\Ota\StopFirmwareRolloutAction;
use App\Actions\Ota\StoreFirmwareReleaseAction;
use App\Data\Ota\StoreFirmwareReleaseData;
use App\Enums\FirmwareRolloutStatus;
use App\Enums\HardwareDeviceType;
use App\Enums\OtaDeviceState;
use App\Livewire\Platform\FirmwareUpdates;
use App\Models\AuditLog;
use App\Models\FirmwareRelease;
use App\Models\FirmwareRollout;
use App\Models\HardwareDevice;
use App\Models\PlatformOtaSetting;
use App\Models\User;
use App\Support\Ops\FlashLayout;
use App\Support\Ota\FirmwareImage;
use App\Support\Tenancy;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/** Nep-firmware met esp_app_desc op 0x20 (zelfde indeling als een echte ESP32-build). */
function otaImage(string $project, string $version): string
{
    $bytes = str_repeat("\0", 4096);
    $bytes[0] = "\xE9";
    $desc = pack('V', 0xABCD5432).str_repeat("\0", 12).str_pad($version, 32, "\0").str_pad($project, 32, "\0");

    return substr_replace($bytes, $desc, 0x20, strlen($desc));
}

/*
 * Vaste testsleutels (P-256), alleen voor deze tests: openssl_pkey_new werkt op
 * Windows niet zonder openssl.cnf. De echte privésleutel staat nooit in git.
 */
const OTA_TEST_KEY = '-----BEGIN PRIVATE KEY-----
'
    .'MIGHAgEAMBMGByqGSM49AgEGCCqGSM49AwEHBG0wawIBAQQgaOMRz+fZsItKf33I
'
    .'cOqPcZ54XnN6rs9IBmNxx3hE4mShRANCAARWw6mq9lHjJep9NkAnNYdXZ3MWvQkO
'
    .'6eLg7IKRFSpuXNiswU1dp2GmmR8yQApqcdUSfLAD+n8aTa4PP5LcDdqL
'
    .'-----END PRIVATE KEY-----
';
const OTA_OTHER_KEY = '-----BEGIN PRIVATE KEY-----
'
    .'MIGHAgEAMBMGByqGSM49AgEGCCqGSM49AwEHBG0wawIBAQQghasA3dud7GO1W2nL
'
    .'UeodscpWLw3+nIp7VAtzZ5X8ae2hRANCAAS8TwwlxYW9oRRiwvTWx5e9ffv97NP1
'
    .'SmKhhBK02fy51KIhjcU2AuANkwmC6EBSfus1iQMf4EOi0Ftbjc2EH1Ve
'
    .'-----END PRIVATE KEY-----
';

/** Testsleutel; de publieke helft gaat in config('ota.public_key'). */
function otaKey(): OpenSSLAsymmetricKey
{
    $key = openssl_pkey_get_private(OTA_TEST_KEY);
    config(['ota.public_key' => openssl_pkey_get_details($key)['key']]);

    return $key;
}

function otaSign(string $bytes, OpenSSLAsymmetricKey $key): string
{
    openssl_sign($bytes, $signature, $key, OPENSSL_ALGO_SHA256);

    return base64_encode($signature);
}

/** Inhoud van handtekening.json zoals scripts/sign_release.py die schrijft (met getekend bewijs). */
function otaManifest(string $bytes, OpenSSLAsymmetricKey $key, string $variant = 'd1s', string $version = 'abc1234', string $evidence = 'toesteltest GROEN 13/13'): array
{
    $sha256 = hash('sha256', $bytes);

    return [
        'variant' => $variant,
        'version' => $version,
        'size' => strlen($bytes),
        'sha256' => $sha256,
        'sig' => otaSign($bytes, $key),
        'bewijs' => $evidence,
        'bewijs_sig' => otaSign(FirmwareImage::evidenceMessage($variant, $version, $sha256, $evidence), $key),
    ];
}

function otaData(string $bytes, OpenSSLAsymmetricKey $key, string $variant = 'd1s', string $version = 'abc1234'): StoreFirmwareReleaseData
{
    return StoreFirmwareReleaseData::fromManifest(otaManifest($bytes, $key, $variant, $version));
}

function otaRelease(string $version = 'abc1234'): FirmwareRelease
{
    $key = otaKey();
    $bytes = otaImage('winprox-d1s', $version);

    return app(StoreFirmwareReleaseAction::class)->handle(otaData($bytes, $key, 'd1s', $version), $bytes, User::factory()->superuser()->create()->id);
}

/** Prikklok in de inventaris met OTA-firmware, plus de sleutel om te pingen. */
function otaClock(string $mac = 'AABBCCDDEE10'): array
{
    $device = HardwareDevice::factory()->create([
        'type' => HardwareDeviceType::ClockDisplay->value,
        'serial_number' => 'CLK-OTA-'.$mac,
        'mac' => $mac,
        'firmware_version' => 'old1234',
        'ota_variant' => 'd1s',
        'ota_slot' => 'ota_0',
    ]);
    $tenant = displayTenant();
    Tenancy::actAs($tenant->id);
    $token = linkDisplay(displayPoint($tenant));
    Tenancy::forget();

    return [$device, $token];
}

function otaRollout(FirmwareRelease $release, HardwareDevice $device): FirmwareRollout
{
    $rollout = FirmwareRollout::query()->create(['firmware_release_id' => $release->id, 'status' => 'active']);
    $device->forceFill(['ota_rollout_id' => $rollout->id, 'ota_state' => OtaDeviceState::Waiting->value])->save();

    return $rollout;
}

beforeEach(function () {
    Storage::fake('local');
    RecordDeviceOtaReportAction::forgetColumnCheck();
    RecordHardwareDevicePingAction::forgetColumnCheck();
});

it('leest de flash-adressen uit flash.json, anders de oude indeling, nooit 0xE000', function () {
    $dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wpx-flash-'.uniqid();
    mkdir($dir);
    foreach (['bootloader', 'partitions', 'boot_app0', 'firmware'] as $name) {
        file_put_contents($dir.DIRECTORY_SEPARATOR.$name.'.bin', 'x');
    }
    $boot = $dir.DIRECTORY_SEPARATOR.'bootloader.bin';
    $part = $dir.DIRECTORY_SEPARATOR.'partitions.bin';
    $fw = $dir.DIRECTORY_SEPARATOR.'firmware.bin';

    expect(array_column(FlashLayout::images($boot, $part, $fw), 'offset'))->toBe(['0x0000', '0x8000', '0x10000']);

    file_put_contents($dir.DIRECTORY_SEPARATOR.'flash.json', json_encode([
        'bootloader' => '0x0', 'partitions' => '0x8000', 'boot_app0' => '0x10000', 'firmware' => '0x20000',
    ]));
    $images = FlashLayout::images($boot, $part, $fw);
    expect(array_column($images, 'offset'))->toBe(['0x0', '0x8000', '0x10000', '0x20000'])
        ->and(basename($images[2]['path']))->toBe('boot_app0.bin');

    file_put_contents($dir.DIRECTORY_SEPARATOR.'flash.json', json_encode([
        'bootloader' => '0x0', 'partitions' => '0x8000', 'boot_app0' => '0xE000', 'firmware' => '0x10000',
    ]));
    expect(FlashLayout::images($boot, $part, $fw))->toBeNull();
});

it('bewaart alleen een correct ondertekende release van de juiste variant', function () {
    $key = otaKey();
    $actor = User::factory()->superuser()->create();
    $store = app(StoreFirmwareReleaseAction::class);
    $bytes = otaImage('winprox-d1s', 'abc1234');

    $release = $store->handle(otaData($bytes, $key), $bytes, $actor->id);
    expect($release->version)->toBe('abc1234')
        ->and(Storage::disk('local')->get($release->path))->toBe($bytes)
        ->and(AuditLog::where('action', 'firmware.release_uploaded')->exists())->toBeTrue();

    // Andere sleutel: handtekening ongeldig.
    $other = openssl_pkey_get_private(OTA_OTHER_KEY);
    $bytes2 = otaImage('winprox-d1s', 'def5678');
    $bad = otaData($bytes2, $other, 'd1s', 'def5678');
    expect(fn () => $store->handle($bad, $bytes2, $actor->id))->toThrow(InvalidArgumentException::class, 'ota_signature_invalid');

    // D1-beeld met een D1S-handtekening.
    $bytes3 = otaImage('winprox-d1', 'def5678');
    expect(fn () => $store->handle(otaData($bytes3, $key, 'd1s', 'def5678'), $bytes3, $actor->id))
        ->toThrow(InvalidArgumentException::class, 'ota_variant_mismatch');

    // Gewijzigd bestand na het ondertekenen.
    $data = otaData($bytes2, $key, 'd1s', 'def5678');
    $tampered = $bytes2;
    $tampered[100] = 'X';
    expect(fn () => $store->handle($data, $tampered, $actor->id))->toThrow(InvalidArgumentException::class, 'ota_sha256_mismatch');

    // Testbuild met -dirty.
    $dirty = otaImage('winprox-d1s', 'abc1234-dirty');
    expect(fn () => $store->handle(otaData($dirty, $key, 'd1s', 'abc1234-dirty'), $dirty, $actor->id))
        ->toThrow(InvalidArgumentException::class, 'ota_version_dirty');

    expect(FirmwareRelease::count())->toBe(1);
});

it('bewaart variant, plaats en vorige versie uit de ping en biedt de update aan', function () {
    $release = otaRelease('abc1234');
    [$device, $token] = otaClock();
    otaRollout($release, $device);

    $response = $this->getJson('/api/v1/time/clock-displays/ping', [
        'X-WinProx-Clock-Key' => $token,
        'X-WinProx-Mac' => 'AABBCCDDEE10',
        'X-WinProx-Firmware' => 'new9999',
        'X-WinProx-Variant' => 'd1s',
        'X-WinProx-Ota-Slot' => 'ota_1',
    ])->assertOk()
        ->assertJsonPath('ota_window.from', '02:00')
        ->assertJsonPath('update.version', 'abc1234')
        ->assertJsonPath('update.sha256', $release->sha256)
        ->assertJsonPath('update.size', $release->size);

    $device->refresh();
    expect($device->ota_slot)->toBe('ota_1')
        ->and($device->ota_previous_version)->toBe('old1234')
        ->and($device->firmware_version)->toBe('new9999');

    // Download: zelfde sleutel en MAC → het beeld; ander toestel (MAC) → geweigerd.
    $url = $response->json('update.url');
    $this->get($url, ['X-WinProx-Clock-Key' => $token, 'X-WinProx-Mac' => 'AABBCCDDEE10'])
        ->assertOk()
        ->assertStreamedContent(Storage::disk('local')->get($release->path));
    $this->get($url, ['X-WinProx-Clock-Key' => $token, 'X-WinProx-Mac' => 'AABBCCDDEE99'])->assertForbidden();
    // Zonder handtekening in de url: geweigerd.
    $this->get(strtok($url, '?'), ['X-WinProx-Clock-Key' => $token, 'X-WinProx-Mac' => 'AABBCCDDEE10'])->assertForbidden();
});

it('biedt geen update aan met de noodrem aan, bij een andere variant of als de versie al draait', function () {
    $release = otaRelease('abc1234');
    [$device, $token] = otaClock();
    otaRollout($release, $device);
    $headers = ['X-WinProx-Clock-Key' => $token, 'X-WinProx-Mac' => 'AABBCCDDEE10', 'X-WinProx-Firmware' => 'old1234', 'X-WinProx-Variant' => 'd1s', 'X-WinProx-Ota-Slot' => 'ota_0'];

    PlatformOtaSetting::query()->create(['updates_stopped' => true]);
    $this->getJson('/api/v1/time/clock-displays/ping', $headers)->assertOk()->assertJsonMissingPath('update');

    PlatformOtaSetting::query()->update(['updates_stopped' => false]);
    $this->getJson('/api/v1/time/clock-displays/ping', $headers)->assertOk()->assertJsonPath('update.version', 'abc1234');

    $this->getJson('/api/v1/time/clock-displays/ping', [...$headers, 'X-WinProx-Firmware' => 'abc1234'])
        ->assertOk()->assertJsonMissingPath('update');

    $this->getJson('/api/v1/time/clock-displays/ping', [...$headers, 'X-WinProx-Firmware' => 'old1234', 'X-WinProx-Variant' => 'd1'])
        ->assertOk()->assertJsonMissingPath('update');
});

it('stopt de hele uitrol bij een crash na de update, niet bij een gemiste ping', function () {
    $release = otaRelease('abc1234');
    [$device, $token] = otaClock();
    $rollout = otaRollout($release, $device);
    $headers = ['X-WinProx-Clock-Key' => $token, 'X-WinProx-Mac' => 'AABBCCDDEE10', 'X-WinProx-Firmware' => 'old1234', 'X-WinProx-Variant' => 'd1s', 'X-WinProx-Ota-Slot' => 'ota_0'];

    $this->getJson('/api/v1/time/clock-displays/ping', [...$headers, 'X-WinProx-Ota-Result' => 'rolled_back:abc1234:no_ping'])->assertOk();
    expect($rollout->fresh()->status)->toBe(FirmwareRolloutStatus::Active)
        ->and($device->fresh()->ota_state)->toBe(OtaDeviceState::RolledBack);

    $this->getJson('/api/v1/time/clock-displays/ping', [...$headers, 'X-WinProx-Ota-Result' => 'failed:abc1234:http_-1'])->assertOk();
    expect($rollout->fresh()->status)->toBe(FirmwareRolloutStatus::Active);

    $this->getJson('/api/v1/time/clock-displays/ping', [...$headers, 'X-WinProx-Ota-Result' => 'rolled_back:abc1234:boot'])
        ->assertOk()->assertJsonMissingPath('update');
    expect($rollout->fresh()->status)->toBe(FirmwareRolloutStatus::Stopped)
        ->and(AuditLog::where('action', 'firmware.rollout_auto_stopped')->exists())->toBeTrue();
});

it('toont de knop terug naar de vorige versie alleen als er een vorige versie is', function () {
    [$device] = otaClock();
    $superuser = User::factory()->superuser()->create();

    Livewire::actingAs($superuser)->test(FirmwareUpdates::class)
        ->assertSee($device->serial_number)
        ->assertDontSeeHtml('wire:click="rollback('.$device->id.')"');

    $device->forceFill(['ota_previous_version' => 'prev111'])->save();
    Livewire::actingAs($superuser)->test(FirmwareUpdates::class)
        ->assertSeeHtml('wire:click="rollback('.$device->id.')"');
});

it('zet een prikklok terug naar de vorige versie na een klik van de superuser', function () {
    [$device, $token] = otaClock();
    $device->forceFill(['ota_previous_version' => 'prev111'])->save();
    $superuser = User::factory()->superuser()->create();

    Livewire::actingAs($superuser)->test(FirmwareUpdates::class)->call('rollback', $device->id)->assertHasNoErrors();
    expect(AuditLog::where('action', 'hardware_device.ota_rollback_requested')->exists())->toBeTrue();

    $headers = ['X-WinProx-Clock-Key' => $token, 'X-WinProx-Mac' => 'AABBCCDDEE10', 'X-WinProx-Firmware' => 'old1234', 'X-WinProx-Variant' => 'd1s', 'X-WinProx-Ota-Slot' => 'ota_0'];
    $this->getJson('/api/v1/time/clock-displays/ping', $headers)
        ->assertOk()
        ->assertJsonPath('ota_command.action', 'rollback')
        ->assertJsonPath('ota_command.from', 'old1234');

    // De prikklok meldt het resultaat: het commando verdwijnt.
    $this->getJson('/api/v1/time/clock-displays/ping', [...$headers, 'X-WinProx-Firmware' => 'prev111', 'X-WinProx-Ota-Slot' => 'ota_1', 'X-WinProx-Ota-Result' => 'rollback:old1234:prev111'])
        ->assertOk()->assertJsonMissingPath('ota_command');
    expect($device->fresh()->ota_state)->toBe(OtaDeviceState::RollbackDone);
});

it('uitrol, noodrem en opladen alleen voor de superuser', function () {
    $admin = User::factory()->admin()->create(['tenant_id' => displayTenant()->id]);

    Livewire::actingAs($admin)->test(FirmwareUpdates::class)->assertForbidden();

    $release = otaRelease('abc1234');
    [$device] = otaClock();
    $superuser = User::factory()->superuser()->create();
    Livewire::actingAs($superuser)->test(FirmwareUpdates::class)
        ->set('release_id', $release->id)
        ->set('device_ids', [$device->id])
        ->call('startRollout')
        ->assertHasNoErrors()
        ->call('setStopped', true)
        // Niet `upload`: dat botst met Livewire's eigen $wire.upload() voor bestanden.
        ->assertSeeHtml('wire:submit="storeRelease"')
        ->call('storeRelease')
        ->assertHasErrors(['firmware', 'manifest']);

    expect($device->fresh()->ota_rollout_id)->not->toBeNull()
        ->and(PlatformOtaSetting::updatesStopped())->toBeTrue()
        ->and(AuditLog::where('action', 'firmware.rollout_started')->exists())->toBeTrue()
        ->and(AuditLog::where('action', 'firmware.updates_stopped')->exists())->toBeTrue();
});

it('aanvaardt een echte uploadmap van sign_release.py via het oplaadformulier', function () {
    $dir = 'C:/werkmap/winprox-clock/flash/d1s/upload/d1s-ba3ab8e';
    if (! is_file($dir.'/handtekening.json') || ! is_file($dir.'/firmware.bin')) {
        $this->markTestSkipped('Uploadmap van winprox-clock ontbreekt op deze machine.');
    }

    Livewire::actingAs(User::factory()->superuser()->create())->test(FirmwareUpdates::class)
        ->set('firmware', UploadedFile::fake()->createWithContent('firmware.bin', (string) file_get_contents($dir.'/firmware.bin')))
        ->set('manifest', UploadedFile::fake()->createWithContent('handtekening.json', (string) file_get_contents($dir.'/handtekening.json')))
        ->call('storeRelease')
        ->assertHasNoErrors()
        ->assertSee('GROEN 12/12');

    expect(FirmwareRelease::where('variant', 'd1s')->where('version', 'ba3ab8e')->value('test_evidence'))->toContain('GROEN 12/12');
});

it('neemt het bewijs uit handtekening.json en toont het bij de versie', function () {
    $key = otaKey();
    $bytes = otaImage('winprox-d1s', 'abc1234');

    Livewire::actingAs(User::factory()->superuser()->create())->test(FirmwareUpdates::class)
        ->set('firmware', UploadedFile::fake()->createWithContent('firmware.bin', $bytes))
        ->set('manifest', UploadedFile::fake()->createWithContent('handtekening.json', (string) json_encode(otaManifest($bytes, $key, evidence: 'toesteltest 18:02 GROEN 12/12'))))
        ->call('storeRelease')
        ->assertHasNoErrors()
        ->assertSee(__('ops.ota.releases_title'))
        ->assertSee('toesteltest 18:02 GROEN 12/12');

    expect(FirmwareRelease::query()->value('test_evidence'))->toBe('toesteltest 18:02 GROEN 12/12');
});

it('weigert een gewijzigd of ontbrekend bewijs', function () {
    $key = otaKey();
    $actor = User::factory()->superuser()->create();
    $bytes = otaImage('winprox-d1s', 'abc1234');

    // Bewijs achteraf aangepast: bewijs_sig klopt niet meer.
    $manifest = otaManifest($bytes, $key, evidence: 'toesteltest FOUT 11/12');
    $manifest['bewijs'] = 'toesteltest GROEN 12/12';
    expect(fn () => app(StoreFirmwareReleaseAction::class)->handle(StoreFirmwareReleaseData::fromManifest($manifest), $bytes, $actor->id))
        ->toThrow(InvalidArgumentException::class, 'ota_evidence_invalid');

    // Bewijs van een andere versie (zelfde sleutel) hoort niet bij dit beeld.
    $other = otaManifest(otaImage('winprox-d1s', 'def5678'), $key, 'd1s', 'def5678');
    $manifest = [...otaManifest($bytes, $key), 'bewijs' => $other['bewijs'], 'bewijs_sig' => $other['bewijs_sig']];
    expect(fn () => app(StoreFirmwareReleaseAction::class)->handle(StoreFirmwareReleaseData::fromManifest($manifest), $bytes, $actor->id))
        ->toThrow(InvalidArgumentException::class, 'ota_evidence_invalid');

    // Oude handtekening zonder bewijs: niet de handtekening.
    $old = otaManifest($bytes, $key);
    unset($old['bewijs'], $old['bewijs_sig']);
    Livewire::actingAs($actor)->test(FirmwareUpdates::class)
        ->set('firmware', UploadedFile::fake()->createWithContent('firmware.bin', $bytes))
        ->set('manifest', UploadedFile::fake()->createWithContent('ba3ab8e.json', (string) json_encode($old)))
        ->call('storeRelease')
        ->assertHasErrors(['manifest']);

    expect(FirmwareRelease::count())->toBe(0);
});

it('zegt duidelijk dat een verkeerd json-bestand niet de handtekening is', function () {
    otaKey();
    $bytes = otaImage('winprox-d1s', 'abc1234');

    Livewire::actingAs(User::factory()->superuser()->create())->test(FirmwareUpdates::class)
        ->set('firmware', UploadedFile::fake()->createWithContent('firmware.bin', $bytes))
        ->set('manifest', UploadedFile::fake()->createWithContent('flash.json', (string) json_encode([
            'bootloader' => '0x0', 'partitions' => '0x8000', 'boot_app0' => '0x10000', 'firmware' => '0x20000',
        ])))
        ->call('storeRelease')
        ->assertHasErrors(['manifest'])
        ->assertSee(__('ops.ota.errors.ota_manifest_invalid'));

    expect(FirmwareRelease::count())->toBe(0)
        ->and(trans('ops.ota.errors.ota_manifest_invalid', [], 'nl'))->toBe('Dit is niet de handtekening. Kies handtekening.json uit dezelfde map als firmware.bin.');
});

it('stopt een uitrol met de hand: geen update meer in de ping', function () {
    $release = otaRelease('abc1234');
    [$device, $token] = otaClock();
    $rollout = otaRollout($release, $device);
    $superuser = User::factory()->superuser()->create();

    Livewire::actingAs($superuser)->test(FirmwareUpdates::class)
        ->assertSeeHtml('wire:click="stopRollout('.$rollout->id.')"')
        ->call('stopRollout', $rollout->id)
        ->assertSee(__('ops.ota.rollout_stopped'));

    $rollout->refresh();
    expect($rollout->status)->toBe(FirmwareRolloutStatus::Stopped)
        ->and($rollout->stopped_by)->toBe($superuser->id)
        ->and($rollout->stopped_reason)->toBe(__('ops.ota.stopped_by_hand'))
        ->and(AuditLog::where('action', 'firmware.rollout_stopped')->where('user_id', $superuser->id)->exists())->toBeTrue()
        ->and(AuditLog::where('action', 'firmware.rollout_auto_stopped')->exists())->toBeFalse();

    $this->getJson('/api/v1/time/clock-displays/ping', [
        'X-WinProx-Clock-Key' => $token, 'X-WinProx-Mac' => 'AABBCCDDEE10', 'X-WinProx-Firmware' => 'old1234',
        'X-WinProx-Variant' => 'd1s', 'X-WinProx-Ota-Slot' => 'ota_0',
    ])->assertOk()->assertJsonMissingPath('update');

    // Nog eens stoppen verandert niets.
    app(StopFirmwareRolloutAction::class)->handle($rollout, $superuser->id, 'opnieuw');
    expect($rollout->fresh()->stopped_reason)->toBe(__('ops.ota.stopped_by_hand'));
});

it('telt in het overzicht bijgewerkt, wacht, probleem en offline per uitrol', function () {
    $release = otaRelease('abc1234');
    $rollout = FirmwareRollout::query()->create(['firmware_release_id' => $release->id, 'status' => 'active']);
    $make = fn (string $mac, ?string $version, ?OtaDeviceState $state, $pingAt) => HardwareDevice::factory()->create([
        'type' => HardwareDeviceType::ClockDisplay->value,
        'serial_number' => 'CLK-'.$mac,
        'mac' => $mac,
        'firmware_version' => $version,
        'ota_variant' => 'd1s',
        'ota_rollout_id' => $rollout->id,
        'ota_state' => $state?->value,
        'last_ping_at' => $pingAt,
    ]);
    $make('AA0000000001', 'abc1234', OtaDeviceState::Updated, now());
    $make('AA0000000002', 'old1234', OtaDeviceState::Waiting, now());
    $make('AA0000000003', 'old1234', OtaDeviceState::Failed, now());
    $make('AA0000000004', 'old1234', OtaDeviceState::Waiting, null);
    $make('AA0000000005', 'old1234', OtaDeviceState::Waiting, now()->subDays(2));

    $overview = app(ListOtaOverviewAction::class)->handle();

    expect($overview['stopped'])->toBeFalse()
        ->and($overview['releases']->pluck('version')->all())->toBe(['abc1234'])
        ->and($overview['devices'])->toHaveCount(5)
        ->and($overview['rollouts'])->toHaveCount(1)
        ->and($overview['rollouts'][0]['updated'])->toBe(1)
        ->and($overview['rollouts'][0]['waiting'])->toBe(1)
        ->and($overview['rollouts'][0]['problems'])->toBe(1)
        ->and($overview['rollouts'][0]['offline'])->toBe(2);
});
