<?php

declare(strict_types=1);

use App\Actions\Ops\RecordHardwareDevicePingAction;
use App\Actions\Ota\RecordDeviceOtaReportAction;
use App\Actions\Ota\StoreFirmwareReleaseAction;
use App\Data\Ota\StoreFirmwareReleaseData;
use App\Enums\FirmwareReleaseStatus;
use App\Enums\HardwareDeviceType;
use App\Enums\OtaDeviceState;
use App\Models\FirmwareRelease;
use App\Models\FirmwareRollout;
use App\Models\HardwareDevice;
use App\Models\PlatformOtaSetting;
use App\Models\User;
use App\Support\Ops\FlashLayout;
use App\Support\Ota\FirmwareImage;
use App\Support\Tenancy;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

/*
 * Updates op afstand voor de camera in de doos (WINPROX_RULES.md §17: alleen nog toestellen
 * met OTA). Zelfde pad als de prikklok: statuscheck = ping, eigen download-route.
 */

const CAM_OTA_TEST_KEY = '-----BEGIN PRIVATE KEY-----
'
    .'MIGHAgEAMBMGByqGSM49AgEGCCqGSM49AwEHBG0wawIBAQQgaOMRz+fZsItKf33I
'
    .'cOqPcZ54XnN6rs9IBmNxx3hE4mShRANCAARWw6mq9lHjJep9NkAnNYdXZ3MWvQkO
'
    .'6eLg7IKRFSpuXNiswU1dp2GmmR8yQApqcdUSfLAD+n8aTa4PP5LcDdqL
'
    .'-----END PRIVATE KEY-----
';

function camOtaKey(): OpenSSLAsymmetricKey
{
    $key = openssl_pkey_get_private(CAM_OTA_TEST_KEY);
    config(['ota.public_key' => openssl_pkey_get_details($key)['key']]);

    return $key;
}

function camOtaSign(string $bytes, OpenSSLAsymmetricKey $key): string
{
    openssl_sign($bytes, $signature, $key, OPENSSL_ALGO_SHA256);

    return base64_encode($signature);
}

/** Nep-firmware met esp_app_desc op 0x20, zoals een echte ESP32-build. */
function camOtaImage(string $project, string $version, int $size = 4096): string
{
    $bytes = str_repeat("\0", $size);
    $bytes[0] = "\xE9";
    $desc = pack('V', 0xABCD5432).str_repeat("\0", 12).str_pad($version, 32, "\0").str_pad($project, 32, "\0");

    return substr_replace($bytes, $desc, 0x20, strlen($desc));
}

function camOtaData(string $bytes, OpenSSLAsymmetricKey $key, string $variant, string $version): StoreFirmwareReleaseData
{
    $sha256 = hash('sha256', $bytes);
    $evidence = 'Testbank camera (geen toesteltest)';
    $changes = 'De camera maakt geen lege foto\'s meer.';

    return StoreFirmwareReleaseData::fromManifest([
        'variant' => $variant,
        'version' => $version,
        'size' => strlen($bytes),
        'sha256' => $sha256,
        'sig' => camOtaSign($bytes, $key),
        'bewijs' => $evidence,
        'bewijs_sig' => camOtaSign(FirmwareImage::evidenceMessage($variant, $version, $sha256, $evidence), $key),
        'veranderingen' => $changes,
        'veranderingen_sig' => camOtaSign(FirmwareImage::changesMessage($variant, $version, $sha256, $changes), $key),
    ]);
}

function camOtaRelease(string $version = 'cam1234'): FirmwareRelease
{
    $key = camOtaKey();
    $bytes = camOtaImage('winprox-camera', $version);

    return app(StoreFirmwareReleaseAction::class)->handle(camOtaData($bytes, $key, 'camera', $version), $bytes, User::factory()->superuser()->create()->id);
}

/** Ingeschreven camera in de doos, met haar toestel in de inventaris. */
function camOtaCamera(string $mac = 'AABBCCDDEE77'): array
{
    $tenant = displayTenant();
    Tenancy::actAs($tenant->id);
    $point = displayPoint($tenant);
    $token = linkDisplay($point);
    Tenancy::forget();
    $pair = cameraKeypair();

    $ticket = test()->postJson(route('api.v1.time.clock-displays.camera-ticket'), [
        'public_key' => $pair['public'],
    ], ['X-WinProx-Clock-Key' => $token])->json('ticket');
    $key = test()->postJson(route('api.v1.cameras.enroll'), [
        'ticket' => $ticket,
        'public_key' => $pair['public'],
        'signature' => cameraSign($pair, 'winprox-enroll:'.$ticket),
        'mac' => $mac,
    ])->assertOk()->json('data.camera_key');

    $device = HardwareDevice::factory()->create([
        'type' => HardwareDeviceType::Camera->value,
        'serial_number' => 'CAM-OTA-'.$mac,
        'mac' => $mac,
    ]);

    return [$device, $key];
}

function camOtaHeaders(string $key, array $extra = []): array
{
    return ['X-WinProx-Camera-Key' => $key, ...$extra];
}

beforeEach(function () {
    Storage::fake('local');
    RecordDeviceOtaReportAction::forgetColumnCheck();
    RecordHardwareDevicePingAction::forgetColumnCheck();
});

it('bewaart versie, variant en plaats uit de statuscheck van de camera', function () {
    [$device, $key] = camOtaCamera();

    $this->getJson(route('api.v1.cameras.status'), camOtaHeaders($key, [
        'X-WinProx-Firmware' => 'cam0001',
        'X-WinProx-Variant' => 'camera',
        'X-WinProx-Ota-Slot' => 'ota_0',
    ]))->assertOk()->assertJsonPath('data.ota_window.from', '02:00')->assertJsonMissingPath('data.ota_texts');

    $device->refresh();
    expect($device->firmware_version)->toBe('cam0001')
        ->and($device->ota_variant)->toBe('camera')
        ->and($device->ota_slot)->toBe('ota_0')
        ->and($device->otaCapable())->toBeTrue();
});

it('biedt een camera in een actieve uitrol de update aan en geeft het beeld alleen aan haar', function () {
    [$device, $key] = camOtaCamera();
    $release = camOtaRelease('cam2222');
    $device->forceFill(['firmware_version' => 'cam1111', 'ota_variant' => 'camera', 'ota_slot' => 'ota_0'])->save();
    $release->forceFill(['status' => FirmwareReleaseStatus::Approved->value])->save();
    $rollout = FirmwareRollout::query()->create(['firmware_release_id' => $release->id, 'status' => 'active']);
    $device->forceFill(['ota_rollout_id' => $rollout->id, 'ota_state' => OtaDeviceState::Waiting->value])->save();

    $update = $this->getJson(route('api.v1.cameras.status'), camOtaHeaders($key, [
        'X-WinProx-Firmware' => 'cam1111',
        'X-WinProx-Variant' => 'camera',
        'X-WinProx-Ota-Slot' => 'ota_0',
    ]))->assertOk()->json('data.update');

    expect($update['version'])->toBe('cam2222')
        ->and($update['variant'])->toBe('camera')
        ->and($update['size'])->toBe($release->size)
        ->and($update['url'])->toContain('/api/v1/cameras/firmware/');

    $path = parse_url($update['url'], PHP_URL_PATH).'?'.parse_url($update['url'], PHP_URL_QUERY);
    $this->get($path, camOtaHeaders($key, ['X-WinProx-Mac' => 'AABBCCDDEE77']))->assertOk();
    // Andere MAC: geen beeld.
    $this->get($path, camOtaHeaders($key, ['X-WinProx-Mac' => 'AABBCCDDEE78']))->assertForbidden();
    // Zonder camerasleutel: niets.
    $this->get($path, ['X-WinProx-Mac' => 'AABBCCDDEE77'])->assertUnauthorized();

    // Noodrem: geen aanbod meer.
    PlatformOtaSetting::query()->updateOrCreate([], ['updates_stopped' => true]);
    $this->getJson(route('api.v1.cameras.status'), camOtaHeaders($key, ['X-WinProx-Firmware' => 'cam1111']))
        ->assertOk()->assertJsonMissingPath('data.update');
});

it('geeft het beeld van een camera niet aan een andere camera', function () {
    [$device] = camOtaCamera('AABBCCDDEE77');
    [, $otherKey] = camOtaCamera('AABBCCDDEE88');
    $release = camOtaRelease('cam3333');
    $release->forceFill(['status' => FirmwareReleaseStatus::Approved->value])->save();
    $rollout = FirmwareRollout::query()->create(['firmware_release_id' => $release->id, 'status' => 'active']);
    $device->forceFill(['ota_variant' => 'camera', 'ota_slot' => 'ota_0', 'ota_rollout_id' => $rollout->id])->save();

    $url = URL::temporarySignedRoute('api.v1.cameras.firmware', now()->addMinutes(5), ['release' => $release->id, 'device' => $device->id]);
    $path = parse_url($url, PHP_URL_PATH).'?'.parse_url($url, PHP_URL_QUERY);

    $this->get($path, camOtaHeaders($otherKey, ['X-WinProx-Mac' => 'AABBCCDDEE77']))->assertForbidden();
});

it('aanvaardt een camerarelease tot de grootte van haar app-plaats, en weigert het beeld van een prikklok als camera', function () {
    $key = camOtaKey();
    $actor = User::factory()->superuser()->create()->id;

    $big = camOtaImage('winprox-camera', 'cam4444', 0x300000 + 16);
    expect(fn () => app(StoreFirmwareReleaseAction::class)->handle(camOtaData($big, $key, 'camera', 'cam4444'), $big, $actor))
        ->toThrow(InvalidArgumentException::class, 'ota_size_mismatch');

    $clock = camOtaImage('winprox-d1s', 'cam5555');
    expect(fn () => app(StoreFirmwareReleaseAction::class)->handle(camOtaData($clock, $key, 'camera', 'cam5555'), $clock, $actor))
        ->toThrow(InvalidArgumentException::class, 'ota_variant_mismatch');

    expect(camOtaRelease('cam6666')->variant->value)->toBe('camera');
});

it('neemt camera\'s mee in de testfase van een uitrol', function () {
    [$device] = camOtaCamera();
    $device->forceFill(['ota_variant' => 'camera', 'ota_slot' => 'ota_1', 'is_test_device' => true])->save();

    expect(HardwareDevice::query()->otaClocks()->pluck('id')->all())->toContain($device->id);
});

it('flasht via USB ook de modelpartities van de camera uit flash.json', function () {
    $dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wpx-cam-flash-'.uniqid();
    mkdir($dir);
    foreach (['bootloader', 'partitions', 'boot_app0', 'firmware', 'human_face_feat', 'pedestrian_det', 'human_face_det'] as $name) {
        file_put_contents($dir.DIRECTORY_SEPARATOR.$name.'.bin', 'x');
    }
    file_put_contents($dir.DIRECTORY_SEPARATOR.'flash.json', json_encode([
        'bootloader' => '0x0', 'partitions' => '0x8000', 'boot_app0' => '0x10000', 'firmware' => '0x20000',
        'human_face_feat' => '0x620000', 'pedestrian_det' => '0x766000', 'human_face_det' => '0x7D1000',
    ]));

    $images = FlashLayout::images($dir.'/bootloader.bin', $dir.'/partitions.bin', $dir.DIRECTORY_SEPARATOR.'firmware.bin');

    expect(array_column($images, 'offset'))->toBe(['0x0', '0x8000', '0x10000', '0x20000', '0x620000', '0x766000', '0x7D1000']);
});
