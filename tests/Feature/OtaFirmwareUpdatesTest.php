<?php

declare(strict_types=1);

use App\Actions\Ops\RecordHardwareDevicePingAction;
use App\Actions\Ota\AdvanceFirmwareRolloutsAction;
use App\Actions\Ota\ApproveFirmwareReleaseAction;
use App\Actions\Ota\CreateFirmwareUploadKeyAction;
use App\Actions\Ota\ListOtaDevicesAction;
use App\Actions\Ota\ListOtaOverviewAction;
use App\Actions\Ota\RecordDeviceOtaReportAction;
use App\Actions\Ota\RevokeFirmwareUploadKeysAction;
use App\Actions\Ota\StopFirmwareRolloutAction;
use App\Actions\Ota\StoreFirmwareReleaseAction;
use App\Actions\Ota\ResolveFirmwareNowAction;
use App\Actions\Ota\UpdateDeviceFirmwareNowAction;
use App\Data\Ota\ApproveFirmwareReleaseData;
use App\Data\Ota\StoreFirmwareReleaseData;
use App\Enums\FirmwareReleaseStatus;
use App\Enums\FirmwareRolloutMode;
use App\Enums\FirmwareRolloutStatus;
use App\Enums\HardwareDeviceType;
use App\Enums\OtaDeviceFilter;
use App\Enums\OtaDeviceState;
use App\Livewire\Platform\Devices;
use App\Livewire\Platform\FirmwareUpdates;
use App\Mail\FirmwareNoticeMail;
use App\Models\AuditLog;
use App\Models\FirmwareRelease;
use App\Models\FirmwareRollout;
use App\Models\HardwareDevice;
use App\Models\PlatformOtaSetting;
use App\Models\User;
use App\Support\Ops\FlashLayout;
use App\Support\Ota\FirmwareImage;
use App\Support\Ota\OtaSchedule;
use App\Support\Tenancy;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\PersonalAccessToken;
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
function otaManifest(string $bytes, OpenSSLAsymmetricKey $key, string $variant = 'd1s', string $version = 'abc1234', string $evidence = 'toesteltest GROEN 13/13', string $changes = 'De prikklok start sneller op.'): array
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
        'veranderingen' => $changes,
        'veranderingen_sig' => otaSign(FirmwareImage::changesMessage($variant, $version, $sha256, $changes), $key),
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
    $release->forceFill(['status' => FirmwareReleaseStatus::Approved->value])->save();
    $rollout = FirmwareRollout::query()->create(['firmware_release_id' => $release->id, 'status' => 'active']);
    $device->forceFill(['ota_rollout_id' => $rollout->id, 'ota_state' => OtaDeviceState::Waiting->value])->save();

    return $rollout;
}

beforeEach(function () {
    Storage::fake('local');
    Mail::fake();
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

it('neemt zonder flash.json de bootloader en partitietabel uit de map van de firmware', function () {
    $root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wpx-flash-'.uniqid();
    $d1s = $root.DIRECTORY_SEPARATOR.'d1s';
    $d1 = $root.DIRECTORY_SEPARATOR.'d1';
    mkdir($d1s, 0777, true);
    mkdir($d1);
    foreach (['bootloader', 'partitions', 'firmware'] as $name) {
        file_put_contents($d1s.DIRECTORY_SEPARATOR.$name.'.bin', 'x');
    }
    file_put_contents($d1.DIRECTORY_SEPARATOR.'firmware.bin', 'x');
    $boot = $d1s.DIRECTORY_SEPARATOR.'bootloader.bin';
    $part = $d1s.DIRECTORY_SEPARATOR.'partitions.bin';

    $images = FlashLayout::images($boot, $part, $d1.DIRECTORY_SEPARATOR.'firmware.bin');
    expect(dirname($images[1]['path']))->toBe($d1s);

    file_put_contents($d1.DIRECTORY_SEPARATOR.'partitions.bin', 'x');
    file_put_contents($d1.DIRECTORY_SEPARATOR.'bootloader.bin', 'x');
    $images = FlashLayout::images($boot, $part, $d1.DIRECTORY_SEPARATOR.'firmware.bin');
    expect(array_column($images, 'offset'))->toBe(['0x0000', '0x8000', '0x10000'])
        ->and(dirname($images[0]['path']))->toBe($d1)
        ->and(dirname($images[1]['path']))->toBe($d1);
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

    // De lijst staat dicht tot je op een teller of "Alle prikklokken tonen" klikt.
    Livewire::actingAs($superuser)->test(FirmwareUpdates::class)
        ->assertDontSee($device->serial_number)
        ->call('showDevices', 'all')
        ->assertSee($device->serial_number)
        ->assertDontSeeHtml('wire:click="rollback('.$device->id.')"');

    $device->forceFill(['ota_previous_version' => 'prev111'])->save();
    Livewire::actingAs($superuser)->test(FirmwareUpdates::class)
        ->call('showDevices', 'all')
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
    $device->forceFill(['is_test_device' => true])->save();
    Livewire::actingAs($superuser)->test(FirmwareUpdates::class)
        ->call('openReview', $release->id)
        ->set('mode', 'immediate')
        ->call('approve')
        ->assertHasNoErrors()
        ->call('setStopped', true)
        // Niet `upload`: dat botst met Livewire's eigen $wire.upload() voor bestanden.
        ->assertSeeHtml('wire:submit="storeRelease"')
        ->call('storeRelease')
        ->assertHasErrors(['firmware', 'manifest']);

    expect($device->fresh()->ota_rollout_id)->not->toBeNull()
        ->and(PlatformOtaSetting::updatesStopped())->toBeTrue()
        ->and(AuditLog::where('action', 'firmware.release_approved')->exists())->toBeTrue()
        ->and(AuditLog::where('action', 'firmware.updates_stopped')->exists())->toBeTrue();
});

it('weigert een oude uploadmap van sign_release.py zonder veranderingstekst', function () {
    $dir = 'C:/werkmap/winprox-clock/flash/d1s/upload/d1s-ba3ab8e';
    if (! is_file($dir.'/handtekening.json') || ! is_file($dir.'/firmware.bin')) {
        $this->markTestSkipped('Uploadmap van winprox-clock ontbreekt op deze machine.');
    }

    Livewire::actingAs(User::factory()->superuser()->create())->test(FirmwareUpdates::class)
        ->set('firmware', UploadedFile::fake()->createWithContent('firmware.bin', (string) file_get_contents($dir.'/firmware.bin')))
        ->set('manifest', UploadedFile::fake()->createWithContent('handtekening.json', (string) file_get_contents($dir.'/handtekening.json')))
        ->call('storeRelease')
        ->assertHasErrors(['firmware'])
        ->assertSee(__('ops.ota.errors.ota_changes_missing'));

    expect(FirmwareRelease::where('variant', 'd1s')->where('version', 'ba3ab8e')->exists())->toBeFalse();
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
        ->and($overview['counts'])->toBe(['latest' => 0, 'waiting' => 3, 'returned' => 1, 'test' => 0])
        ->and($overview['rollouts'])->toHaveCount(1)
        ->and($overview['rollouts'][0]['updated'])->toBe(1)
        ->and($overview['rollouts'][0]['waiting'])->toBe(1)
        ->and($overview['rollouts'][0]['problems'])->toBe(1)
        ->and($overview['rollouts'][0]['offline'])->toBe(2);
});

it('toont bovenaan alleen de nieuwste goedgekeurde versie; oudere en afgewezen staan onder Oude flashes', function () {
    $v1 = otaRelease('aaa1111');
    $v2 = otaRelease('bbb2222');
    $v3 = otaRelease('ccc3333');
    $v4 = otaRelease('ddd4444');
    $v1->forceFill(['status' => FirmwareReleaseStatus::Approved->value])->save();
    $v2->forceFill(['status' => FirmwareReleaseStatus::Approved->value])->save();
    $v3->forceFill(['status' => FirmwareReleaseStatus::Rejected->value, 'rejected_reason' => 'Toesteltest rood'])->save();
    $r1 = FirmwareRollout::query()->create(['firmware_release_id' => $v1->id, 'status' => FirmwareRolloutStatus::Stopped->value]);
    $r2 = FirmwareRollout::query()->create(['firmware_release_id' => $v2->id, 'status' => FirmwareRolloutStatus::Stopped->value]);

    $overview = app(ListOtaOverviewAction::class)->handle();

    // Wacht op goedkeuring + nieuwste goedgekeurde bovenaan; niets gewist.
    expect($overview['releases']->pluck('version')->all())->toBe(['ddd4444', 'bbb2222'])
        ->and($overview['oldReleases']->pluck('version')->all())->toBe(['ccc3333', 'aaa1111'])
        ->and($overview['oldReleasesCount'])->toBe(2)
        ->and(array_map(fn (array $row): int => $row['rollout']->id, $overview['rollouts']))->toBe([$r2->id])
        ->and(array_map(fn (array $row): int => $row['rollout']->id, $overview['oldRollouts']))->toBe([$r1->id])
        ->and(FirmwareRelease::count())->toBe(4);

    Livewire::actingAs(User::factory()->superuser()->create())->test(FirmwareUpdates::class)
        ->assertSee(__('ops.ota.old_title', ['count' => 2]))
        ->assertSee('bbb2222')
        ->assertSee('aaa1111');
});

it('keurt geen oudere versie goed als er al een nieuwere goedgekeurd is', function () {
    $old = otaRelease('aaa1111');
    $new = otaRelease('bbb2222');
    $new->forceFill(['status' => FirmwareReleaseStatus::Approved->value])->save();
    [$test] = otaClock();
    $test->forceFill(['is_test_device' => true])->save();

    expect(fn () => app(ApproveFirmwareReleaseAction::class)->handle($old, new ApproveFirmwareReleaseData(FirmwareRolloutMode::Tonight), User::factory()->superuser()->create()->id))
        ->toThrow(InvalidArgumentException::class, 'ota_newer_approved');

    expect($old->fresh()->status)->toBe(FirmwareReleaseStatus::Pending)
        ->and(FirmwareRollout::count())->toBe(0)
        ->and(__('ops.ota.errors.ota_newer_approved'))->not->toBe('ops.ota.errors.ota_newer_approved');
});

it('toont een uitrol die alles aanbood als afgerond; een offline prikklok krijgt de update later', function () {
    $release = otaRelease('abc1234');
    $release->forceFill(['status' => FirmwareReleaseStatus::Approved->value])->save();
    $rollout = FirmwareRollout::query()->create([
        'firmware_release_id' => $release->id, 'status' => FirmwareRolloutStatus::Active->value,
        'mode' => FirmwareRolloutMode::Immediate->value, 'phase' => 2, 'next_batch_at' => null,
    ]);
    $updated = otaCustomerClock('CC0000000001');
    $updated->forceFill(['firmware_version' => 'abc1234', 'ota_rollout_id' => $rollout->id, 'ota_state' => OtaDeviceState::Updated->value, 'last_ping_at' => now()])->save();
    $away = otaCustomerClock('CC0000000002');
    $away->forceFill(['ota_rollout_id' => $rollout->id, 'ota_state' => OtaDeviceState::Failed->value,
        'ota_last_result' => 'failed:abc1234:http_-1', 'ota_offered_at' => now()->subDays(3), 'last_ping_at' => now()->subDays(2)])->save();

    $row = app(ListOtaOverviewAction::class)->handle()['rollouts'][0];
    expect($row['done'])->toBeTrue()->and($row['offline'])->toBe(1);

    $list = app(ListOtaDevicesAction::class)->handle(OtaDeviceFilter::All);
    expect($list['offline'])->toBe([$away->id => true])
        ->and($list['nights'])->not->toHaveKey($away->id)
        ->and($list['updateNow'][$away->id]['result'])->toBe('failed:abc1234:http_-1');

    Livewire::actingAs(User::factory()->superuser()->create())->test(FirmwareUpdates::class)
        ->assertSee(__('ops.ota.rollout_done'))
        ->assertDontSeeHtml('wire:click="stopRollout('.$rollout->id.')"')
        ->call('showDevices', 'all')
        ->assertSee(__('ops.ota.offline_waiting'));

    // Bijgewerkt toestel komt terug online met een probleem: dan loopt de uitrol weer.
    $away->forceFill(['last_ping_at' => now()])->save();
    expect(app(ListOtaOverviewAction::class)->handle()['rollouts'][0]['done'])->toBeFalse();
});

it('vergeet een mislukte update van een oudere versie zodra er een nieuwere is', function () {
    $release = otaRelease('abc1234');
    $release->forceFill(['status' => FirmwareReleaseStatus::Approved->value])->save();
    $device = otaCustomerClock('CC0000000003');
    $device->forceFill(['ota_state' => OtaDeviceState::Failed->value, 'ota_last_result' => 'failed:aaa1111:http_-1', 'last_ping_at' => now()])->save();

    $now = app(ResolveFirmwareNowAction::class)->handle([$device->fresh()])[$device->id];

    expect($now['state'])->toBeNull()
        ->and($now['result'])->toBeNull()
        ->and($now['release']?->version)->toBe('abc1234');
});

/* ---------- Goedkeuring door de superuser (sign_release.py --upload → wacht → goedkeuren) ---------- */

/** Prikklok zonder sleutel (alleen voor de fasen, geen ping nodig). */
function otaCustomerClock(string $mac, bool $test = false): HardwareDevice
{
    return HardwareDevice::factory()->create([
        'type' => HardwareDeviceType::ClockDisplay->value,
        'serial_number' => 'CLK-'.$mac,
        'mac' => $mac,
        'firmware_version' => 'old1234',
        'ota_variant' => 'd1s',
        'ota_slot' => 'ota_0',
        'is_test_device' => $test,
    ]);
}

function otaPingHeaders(string $token, string $version = 'old1234'): array
{
    return ['X-WinProx-Clock-Key' => $token, 'X-WinProx-Mac' => 'AABBCCDDEE10', 'X-WinProx-Firmware' => $version, 'X-WinProx-Variant' => 'd1s', 'X-WinProx-Ota-Slot' => 'ota_0'];
}

it('bewaart een opgeladen versie als wacht op goedkeuring, met getekende veranderingstekst en mail aan de superusers', function () {
    $key = otaKey();
    $superuser = User::factory()->superuser()->create();
    User::factory()->superuser()->create();
    $bytes = otaImage('winprox-d1s', 'abc1234');

    $release = app(StoreFirmwareReleaseAction::class)->handle(otaData($bytes, $key), $bytes, $superuser->id);

    expect($release->status)->toBe(FirmwareReleaseStatus::Pending)
        ->and($release->description)->toBe('De prikklok start sneller op.');
    Mail::assertSent(FirmwareNoticeMail::class, 2);

    // Tekst achteraf gewijzigd: ongeldig. Geen tekst: duidelijke melding.
    $bytes2 = otaImage('winprox-d1s', 'def5678');
    $changed = [...otaManifest($bytes2, $key, 'd1s', 'def5678'), 'veranderingen' => 'Iets anders.'];
    expect(fn () => app(StoreFirmwareReleaseAction::class)->handle(StoreFirmwareReleaseData::fromManifest($changed), $bytes2, $superuser->id))
        ->toThrow(InvalidArgumentException::class, 'ota_changes_invalid');
    $none = otaManifest($bytes2, $key, 'd1s', 'def5678');
    unset($none['veranderingen'], $none['veranderingen_sig']);
    expect(fn () => app(StoreFirmwareReleaseAction::class)->handle(StoreFirmwareReleaseData::fromManifest($none), $bytes2, $superuser->id))
        ->toThrow(InvalidArgumentException::class, 'ota_changes_missing');

    // Een versie die wacht, krijgt geen enkele prikklok.
    [$device, $token] = otaClock();
    $device->forceFill(['ota_rollout_id' => FirmwareRollout::query()->create(['firmware_release_id' => $release->id, 'status' => 'active'])->id])->save();
    $this->getJson('/api/v1/time/clock-displays/ping', otaPingHeaders($token))->assertOk()->assertJsonMissingPath('update');
});

it('laadt op via de API met alleen de uploadsleutel; die sleutel werkt nergens anders', function () {
    $key = otaKey();
    $superuser = User::factory()->superuser()->create();
    $bytes = otaImage('winprox-d1s', 'abc1234');
    $files = fn () => [
        'firmware' => UploadedFile::fake()->createWithContent('firmware.bin', $bytes),
        'manifest' => UploadedFile::fake()->createWithContent('handtekening.json', (string) json_encode(otaManifest($bytes, $key))),
    ];

    $plain = app(CreateFirmwareUploadKeyAction::class)->handle($superuser);
    $this->withHeader('Authorization', 'Bearer '.$plain)
        ->post('/api/v1/platform/firmware-releases', $files(), ['Accept' => 'application/json'])
        ->assertCreated()
        ->assertJsonPath('data.version', 'abc1234')
        ->assertJsonPath('data.status', 'pending');
    $this->app['auth']->forgetGuards();

    // Dezelfde versie opnieuw: duidelijke code.
    $this->withHeader('Authorization', 'Bearer '.$plain)
        ->post('/api/v1/platform/firmware-releases', $files(), ['Accept' => 'application/json'])
        ->assertStatus(422)->assertJsonPath('error', 'ota_release_exists');
    $this->app['auth']->forgetGuards();

    // De uploadsleutel opent geen andere API.
    $this->withHeader('Authorization', 'Bearer '.$plain)->getJson('/api/v1/promo-campaigns')->assertUnauthorized();
    $this->app['auth']->forgetGuards();

    // Een gewone sleutel ('*') mag niet opladen.
    $full = $superuser->createToken('alles')->plainTextToken;
    $this->withHeader('Authorization', 'Bearer '.$full)
        ->post('/api/v1/platform/firmware-releases', $files(), ['Accept' => 'application/json'])->assertForbidden();
    $this->app['auth']->forgetGuards();

    // Ingetrokken: niets meer.
    app(RevokeFirmwareUploadKeysAction::class)->handle($superuser->id);
    $this->withHeader('Authorization', 'Bearer '.$plain)
        ->post('/api/v1/platform/firmware-releases', $files(), ['Accept' => 'application/json'])->assertUnauthorized();

    expect(AuditLog::where('action', 'firmware.upload_key_created')->exists())->toBeTrue()
        ->and(AuditLog::where('action', 'firmware.upload_key_revoked')->exists())->toBeTrue();
});

it('goedkeuren vraagt een testtoestel en start vannacht: eerst alleen de testtoestellen', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-05 15:00', 'Europe/Brussels'));
    $release = otaRelease('abc1234');
    $superuser = User::factory()->superuser()->create();
    $approve = app(ApproveFirmwareReleaseAction::class);
    $tonight = new ApproveFirmwareReleaseData(FirmwareRolloutMode::Tonight);

    expect(fn () => $approve->handle($release, $tonight, $superuser->id))->toThrow(InvalidArgumentException::class, 'ota_no_test_device');

    [$test, $token] = otaClock();
    $test->forceFill(['is_test_device' => true])->save();
    $customer = otaCustomerClock('AA0000000001');

    $rollout = $approve->handle($release, $tonight, $superuser->id);
    expect($release->fresh()->status)->toBe(FirmwareReleaseStatus::Approved)
        ->and($rollout->phase)->toBe(1)
        ->and($rollout->starts_at->timezone('Europe/Brussels')->format('Y-m-d H:i'))->toBe('2026-12-06 02:00')
        ->and($test->fresh()->ota_rollout_id)->toBe($rollout->id)
        ->and($customer->fresh()->ota_rollout_id)->toBeNull()
        ->and(AuditLog::where('action', 'firmware.release_approved')->exists())->toBeTrue();

    // Vóór de start: geen update. Na de start: wel, met het nachtvenster.
    $this->getJson('/api/v1/time/clock-displays/ping', otaPingHeaders($token))->assertOk()->assertJsonMissingPath('update');
    $this->travelTo(CarbonImmutable::parse('2026-12-06 02:05', 'Europe/Brussels'));
    $this->getJson('/api/v1/time/clock-displays/ping', otaPingHeaders($token))->assertOk()
        ->assertJsonPath('update.version', 'abc1234')
        ->assertJsonPath('ota_window.from', '02:00');

    // Nogmaals goedkeuren kan niet.
    expect(fn () => $approve->handle($release->fresh(), $tonight, $superuser->id))->toThrow(InvalidArgumentException::class, 'ota_not_pending');
});

it('rekent een gekozen tijdstip in Belgische tijd (zomer en winter) en weigert een tijdstip in het verleden', function () {
    expect(OtaSchedule::at('2027-07-01', '14:00')->utc()->format('Y-m-d H:i'))->toBe('2027-07-01 12:00')
        ->and(OtaSchedule::at('2026-12-10', '14:00')->utc()->format('Y-m-d H:i'))->toBe('2026-12-10 13:00')
        ->and(OtaSchedule::nextStart(CarbonImmutable::parse('2027-03-27 03:00', 'Europe/Brussels'), '02:00')->utc()->format('Y-m-d H:i'))
        ->toBe('2027-03-28 01:00');

    $this->travelTo(CarbonImmutable::parse('2026-12-05 15:00', 'Europe/Brussels'));
    $release = otaRelease('abc1234');
    [$test, $token] = otaClock();
    $test->forceFill(['is_test_device' => true])->save();
    $approve = app(ApproveFirmwareReleaseAction::class);
    $superuser = User::factory()->superuser()->create();

    expect(fn () => $approve->handle($release, new ApproveFirmwareReleaseData(FirmwareRolloutMode::Scheduled, '2026-12-05', '09:00'), $superuser->id))
        ->toThrow(InvalidArgumentException::class, 'ota_time_past');

    $rollout = $approve->handle($release, new ApproveFirmwareReleaseData(FirmwareRolloutMode::Scheduled, '2026-12-07', '14:30'), $superuser->id);
    expect($rollout->starts_at->utc()->format('Y-m-d H:i'))->toBe('2026-12-07 13:30')
        ->and($rollout->window_from)->toBe('14:30')
        ->and($rollout->window_until)->toBe('17:30');

    $this->travelTo(CarbonImmutable::parse('2026-12-07 14:31', 'Europe/Brussels'));
    $this->getJson('/api/v1/time/clock-displays/ping', otaPingHeaders($token))->assertOk()
        ->assertJsonPath('update.version', 'abc1234')
        ->assertJsonPath('ota_window.from', '14:30')
        ->assertJsonPath('ota_window.until', '17:30');
});

it('geeft de klanten pas na gezonde testtoestellen een update, in groepjes per nacht', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-05 15:00', 'Europe/Brussels'));
    PlatformOtaSetting::query()->create(['updates_stopped' => false, 'batch_size' => 2]);
    $release = otaRelease('abc1234');
    $test = otaCustomerClock('AA00000000T1', true);
    $customers = collect(['AA0000000001', 'AA0000000002', 'AA0000000003'])->map(fn ($m) => otaCustomerClock($m));
    $rollout = app(ApproveFirmwareReleaseAction::class)
        ->handle($release, new ApproveFirmwareReleaseData(FirmwareRolloutMode::Tonight), User::factory()->superuser()->create()->id);
    $advance = app(AdvanceFirmwareRolloutsAction::class);

    // Testtoestel nog niet bijgewerkt: geen klanten.
    $this->travelTo(CarbonImmutable::parse('2026-12-06 02:30', 'Europe/Brussels'));
    $advance->handle();
    expect($rollout->fresh()->phase)->toBe(1);

    // Testtoestel gezond terug: fase 2, eerste groep de volgende nacht.
    $test->forceFill(['firmware_version' => 'abc1234', 'ota_state' => OtaDeviceState::Updated->value, 'last_ping_at' => now()])->save();
    $advance->handle();
    $rollout->refresh();
    expect($rollout->phase)->toBe(2)
        ->and($rollout->next_batch_at->timezone('Europe/Brussels')->format('Y-m-d H:i'))->toBe('2026-12-07 02:00')
        ->and(HardwareDevice::where('ota_rollout_id', $rollout->id)->count())->toBe(1);

    // Noodrem aan: geen groep.
    $this->travelTo(CarbonImmutable::parse('2026-12-07 02:01', 'Europe/Brussels'));
    PlatformOtaSetting::query()->update(['updates_stopped' => true]);
    $advance->handle();
    expect(HardwareDevice::where('ota_rollout_id', $rollout->id)->count())->toBe(1);

    PlatformOtaSetting::query()->update(['updates_stopped' => false]);
    $advance->handle();
    $rollout->refresh();
    expect(HardwareDevice::where('ota_rollout_id', $rollout->id)->where('is_test_device', false)->count())->toBe(2)
        ->and($rollout->batches_released)->toBe(1)
        ->and($rollout->next_batch_at->timezone('Europe/Brussels')->format('Y-m-d H:i'))->toBe('2026-12-08 02:00');

    // Dezelfde nacht geen tweede groep; de volgende nacht de rest.
    $advance->handle();
    expect(HardwareDevice::where('ota_rollout_id', $rollout->id)->count())->toBe(3);
    $this->travelTo(CarbonImmutable::parse('2026-12-08 02:00', 'Europe/Brussels'));
    $advance->handle();
    expect(HardwareDevice::where('ota_rollout_id', $rollout->id)->count())->toBe(4)
        ->and(AuditLog::where('action', 'firmware.rollout_batch_released')->count())->toBe(2)
        ->and($customers->first()->fresh()->ota_offered_at)->not->toBeNull();
});

it('onmiddellijk: hele dag als venster, ~10 minuten na de testtoestellen de eerste groep', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-05 15:00', 'Europe/Brussels'));
    $release = otaRelease('abc1234');
    [$test, $token] = otaClock();
    $test->forceFill(['is_test_device' => true])->save();
    otaCustomerClock('AA0000000001');
    $rollout = app(ApproveFirmwareReleaseAction::class)
        ->handle($release, new ApproveFirmwareReleaseData(FirmwareRolloutMode::Immediate), User::factory()->superuser()->create()->id);

    $this->getJson('/api/v1/time/clock-displays/ping', otaPingHeaders($token))->assertOk()
        ->assertJsonPath('update.version', 'abc1234')
        ->assertJsonPath('ota_window.from', '00:00')
        ->assertJsonPath('ota_window.until', '23:59')
        ->assertJsonPath('ota_texts.done', 'De prikklok is bijgewerkt.');

    $this->travel(2)->minutes();
    $this->getJson('/api/v1/time/clock-displays/ping', [...otaPingHeaders($token, 'abc1234'), 'X-WinProx-Ota-Result' => 'ok:abc1234'])->assertOk();
    app(AdvanceFirmwareRolloutsAction::class)->handle();
    $rollout->refresh();
    expect($rollout->phase)->toBe(2)
        ->and((int) round($rollout->test_phase_done_at->diffInMinutes($rollout->next_batch_at)))->toBe(10);
});

it('wijst een versie af met een reden', function () {
    $release = otaRelease('abc1234');
    $superuser = User::factory()->superuser()->create();

    Livewire::actingAs($superuser)->test(FirmwareUpdates::class)
        ->assertSee(__('ops.ota.release_status.pending'))
        ->assertSee('De prikklok start sneller op.')
        ->call('openReview', $release->id)
        ->call('reject')
        ->assertHasErrors(['reason'])
        ->set('reason', 'Nog een fout gevonden.')
        ->call('reject')
        ->assertHasNoErrors();

    $release->refresh();
    expect($release->status)->toBe(FirmwareReleaseStatus::Rejected)
        ->and($release->rejected_reason)->toBe('Nog een fout gevonden.')
        ->and($release->reviewed_by)->toBe($superuser->id)
        ->and(AuditLog::where('action', 'firmware.release_rejected')->exists())->toBeTrue();
});

it('testtoestel en eigen tijdvenster staan bij Bewerken op Toestellen; wacht al N nachten per prikklok', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-05 15:00', 'Europe/Brussels'));
    [$device, $token] = otaClock();
    $superuser = User::factory()->superuser()->create();

    Livewire::actingAs($superuser)->test(Devices::class)
        ->call('openEdit', $device->id)
        ->assertSee(__('ops.ota.test_device_label'))
        ->set('editIsTestDevice', true)
        ->set('editWindowFrom', '12:00')
        ->set('editWindowUntil', '12:00')
        ->call('saveEdit')
        ->assertHasErrors(['editWindowUntil'])
        ->set('editWindowUntil', '13:30')
        ->call('saveEdit')
        ->assertHasNoErrors();

    $device->refresh();
    expect($device->is_test_device)->toBeTrue()
        ->and($device->ota_window_from)->toBe('12:00')
        ->and(AuditLog::where('action', 'hardware_device.ota_settings_updated')->count())->toBe(1);
    $this->getJson('/api/v1/time/clock-displays/ping', otaPingHeaders($token))->assertOk()
        ->assertJsonPath('ota_window.from', '12:00')
        ->assertJsonPath('ota_window.until', '13:30');

    // Niets gewijzigd aan testtoestel of venster: geen extra audit.
    Livewire::actingAs($superuser)->test(Devices::class)->call('openEdit', $device->id)->call('saveEdit')->assertHasNoErrors();
    expect(AuditLog::where('action', 'hardware_device.ota_settings_updated')->count())->toBe(1);

    // Klaargezet op 5 december; na drie middagvensters: wacht al 3 nachten.
    otaRollout(otaRelease('abc1234'), $device);
    $device->forceFill(['ota_offered_at' => now()])->save();
    $this->travelTo(CarbonImmutable::parse('2026-12-08 14:00', 'Europe/Brussels'));
    // Ze pingt nog (online): ze wacht op een nacht, niet op een ping.
    $device->forceFill(['last_ping_at' => now()])->save();
    $list = app(ListOtaDevicesAction::class)->handle(OtaDeviceFilter::Waiting);
    expect($list['nights'][$device->id])->toBe(3)
        ->and($list['devices']->total())->toBe(1);
});

it('telt prikklokken per teller, zoekt en pagineert 25 per pagina in de database', function () {
    $release = otaRelease('abc1234');
    $release->forceFill(['status' => FirmwareReleaseStatus::Approved->value])->save();
    foreach (range(1, 27) as $i) {
        otaCustomerClock(sprintf('AA00000001%02d', $i));
    }
    otaCustomerClock('BB0000000001', true)->forceFill(['firmware_version' => 'abc1234'])->save();
    otaCustomerClock('BB0000000002')->forceFill(['ota_state' => OtaDeviceState::RolledBack->value])->save();

    $superuser = User::factory()->superuser()->create();
    $overview = app(ListOtaOverviewAction::class)->handle();
    expect($overview['counts'])->toBe(['latest' => 1, 'waiting' => 0, 'returned' => 1, 'test' => 1]);

    $all = app(ListOtaDevicesAction::class)->handle(OtaDeviceFilter::All);
    expect($all['devices']->total())->toBe(29)
        ->and($all['devices']->count())->toBe(25);
    expect(app(ListOtaDevicesAction::class)->handle(OtaDeviceFilter::All, 'BB0000000002')['devices']->total())->toBe(1);

    Livewire::actingAs($superuser)->test(FirmwareUpdates::class)
        ->assertSee(trans_choice('ops.ota.count.latest', 1, ['count' => 1]))
        ->call('showDevices', 'test')
        ->assertSee('CLK-BB0000000001')
        ->assertDontSee('CLK-AA0000000101')
        ->call('showDevices', 'all')
        ->set('deviceSearch', 'BB0000000002')
        ->assertSee('CLK-BB0000000002')
        ->assertDontSee('CLK-BB0000000001')
        ->call('hideDevices')
        ->assertDontSee('CLK-BB0000000002');
});

/* ---------- Eén prikklok meteen bijwerken ("Nu bijwerken") ---------- */

it('nu bijwerken: knop alleen met een goedgekeurde versie die op een testtoestel lukte', function () {
    [$device, $token] = otaClock();
    $superuser = User::factory()->superuser()->create();
    $page = fn () => Livewire::actingAs($superuser)->test(FirmwareUpdates::class)->call('showDevices', 'all');

    // Geen goedgekeurde versie: geen knop, wel uitleg.
    $page()->assertDontSeeHtml('wire:click="updateNow('.$device->id.')"')
        ->assertSee(__('ops.ota.now_blocked.no_release'));

    // Goedgekeurd, maar nog op geen testtoestel gelukt: geen knop voor een klanttoestel.
    $release = otaRelease('abc1234');
    $release->forceFill(['status' => FirmwareReleaseStatus::Approved->value])->save();
    $page()->assertDontSeeHtml('wire:click="updateNow('.$device->id.')"')
        ->assertSee(__('ops.ota.now_blocked.not_tested', ['version' => 'abc1234']));
    expect(fn () => app(UpdateDeviceFirmwareNowAction::class)->handle($device, $superuser->id))
        ->toThrow(InvalidArgumentException::class, 'ota_now_not_tested');

    // Een testtoestel mag wel meteen: dat is net de test.
    $test = otaCustomerClock('AA00000000T1', true);
    $page()->assertSeeHtml('wire:click="updateNow('.$test->id.')"');

    // Testtoestel meldt "ok": nu ook de klant.
    $test->forceFill(['firmware_version' => 'abc1234', 'ota_last_result' => 'ok:abc1234'])->save();
    $page()->assertSeeHtml('wire:click="updateNow('.$device->id.')"')
        ->assertSee(__('ops.ota.now_button', ['version' => 'abc1234']));

    // Noodrem aan: geen knop.
    PlatformOtaSetting::query()->create(['updates_stopped' => true, 'batch_size' => 5]);
    $page()->assertDontSeeHtml('wire:click="updateNow('.$device->id.')"')
        ->assertSee(__('ops.ota.now_blocked.stopped'));
    expect(fn () => app(UpdateDeviceFirmwareNowAction::class)->handle($device, $superuser->id))
        ->toThrow(InvalidArgumentException::class, 'ota_now_stopped');
});

it('nu bijwerken: een testtoestel dat de versie via USB draait en pingt, telt als getest; de toestand volgt de nieuwste versie', function () {
    [$device, $token] = otaClock();
    $release = otaRelease('abc1234');
    $release->forceFill(['status' => FirmwareReleaseStatus::Approved->value])->save();
    $superuser = User::factory()->superuser()->create();
    $page = fn () => Livewire::actingAs($superuser)->test(FirmwareUpdates::class)->call('showDevices', 'all');

    // Testtoestel met de USB-build: geen "ok", nog een oud "wacht op update". Zonder ping telt het niet.
    $test = otaCustomerClock('AA00000000T1', true);
    $test->forceFill(['firmware_version' => 'abc1234', 'ota_state' => OtaDeviceState::Waiting->value,
        'ota_last_result' => 'ok:old1234', 'last_ping_at' => null])->save();
    $page()->assertSee(__('ops.ota.now_blocked.not_tested', ['version' => 'abc1234']));

    // Het pingt: getest. De klant krijgt de knop.
    $test->forceFill(['last_ping_at' => now()])->save();
    $device->forceFill(['ota_state' => OtaDeviceState::Updated->value, 'ota_last_result' => 'ok:old1234'])->save();
    $now = app(ResolveFirmwareNowAction::class)->handle([$test->fresh(), $device->fresh()]);
    expect($now[$device->id]['reason'])->toBeNull()
        // Draait de nieuwste versie: "bijgewerkt", ook al stond er nog "wacht op update".
        ->and($now[$test->id]['reason'])->toBe('latest')
        ->and($now[$test->id]['state'])->toBe(OtaDeviceState::Updated)
        // Oud "bijgewerkt" van een vorige versie valt weg.
        ->and($now[$device->id]['state'])->toBeNull();
    $page()->assertSeeHtml('wire:click="updateNow('.$device->id.')"');
});

it('nu bijwerken: de prikklok krijgt de update bij haar volgende melding, ook overdag, zonder groepsuitrol', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-05 15:00', 'Europe/Brussels'));
    [$device, $token] = otaClock();
    $release = otaRelease('abc1234');
    $release->forceFill(['status' => FirmwareReleaseStatus::Approved->value])->save();
    otaCustomerClock('AA00000000T1', true)->forceFill(['ota_last_result' => 'ok:abc1234'])->save();
    $other = otaCustomerClock('AA0000000001');
    $superuser = User::factory()->superuser()->create();

    Livewire::actingAs($superuser)->test(FirmwareUpdates::class)
        ->call('showDevices', 'all')
        ->call('updateNow', $device->id)
        ->assertSee(__('ops.ota.now_requested', ['serial' => $device->serial_number, 'version' => 'abc1234']));

    $device->refresh();
    $rollout = $device->otaRollout;
    expect($rollout->mode)->toBe(FirmwareRolloutMode::Device)
        ->and($rollout->isActive())->toBeTrue()
        ->and($device->ota_state)->toBe(OtaDeviceState::Waiting)
        ->and($other->fresh()->ota_rollout_id)->toBeNull()
        ->and(AuditLog::where('action', 'firmware.device_update_now')->where('model_id', $device->id)->exists())->toBeTrue();

    // Overdag, meteen: hele dag als venster.
    $this->getJson('/api/v1/time/clock-displays/ping', otaPingHeaders($token))->assertOk()
        ->assertJsonPath('update.version', 'abc1234')
        ->assertJsonPath('ota_window.from', '00:00')
        ->assertJsonPath('ota_window.until', '23:59');

    // Geen groepsuitrol: de scheduler doet niets met deze uitrol, een tweede klik kan niet.
    expect(app(AdvanceFirmwareRolloutsAction::class)->handle())->toBe(0);
    expect(fn () => app(UpdateDeviceFirmwareNowAction::class)->handle($device->fresh(), $superuser->id))
        ->toThrow(InvalidArgumentException::class, 'ota_now_requested');

    // Bijgewerkt: terug het gewone venster, geen update meer, en het overzicht toont de uitrol.
    $this->getJson('/api/v1/time/clock-displays/ping', [...otaPingHeaders($token, 'abc1234'), 'X-WinProx-Ota-Result' => 'ok:abc1234'])
        ->assertOk()->assertJsonMissingPath('update')->assertJsonPath('ota_window.from', '02:00');
    Livewire::actingAs($superuser)->test(FirmwareUpdates::class)
        ->assertSee(__('ops.ota.rollout_device', ['serial' => $device->serial_number]));
    expect(fn () => app(UpdateDeviceFirmwareNowAction::class)->handle($device->fresh(), $superuser->id))
        ->toThrow(InvalidArgumentException::class, 'ota_now_latest');
});

it('nu bijwerken kan ook bij Bewerken op Toestellen, alleen voor de superuser', function () {
    [$device] = otaClock();
    $release = otaRelease('abc1234');
    $release->forceFill(['status' => FirmwareReleaseStatus::Approved->value])->save();
    otaCustomerClock('AA00000000T1', true)->forceFill(['ota_last_result' => 'ok:abc1234'])->save();
    $superuser = User::factory()->superuser()->create();

    Livewire::actingAs($superuser)->test(Devices::class)
        ->call('openEdit', $device->id)
        ->assertSee(__('ops.ota.now_button', ['version' => 'abc1234']))
        ->call('updateFirmwareNow', $device->id)
        ->assertSee(__('ops.ota.now_requested', ['serial' => $device->serial_number, 'version' => 'abc1234']));
    expect($device->fresh()->otaRollout?->mode)->toBe(FirmwareRolloutMode::Device);

    $admin = User::factory()->admin()->create(['tenant_id' => displayTenant()->id]);
    Livewire::actingAs($admin)->test(FirmwareUpdates::class)->assertForbidden();
    expect($admin->can('otaUpdateNow', $device))->toBeFalse()
        ->and($superuser->can('otaUpdateNow', $device))->toBeTrue();
});

it('een testtoestel dat met nu bijwerken dezelfde versie kreeg, telt mee voor fase 1', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-05 15:00', 'Europe/Brussels'));
    $release = otaRelease('abc1234');
    $test = otaCustomerClock('AA00000000T1', true);
    $rollout = app(ApproveFirmwareReleaseAction::class)
        ->handle($release, new ApproveFirmwareReleaseData(FirmwareRolloutMode::Tonight), User::factory()->superuser()->create()->id);
    app(UpdateDeviceFirmwareNowAction::class)->handle($test->fresh(), User::factory()->superuser()->create()->id);
    expect($test->fresh()->ota_rollout_id)->not->toBe($rollout->id);

    $this->travelTo(CarbonImmutable::parse('2026-12-06 02:30', 'Europe/Brussels'));
    $test->forceFill(['firmware_version' => 'abc1234', 'ota_state' => OtaDeviceState::Updated->value, 'last_ping_at' => now()])->save();
    app(AdvanceFirmwareRolloutsAction::class)->handle();
    expect($rollout->fresh()->phase)->toBe(2);
});

it('mailt alle superusers als een uitrol automatisch stopt en toont de melding na het inloggen', function () {
    $release = otaRelease('abc1234');
    [$device, $token] = otaClock();
    otaRollout($release, $device);
    $superuser = User::factory()->superuser()->create();
    Mail::fake();

    $this->getJson('/api/v1/time/clock-displays/ping', [...otaPingHeaders($token), 'X-WinProx-Ota-Result' => 'rolled_back:abc1234:boot'])->assertOk();
    Mail::assertSent(FirmwareNoticeMail::class, fn ($mail) => $mail->kind === 'stopped');

    $pending = otaRelease('def5678');
    $this->actingAs($superuser)->get(route('platform.tenants'))
        ->assertOk()
        ->assertSee(__('ops.ota.reminder_pending', ['release' => 'D1S '.__('ops.ota.version_word').' def5678']))
        ->assertSee(__('ops.ota.reminder_stopped', ['release' => 'D1S '.__('ops.ota.version_word').' abc1234']));
    expect($pending->isPending())->toBeTrue();
});

it('superuser stelt de groepsgrootte in en maakt een uploadsleutel die één keer zichtbaar is', function () {
    $superuser = User::factory()->superuser()->create();

    $component = Livewire::actingAs($superuser)->test(FirmwareUpdates::class)
        ->set('batch_size', 0)
        ->call('saveBatchSize')
        ->assertHasErrors(['batch_size'])
        ->set('batch_size', 8)
        ->call('saveBatchSize')
        ->assertHasNoErrors()
        ->call('createUploadKey');

    expect(PlatformOtaSetting::batchSize())->toBe(8)
        ->and($component->get('newUploadKey'))->toContain('|')
        ->and(PersonalAccessToken::where('name', 'firmware-upload')->value('abilities'))->toBe(['firmware:upload']);

    $component->call('revokeUploadKeys');
    expect(PersonalAccessToken::where('name', 'firmware-upload')->exists())->toBeFalse()
        ->and($component->get('newUploadKey'))->toBeNull();

    $admin = User::factory()->admin()->create(['tenant_id' => displayTenant()->id]);
    Livewire::actingAs($admin)->test(FirmwareUpdates::class)->assertForbidden();
});

it('toont de stappenzin en houdt het met-de-hand-opladen dicht tot er een fout is', function () {
    $superuser = User::factory()->superuser()->create();

    $page = Livewire::actingAs($superuser)->test(FirmwareUpdates::class)
        ->assertSee(__('ops.ota.steps'))
        ->assertSee(__('ops.ota.upload_title'))
        ->assertSeeHtml('<details class="wp-stack" x-data="{ open: false }"')
        ->assertDontSeeHtml('x-data="{ open: true }"');

    $page->call('storeRelease')
        ->assertHasErrors(['firmware', 'manifest'])
        ->assertSeeHtml('<details class="wp-stack" x-data="{ open: true }"');
});
